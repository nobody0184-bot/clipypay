<?php

namespace App\Services\Ledger;

use App\Models\Deposit;
use App\Models\DepositLedgerReference;
use App\Models\FinancialAuditLog;
use App\Models\LedgerAccount;
use App\Models\LedgerJournalEntry;
use App\Models\LedgerPosting;
use App\Models\Merchant;
use App\Models\User;
use App\Services\Blockchain\BscAddress;
use Brick\Math\BigInteger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

class LedgerPostingService
{
    public function postDepositCredit(
        Deposit $deposit,
        string $amountAtomic,
        string $blockHash,
        int $generation = 0,
    ): LedgerJournalEntry {
        $sourceReference = $this->sourceReference($deposit);
        $entryType = $generation === 0 ? 'deposit_credit' : 'deposit_recredit';

        return $this->post(
            [
                'idempotency_key' => "deposit:credit:{$sourceReference}:{$generation}",
                'source_type' => 'deposit',
                'source_reference' => $sourceReference,
                'entry_type' => $entryType,
                'merchant_id' => $deposit->merchant_id,
                'chain_id' => $deposit->chain_id,
                'token_contract' => strtolower($deposit->token_contract),
                'token_decimals' => $deposit->token_decimals,
                'amount_atomic' => $amountAtomic,
                'source_chain_id' => $deposit->chain_id,
                'source_tx_hash' => strtolower($deposit->transaction_hash),
                'source_log_index' => $deposit->log_index,
                'source_generation' => $generation,
                'description' => 'Confirmed blockchain deposit credited to available balance.',
                'metadata' => [
                    'deposit_id' => $deposit->id,
                    'canonical_block_hash' => strtolower($blockHash),
                ],
                'posted_at' => now(),
            ],
            [
                [
                    'merchant_id' => null,
                    'bucket' => 'clearing',
                    'side' => 'debit',
                    'amount_atomic' => $amountAtomic,
                ],
                [
                    'merchant_id' => $deposit->merchant_id,
                    'bucket' => 'available',
                    'side' => 'credit',
                    'amount_atomic' => $amountAtomic,
                ],
            ],
        );
    }

    public function postDepositReversal(
        Deposit $deposit,
        LedgerJournalEntry $creditEntry,
        string $reason,
    ): LedgerJournalEntry {
        $creditEntry->loadMissing('postings.account');
        $sourceReference = $this->sourceReference($deposit);

        $postings = $creditEntry->postings->map(fn (LedgerPosting $posting): array => [
            'account_id' => $posting->ledger_account_id,
            'side' => $posting->side === 'debit' ? 'credit' : 'debit',
            'amount_atomic' => $posting->amount_atomic,
            'allow_negative' => true,
        ])->all();

        return $this->post(
            [
                'idempotency_key' => "deposit:reversal:{$sourceReference}:{$creditEntry->source_generation}",
                'source_type' => 'deposit',
                'source_reference' => $sourceReference,
                'entry_type' => 'deposit_reversal',
                'merchant_id' => $deposit->merchant_id,
                'chain_id' => $deposit->chain_id,
                'token_contract' => strtolower($deposit->token_contract),
                'token_decimals' => $deposit->token_decimals,
                'amount_atomic' => $creditEntry->amount_atomic,
                'source_chain_id' => $deposit->chain_id,
                'source_tx_hash' => strtolower($deposit->transaction_hash),
                'source_log_index' => $deposit->log_index,
                'source_generation' => $creditEntry->source_generation,
                'reversal_of_id' => $creditEntry->id,
                'description' => 'Compensating reversal for a non-canonical or invalidated deposit.',
                'metadata' => [
                    'deposit_id' => $deposit->id,
                    'reason' => $reason,
                ],
                'posted_at' => now(),
            ],
            $postings,
        );
    }

