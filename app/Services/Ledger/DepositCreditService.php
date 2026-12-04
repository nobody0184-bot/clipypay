<?php

namespace App\Services\Ledger;

use App\Models\Deposit;
use App\Models\DepositLedgerReference;
use App\Models\FinancialAuditLog;
use App\Models\LedgerJournalEntry;
use App\Models\Merchant;
use App\Models\Wallet;
use App\Services\Blockchain\BscAddress;
use App\Services\Blockchain\BscRpcService;
use App\Services\Blockchain\DepositReceiptMismatchException;
use App\Services\Blockchain\DepositReceiptVerifier;
use App\Services\Blockchain\DepositScanException;
use Brick\Math\BigInteger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class DepositCreditService
{
    public function __construct(
        private readonly BscRpcService $rpc,
        private readonly DepositReceiptVerifier $receiptVerifier,
        private readonly LedgerPostingService $postingService,
    ) {
    }

    public function credit(int $depositId): LedgerJournalEntry
    {
        $existing = DepositLedgerReference::query()
            ->with('creditEntry')
            ->where('deposit_id', $depositId)
            ->first();

        if ($existing && $existing->reversed_at === null) {
            return $existing->creditEntry;
        }

        $deposit = Deposit::query()->findOrFail($depositId);
        $verified = $this->verifyDeposit($deposit);

        try {
            return DB::transaction(function () use ($deposit, $verified): LedgerJournalEntry {
                $lockedDeposit = Deposit::query()
                    ->whereKey($deposit->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->assertDepositUnchanged($deposit, $lockedDeposit);
                $this->assertCurrentMerchantWallet($lockedDeposit, lock: true);

                $reference = DepositLedgerReference::query()
                    ->where('deposit_id', $lockedDeposit->id)
                    ->lockForUpdate()
                    ->first();

                if ($reference && $reference->reversed_at === null) {
                    return $reference->creditEntry()->firstOrFail();
                }

                $generation = $reference ? $reference->generation + 1 : 0;
                $entry = $this->postingService->postDepositCredit(
                    $lockedDeposit,
                    $verified['amount_atomic'],
                    $verified['block_hash'],
                    $generation,
                );

                if ($reference) {
                    $reference->fill([
                        'credit_entry_id' => $entry->id,
                        'reversal_entry_id' => null,
                        'canonical_block_hash' => $verified['block_hash'],
                        'generation' => $generation,
                        'credited_at' => now(),
                        'reversed_at' => null,
                    ])->save();
                } else {
                    $reference = DepositLedgerReference::query()->create([
                        'deposit_id' => $lockedDeposit->id,
                        'credit_entry_id' => $entry->id,
                        'chain_id' => $lockedDeposit->chain_id,
                        'transaction_hash' => strtolower($lockedDeposit->transaction_hash),
                        'log_index' => $lockedDeposit->log_index,
                        'generation' => $generation,
                        'canonical_block_hash' => $verified['block_hash'],
                        'credited_at' => now(),
                    ]);
                }

                FinancialAuditLog::query()->create([
                    'merchant_id' => $lockedDeposit->merchant_id,
                    'deposit_id' => $lockedDeposit->id,
                    'journal_entry_id' => $entry->id,
                    'actor_type' => 'system',
                    'action' => $generation === 0 ? 'deposit_credited' : 'deposit_recredited',
                    'summary' => $generation === 0
                        ? 'Confirmed testnet deposit credited to merchant available balance.'
                        : 'Canonical testnet deposit credited again after a compensated chain reorganization.',
                    'details' => [
                        'source_reference' => $entry->source_reference,
                        'amount_atomic' => $entry->amount_atomic,
                        'token_contract' => $entry->token_contract,
                        'token_decimals' => $entry->token_decimals,
                        'generation' => $generation,
                        'block_hash' => $verified['block_hash'],
                    ],
                ]);

                return $entry;
            }, attempts: 3);
        } catch (QueryException $exception) {
            $committedReference = DepositLedgerReference::query()
                ->with('creditEntry')
                ->where('deposit_id', $depositId)
                ->first();

            if ($committedReference && $committedReference->reversed_at === null) {
                return $committedReference->creditEntry;
            }

            throw $exception;
        }
    }

    public function creditConfirmedUnposted(int $limit = 100): int
    {
        $configuredContract = config('services.bsc.usdt_contract_address');

        if (! is_string($configuredContract) || trim($configuredContract) === '') {
            throw new DepositCreditException('A configured BSC Testnet token contract is required.');
        }

        try {
            $configuredContract = BscAddress::normalize(trim($configuredContract));
        } catch (InvalidArgumentException $exception) {
            throw new DepositCreditException('The configured BSC Testnet token contract is invalid.', previous: $exception);
        }

        $depositIds = Deposit::query()
            ->where('chain_id', 97)
            ->where('token_contract', $configuredContract)
            ->where('status', Deposit::STATUS_CONFIRMED)
            ->where(function ($query): void {
                $query->whereDoesntHave('ledgerReference')
                    ->orWhereHas('ledgerReference', fn ($referenceQuery) => $referenceQuery->whereNotNull('reversed_at'));
            })
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');
        $credited = 0;

        foreach ($depositIds as $depositId) {
            $this->credit((int) $depositId);
            $credited++;
        }

        return $credited;
    }

    private function verifyDeposit(Deposit $deposit): array
    {
        if (config('services.bsc.network') !== 'testnet' || (int) config('services.bsc.chain_id') !== 97) {
            throw new DepositCreditException('Deposit credits are restricted to BSC Testnet chain ID 97.');
        }

        if ($deposit->status !== Deposit::STATUS_CONFIRMED || $deposit->chain_id !== 97) {
            throw new DepositCreditException('Only confirmed BSC Testnet deposits can be credited.');
        }

        $configuredContract = config('services.bsc.usdt_contract_address');

        if (! is_string($configuredContract) || trim($configuredContract) === '') {
            throw new DepositCreditException('A configured BSC Testnet token contract is required.');
        }

        try {
            $configuredContract = BscAddress::normalize(trim($configuredContract));
            $depositContract = BscAddress::normalize($deposit->token_contract);
        } catch (InvalidArgumentException $exception) {
            throw new DepositCreditException('The configured or stored token contract is invalid.', previous: $exception);
        }

        if ($depositContract !== $configuredContract) {
            throw new DepositCreditException('Deposit token contract does not match the configured testnet token.');
        }

        $network = $this->rpc->getNetworkStatus();
        $configuredDecimals = (int) config('services.bsc.usdt_decimals', 18);
        $contractDecimals = $this->rpc->getErc20Decimals($configuredContract);

        if (
            $contractDecimals !== $configuredDecimals
            || $deposit->token_decimals !== $configuredDecimals
        ) {
            throw new DepositCreditException('Stored and configured token decimals do not match the token contract.');
        }

        if (! preg_match('/^0x[a-fA-F0-9]{64}$/', $deposit->amount_raw)) {
            throw new DepositCreditException('Deposit raw amount is not a valid uint256 value.');
        }

        $amountAtomic = BigInteger::fromBase(substr($deposit->amount_raw, 2), 16)->toBase(10);

        if (BigInteger::of($amountAtomic)->isZero()) {
            throw new DepositCreditException('Zero-value deposits cannot be credited.');
        }

        $this->assertCurrentMerchantWallet($deposit);
        $receipt = $this->rpc->getTransactionReceipt($deposit->transaction_hash);

        if ($receipt === null) {
            throw new DepositReceiptMismatchException('No canonical transaction receipt is available for this deposit.');
        }

        $receiptDetails = $this->receiptVerifier->verify($deposit, $receipt);
        $block = $this->rpc->getBlockByNumber($receiptDetails['block_number']);

        if (
            $block === null
            || strtolower($block['hash']) !== $receiptDetails['block_hash']
        ) {
            throw new DepositReceiptMismatchException('Deposit receipt block is not canonical on BSC Testnet.');
        }

        $confirmations = max(0, $network['latest_block'] - $receiptDetails['block_number'] + 1);
        $requiredConfirmations = (int) config('services.bsc.confirmations_required', 12);

        if ($confirmations < $requiredConfirmations) {
            throw new DepositCreditException('Deposit no longer meets the configured confirmation threshold.');
        }

        return [
            'amount_atomic' => $amountAtomic,
            'block_hash' => $receiptDetails['block_hash'],
        ];
    }

    private function assertCurrentMerchantWallet(Deposit $deposit, bool $lock = false): void
    {
        $merchantQuery = Merchant::query()->whereKey($deposit->merchant_id);

        if ($lock) {
            $merchantQuery->lockForUpdate();
        }

        $merchant = $merchantQuery->first();

        if (! $merchant || $merchant->status !== 'active') {
            throw new DepositCreditException('The deposit merchant is missing, inactive, or deleted.');
        }

        $walletQuery = Wallet::query()->whereKey($deposit->wallet_id);

        if ($lock) {
            $walletQuery->lockForUpdate();
        }

        $wallet = $walletQuery->first();

        try {
            $recipient = BscAddress::normalize($deposit->recipient_address);
        } catch (InvalidArgumentException $exception) {
            throw new DepositCreditException('Deposit recipient address is invalid.', previous: $exception);
        }

        if (
            ! $wallet
            || $wallet->merchant_id !== $merchant->id
            || $wallet->status !== 'active'
            || $wallet->network !== 'BSC Testnet'
            || $wallet->chain_id !== 97
            || strtolower($wallet->address) !== $recipient
        ) {
            throw new DepositCreditException('The recipient wallet does not belong to the active deposit merchant.');
        }
    }

    private function assertDepositUnchanged(Deposit $snapshot, Deposit $locked): void
    {
        if (
            $locked->status !== Deposit::STATUS_CONFIRMED
            || $locked->chain_id !== $snapshot->chain_id
            || $locked->transaction_hash !== $snapshot->transaction_hash
            || $locked->log_index !== $snapshot->log_index
            || $locked->token_contract !== $snapshot->token_contract
            || $locked->amount_raw !== $snapshot->amount_raw
            || $locked->token_decimals !== $snapshot->token_decimals
            || $locked->merchant_id !== $snapshot->merchant_id
            || $locked->wallet_id !== $snapshot->wallet_id
        ) {
            throw new RuntimeException('Deposit changed while its blockchain evidence was being verified.');
        }
    }
}