    public function postManualAdjustment(
        Merchant $merchant,
        string $amountAtomic,
        string $direction,
        string $reason,
        string $idempotencyToken,
        User $actor,
    ): LedgerJournalEntry {
        $this->assertAdminActor($actor);

        if (! in_array($direction, ['credit', 'debit'], true)) {
            throw new InvalidArgumentException('Manual adjustment direction must be credit or debit.');
        }

        $reason = trim($reason);
        if ($reason === '' || strlen($reason) > 255) {
            throw new InvalidArgumentException('Manual adjustments require a reason of 1 to 255 characters.');
        }

        if (! preg_match('/^[A-Za-z0-9._-]{1,120}$/', $idempotencyToken)) {
            throw new InvalidArgumentException('Manual adjustment idempotency token has an invalid format.');
        }

        $asset = $this->configuredAsset();
        $merchantId = $merchant->id;
        $idempotencyKey = 'admin:adjustment:'.$idempotencyToken;
        $sourceReference = 'admin-adjustment:'.$idempotencyToken;

        return DB::transaction(function () use (
            $merchantId,
            $amountAtomic,
            $direction,
            $reason,
            $actor,
            $asset,
            $idempotencyKey,
            $sourceReference,
            $idempotencyToken,
        ): LedgerJournalEntry {
            $existing = LedgerJournalEntry::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                if (
                    $existing->merchant_id !== $merchantId
                    || $existing->amount_atomic !== $amountAtomic
                    || ($existing->metadata['direction'] ?? null) !== $direction
                    || ($existing->metadata['reason'] ?? null) !== $reason
                    || $existing->actor_id !== $actor->id
                ) {
                    throw new LogicException('An idempotency token was reused for a different admin adjustment.');
                }

                return $existing;
            }

            $merchant = Merchant::query()->whereKey($merchantId)->lockForUpdate()->first();

            if (! $merchant || $merchant->status !== 'active') {
                throw new LogicException('Manual adjustments require an active merchant.');
            }

            $entry = $this->post(
                [
                    'idempotency_key' => $idempotencyKey,
                    'source_type' => 'admin_adjustment',
                    'source_reference' => $sourceReference,
                    'entry_type' => 'manual_adjustment',
                    'merchant_id' => $merchant->id,
                    'chain_id' => $asset['chain_id'],
                    'token_contract' => $asset['contract'],
                    'token_decimals' => $asset['decimals'],
                    'amount_atomic' => $amountAtomic,
                    'actor_type' => 'admin',
                    'actor_id' => $actor->id,
                    'description' => 'Admin-authorized manual balance adjustment.',
                    'metadata' => ['direction' => $direction, 'reason' => $reason],
                    'posted_at' => now(),
                ],
                $direction === 'credit'
                    ? [
                        ['merchant_id' => null, 'bucket' => 'clearing', 'side' => 'debit', 'amount_atomic' => $amountAtomic],
                        ['merchant_id' => $merchant->id, 'bucket' => 'available', 'side' => 'credit', 'amount_atomic' => $amountAtomic],
                    ]
                    : [
                        ['merchant_id' => $merchant->id, 'bucket' => 'available', 'side' => 'debit', 'amount_atomic' => $amountAtomic],
                        ['merchant_id' => null, 'bucket' => 'clearing', 'side' => 'credit', 'amount_atomic' => $amountAtomic],
                    ],
            );

            FinancialAuditLog::query()->create([
                'merchant_id' => $merchant->id,
                'journal_entry_id' => $entry->id,
                'actor_type' => 'admin',
                'actor_id' => $actor->id,
                'action' => 'manual_balance_adjustment',
                'summary' => 'Admin-authorized manual balance adjustment recorded.',
                'details' => [
                    'direction' => $direction,
                    'amount_atomic' => $entry->amount_atomic,
                    'reason' => $reason,
                    'idempotency_token' => $idempotencyToken,
                ],
            ]);

            return $entry;
        }, attempts: 3);
    }

    public function postDepositRefund(
        Deposit $deposit,
        LedgerJournalEntry $creditEntry,
        string $reason,
        User $actor,
    ): LedgerJournalEntry {
        $this->assertAdminActor($actor);
        $reason = trim($reason);

        if ($reason === '' || strlen($reason) > 255) {
            throw new InvalidArgumentException('Refunds require a reason of 1 to 255 characters.');
        }

        $asset = $this->configuredAsset();
        $sourceReference = $this->sourceReference($deposit);
        $idempotencyKey = "deposit:refund:{$sourceReference}:{$creditEntry->source_generation}";

        return DB::transaction(function () use (
            $deposit,
            $creditEntry,
            $reason,
            $actor,
            $asset,
            $sourceReference,
            $idempotencyKey,
        ): LedgerJournalEntry {
            $existing = LedgerJournalEntry::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                return $existing;
            }

            $reference = DepositLedgerReference::query()
                ->where('deposit_id', $deposit->id)
                ->where('credit_entry_id', $creditEntry->id)
                ->whereNull('reversed_at')
                ->lockForUpdate()
                ->first();
            $currentDeposit = Deposit::query()
                ->whereKey($deposit->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                ! $reference
                || ! in_array($creditEntry->entry_type, ['deposit_credit', 'deposit_recredit'], true)
                || $currentDeposit->status !== Deposit::STATUS_CONFIRMED
                || $currentDeposit->chain_id !== $asset['chain_id']
                || strtolower($currentDeposit->token_contract) !== $asset['contract']
                || $creditEntry->merchant_id !== $currentDeposit->merchant_id
                || $creditEntry->chain_id !== $asset['chain_id']
                || strtolower($creditEntry->token_contract) !== $asset['contract']
                || $creditEntry->token_decimals !== $asset['decimals']
                || $creditEntry->source_reference !== $sourceReference
                || strtolower((string) $creditEntry->source_tx_hash) !== strtolower($currentDeposit->transaction_hash)
                || $creditEntry->source_log_index !== $currentDeposit->log_index
            ) {
                throw new LogicException('Only a current verified deposit credit can be refunded.');
            }

            $merchant = Merchant::query()->whereKey($currentDeposit->merchant_id)->lockForUpdate()->first();

            if (! $merchant || $merchant->status !== 'active') {
                throw new LogicException('Deposit refunds require an active merchant.');
            }

            $entry = $this->post(
                [
                    'idempotency_key' => $idempotencyKey,
                    'source_type' => 'deposit_refund',
                    'source_reference' => 'refund:'.$sourceReference.':'.$creditEntry->source_generation,
                    'entry_type' => 'refund_debit',
                    'merchant_id' => $merchant->id,
                    'chain_id' => $asset['chain_id'],
                    'token_contract' => $asset['contract'],
                    'token_decimals' => $asset['decimals'],
                    'amount_atomic' => $creditEntry->amount_atomic,
                    'source_chain_id' => $deposit->chain_id,
                    'source_tx_hash' => strtolower($deposit->transaction_hash),
                    'source_log_index' => $deposit->log_index,
                    'source_generation' => $creditEntry->source_generation,
                    'actor_type' => 'admin',
                    'actor_id' => $actor->id,
                    'description' => 'Admin-authorized refund of a confirmed deposit.',
                    'metadata' => [
                        'deposit_id' => $deposit->id,
                        'credit_entry_id' => $creditEntry->id,
                        'reason' => $reason,
                    ],
                    'posted_at' => now(),
                ],
                [
                    [
                        'merchant_id' => $merchant->id,
                        'bucket' => 'available',
                        'side' => 'debit',
                        'amount_atomic' => $creditEntry->amount_atomic,
                    ],
                    [
                        'merchant_id' => null,
                        'bucket' => 'clearing',
                        'side' => 'credit',
                        'amount_atomic' => $creditEntry->amount_atomic,
                    ],
                ],
            );

            FinancialAuditLog::query()->create([
                'merchant_id' => $merchant->id,
                'deposit_id' => $deposit->id,
                'journal_entry_id' => $entry->id,
                'actor_type' => 'admin',
                'actor_id' => $actor->id,
                'action' => 'deposit_refunded',
                'summary' => 'Admin-authorized deposit refund recorded as a compensating journal entry.',
                'details' => [
                    'source_reference' => $sourceReference,
                    'amount_atomic' => $entry->amount_atomic,
                    'reason' => $reason,
                    'credit_entry_id' => $creditEntry->id,
                ],
            ]);

            return $entry;
        }, attempts: 3);
    }

    private function post(array $entryAttributes, array $postingSpecs): LedgerJournalEntry
    {
        $amount = $this->positiveAtomic($entryAttributes['amount_atomic']);
        $debits = BigInteger::zero();
        $credits = BigInteger::zero();

        foreach ($postingSpecs as $posting) {
            $postingAmount = $this->positiveAtomic($posting['amount_atomic']);

            if (! in_array($posting['side'], ['debit', 'credit'], true)) {
                throw new InvalidArgumentException('Ledger posting side must be debit or credit.');
            }

            if ($posting['side'] === 'debit') {
                $debits = $debits->plus($postingAmount);
            } else {
                $credits = $credits->plus($postingAmount);
            }
        }

        if ($debits->compareTo($credits) !== 0 || $debits->compareTo($amount) !== 0) {
            throw new LogicException('Journal postings must balance exactly to the entry amount.');
        }

        $existing = LedgerJournalEntry::query()
            ->where('idempotency_key', $entryAttributes['idempotency_key'])
            ->lockForUpdate()
            ->first();

        if ($existing) {
            if (
                $existing->amount_atomic !== $entryAttributes['amount_atomic']
                || $existing->source_reference !== $entryAttributes['source_reference']
                || $existing->entry_type !== $entryAttributes['entry_type']
            ) {
                throw new LogicException('An idempotency key was reused for a different financial operation.');
            }

            return $existing;
        }

        $accounts = [];

        foreach ($postingSpecs as $index => $posting) {
            $account = isset($posting['account_id'])
                ? LedgerAccount::query()->whereKey($posting['account_id'])->lockForUpdate()->firstOrFail()
                : $this->accountFor(
                    $posting['merchant_id'],
                    $entryAttributes['chain_id'],
                    $entryAttributes['token_contract'],
                    $entryAttributes['token_decimals'],
                    $posting['bucket'],
                );

            if (
                $account->chain_id !== $entryAttributes['chain_id']
                || strtolower($account->token_contract) !== $entryAttributes['token_contract']
                || $account->token_decimals !== $entryAttributes['token_decimals']
            ) {
                throw new LogicException('Journal posting account asset does not match the journal entry.');
            }

            $accounts[$index] = $account;
        }

        $entry = LedgerJournalEntry::query()->create($entryAttributes);

        foreach ($postingSpecs as $index => $posting) {
            $account = $accounts[$index];
            $postingAmount = $this->positiveAtomic($posting['amount_atomic']);
            $normalSide = $account->normal_side;
            $delta = $posting['side'] === $normalSide ? $postingAmount : $postingAmount->negated();
            $newBalance = BigInteger::of($account->balance_atomic)->plus($delta);
            $balanceString = $newBalance->toBase(10);

            if (
                $account->bucket === 'available'
                && $posting['side'] === 'debit'
                && $newBalance->isNegative()
                && ! ($posting['allow_negative'] ?? false)
            ) {
                throw new LogicException('The operation exceeds the merchant available balance.');
            }

            if (strlen(ltrim($balanceString, '-')) > 78) {
                throw new InvalidArgumentException('Ledger account balance exceeds the supported 78-digit range.');
            }

            $account->balance_atomic = $balanceString;
            $account->save();

            LedgerPosting::query()->create([
                'journal_entry_id' => $entry->id,
                'ledger_account_id' => $account->id,
                'side' => $posting['side'],
                'amount_atomic' => $postingAmount->toBase(10),
            ]);
        }

        return $entry;
    }

    private function accountFor(
        ?int $merchantId,
        int $chainId,
        string $tokenContract,
        int $decimals,
        string $bucket,
    ): LedgerAccount {
        if (! in_array($bucket, ['available', 'pending', 'reserved', 'clearing'], true)) {
            throw new InvalidArgumentException('Unsupported ledger account bucket.');
        }

        if (($bucket === 'clearing') !== ($merchantId === null)) {
            throw new InvalidArgumentException('Clearing accounts are system-owned; merchant buckets require a merchant.');
        }

        $key = $bucket === 'clearing'
            ? "system:clearing:{$chainId}:{$tokenContract}:{$decimals}"
            : "merchant:{$merchantId}:{$chainId}:{$tokenContract}:{$decimals}:{$bucket}";

        DB::table('ledger_accounts')->upsert([[
            'account_key' => $key,
            'merchant_id' => $merchantId,
            'chain_id' => $chainId,
            'token_contract' => $tokenContract,
            'token_decimals' => $decimals,
            'bucket' => $bucket,
            'normal_side' => $bucket === 'clearing' ? 'debit' : 'credit',
            'balance_atomic' => '0',
            'created_at' => now(),
            'updated_at' => now(),
        ]], ['account_key'], ['account_key']);

        return LedgerAccount::query()
            ->where('account_key', $key)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function configuredAsset(): array
    {
        $contract = config('services.bsc.usdt_contract_address');
        $decimals = (int) config('services.bsc.usdt_decimals', 18);

        if (! is_string($contract) || trim($contract) === '') {
            throw new LogicException('A configured BSC Testnet token contract is required.');
        }

        try {
            $contract = BscAddress::normalize(trim($contract));
        } catch (InvalidArgumentException $exception) {
            throw new LogicException('The configured BSC Testnet token contract is invalid.', previous: $exception);
        }

        if (
            config('services.bsc.network') !== 'testnet'
            || (int) config('services.bsc.chain_id') !== 97
            || $decimals < 0
            || $decimals > 77
        ) {
            throw new LogicException('Ledger adjustments are restricted to the configured BSC Testnet asset.');
        }

        return ['chain_id' => 97, 'contract' => $contract, 'decimals' => $decimals];
    }

    private function assertAdminActor(User $actor): void
    {
        if (! $actor->is_admin) {
            throw new LogicException('A verified admin account is required for this ledger operation.');
        }
    }

    private function positiveAtomic(string $amount): BigInteger
    {
        if (! preg_match('/^[0-9]{1,78}$/', $amount)) {
            throw new InvalidArgumentException('Ledger amounts must be 1 to 78 decimal digits.');
        }

        $value = BigInteger::of($amount);

        if ($value->isZero()) {
            throw new InvalidArgumentException('Ledger postings must have a positive amount.');
        }

        return $value;
    }

    private function sourceReference(Deposit $deposit): string
    {
        return $deposit->chain_id.':'.strtolower($deposit->transaction_hash).':'.$deposit->log_index;
    }
}
