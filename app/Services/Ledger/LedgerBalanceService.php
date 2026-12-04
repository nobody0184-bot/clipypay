<?php

namespace App\Services\Ledger;

use App\Models\Deposit;
use App\Models\LedgerAccount;
use App\Models\LedgerJournalEntry;
use App\Models\Merchant;
use App\Services\Blockchain\TokenAmountFormatter;
use Brick\Math\BigInteger;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class LedgerBalanceService
{
    public function __construct(private readonly TokenAmountFormatter $formatter)
    {
    }

    public function forMerchant(Merchant $merchant): array
    {
        $rows = [];
        $accounts = LedgerAccount::query()
            ->where('merchant_id', $merchant->id)
            ->get();

        foreach ($accounts as $account) {
            $key = $this->assetKey($account->chain_id, $account->token_contract, $account->token_decimals);
            $rows[$key] ??= $this->emptyRow($account->chain_id, $account->token_contract, $account->token_decimals);
            $rows[$key][$account->bucket.'_atomic'] = (string) $account->balance_atomic;
        }

        $deposits = Deposit::query()
            ->where('merchant_id', $merchant->id)
            ->whereIn('status', [Deposit::STATUS_PENDING, Deposit::STATUS_CONFIRMED])
            ->where(function ($query): void {
                $query->where('status', Deposit::STATUS_PENDING)
                    ->orWhereDoesntHave('ledgerReference')
                    ->orWhereHas('ledgerReference', fn ($reference) => $reference->whereNotNull('reversed_at'));
            })
            ->get(['chain_id', 'token_contract', 'token_decimals', 'amount_raw']);
        $this->addPendingDeposits($rows, $deposits);

        $entries = LedgerJournalEntry::query()
            ->where('merchant_id', $merchant->id)
            ->get(['chain_id', 'token_contract', 'token_decimals', 'entry_type', 'amount_atomic']);
        $this->addActivityTotals($rows, $entries);

        return $this->formatRows($rows);
    }

    public function adminSummary(): array
    {
        $merchantRecords = Merchant::withTrashed()->get()->keyBy('id');
        $merchantRows = [];
        $allRows = [];
        $accounts = LedgerAccount::query()->get();

        foreach ($accounts as $account) {
            $merchantId = (int) $account->merchant_id;
            $key = $this->assetKey($account->chain_id, $account->token_contract, $account->token_decimals);
            $merchantRows[$merchantId][$key] ??= $this->emptyRow(
                $account->chain_id,
                $account->token_contract,
                $account->token_decimals,
            );
            $merchantRows[$merchantId][$key][$account->bucket.'_atomic'] = (string) $account->balance_atomic;
            $allRows[$key] ??= $this->emptyRow($account->chain_id, $account->token_contract, $account->token_decimals);
            $allRows[$key][$account->bucket.'_atomic'] = BigInteger::of($allRows[$key][$account->bucket.'_atomic'])
                ->plus(BigInteger::of($account->balance_atomic))
                ->toBase(10);
        }

        $pendingDeposits = Deposit::query()
            ->whereIn('status', [Deposit::STATUS_PENDING, Deposit::STATUS_CONFIRMED])
            ->where(function ($query): void {
                $query->where('status', Deposit::STATUS_PENDING)
                    ->orWhereDoesntHave('ledgerReference')
                    ->orWhereHas('ledgerReference', fn ($reference) => $reference->whereNotNull('reversed_at'));
            })
            ->whereNotNull('merchant_id')
            ->get(['merchant_id', 'chain_id', 'token_contract', 'token_decimals', 'amount_raw']);

        foreach ($pendingDeposits as $deposit) {
            $merchantId = (int) $deposit->merchant_id;
            $key = $this->assetKey($deposit->chain_id, $deposit->token_contract, $deposit->token_decimals);
            $amount = $this->rawAmount($deposit->amount_raw);
            $merchantRows[$merchantId][$key] ??= $this->emptyRow(
                $deposit->chain_id,
                $deposit->token_contract,
                $deposit->token_decimals,
            );
            $merchantRows[$merchantId][$key]['pending_atomic'] = BigInteger::of(
                $merchantRows[$merchantId][$key]['pending_atomic'],
            )->plus($amount)->toBase(10);
            $allRows[$key] ??= $this->emptyRow($deposit->chain_id, $deposit->token_contract, $deposit->token_decimals);
            $allRows[$key]['pending_atomic'] = BigInteger::of($allRows[$key]['pending_atomic'])
                ->plus($amount)->toBase(10);
        }

        $entries = LedgerJournalEntry::query()
            ->get(['merchant_id', 'chain_id', 'token_contract', 'token_decimals', 'entry_type', 'amount_atomic']);

        foreach ($entries as $entry) {
            $merchantId = $entry->merchant_id === null ? null : (int) $entry->merchant_id;
            $key = $this->assetKey($entry->chain_id, $entry->token_contract, $entry->token_decimals);
            if ($merchantId !== null) {
                $merchantRows[$merchantId][$key] ??= $this->emptyRow(
                    $entry->chain_id,
                    $entry->token_contract,
                    $entry->token_decimals,
                );
                $this->addEntryTotal($merchantRows[$merchantId][$key], $entry);
            }

            $allRows[$key] ??= $this->emptyRow($entry->chain_id, $entry->token_contract, $entry->token_decimals);
            $this->addEntryTotal($allRows[$key], $entry);
        }

        $merchants = [];

        foreach ($merchantRows as $merchantId => $rows) {
            $merchant = $merchantRecords->get($merchantId);

            if ($merchant) {
                $merchants[] = [
                    'merchant' => $merchant,
                    'balances' => $this->formatRows($rows),
                ];
            }
        }

        return [
            'assets' => $this->formatRows($allRows),
            'merchants' => $merchants,
        ];
    }

    private function addPendingDeposits(array &$rows, Collection $deposits): void
    {
        foreach ($deposits as $deposit) {
            $key = $this->assetKey($deposit->chain_id, $deposit->token_contract, $deposit->token_decimals);
            $rows[$key] ??= $this->emptyRow($deposit->chain_id, $deposit->token_contract, $deposit->token_decimals);
            $rows[$key]['pending_atomic'] = BigInteger::of($rows[$key]['pending_atomic'])
                ->plus($this->rawAmount($deposit->amount_raw))
                ->toBase(10);
        }
    }

    private function addActivityTotals(array &$rows, Collection $entries): void
    {
        foreach ($entries as $entry) {
            $key = $this->assetKey($entry->chain_id, $entry->token_contract, $entry->token_decimals);
            $rows[$key] ??= $this->emptyRow($entry->chain_id, $entry->token_contract, $entry->token_decimals);
            $this->addEntryTotal($rows[$key], $entry);
        }
    }

    private function addEntryTotal(array &$row, LedgerJournalEntry $entry): void
    {
        $amount = BigInteger::of($entry->amount_atomic);

        if (in_array($entry->entry_type, ['deposit_credit', 'deposit_recredit'], true)) {
            $row['total_deposits_atomic'] = BigInteger::of($row['total_deposits_atomic'])
                ->plus($amount)->toBase(10);
        } elseif ($entry->entry_type === 'deposit_reversal') {
            $row['total_deposits_atomic'] = BigInteger::of($row['total_deposits_atomic'])
                ->minus($amount)->toBase(10);
        } elseif ($entry->entry_type === 'withdrawal_debit') {
            $row['total_withdrawals_atomic'] = BigInteger::of($row['total_withdrawals_atomic'])
                ->plus($amount)->toBase(10);
        } elseif ($entry->entry_type === 'withdrawal_reversal') {
            $row['total_withdrawals_atomic'] = BigInteger::of($row['total_withdrawals_atomic'])
                ->minus($amount)->toBase(10);
        }
    }

    private function rawAmount(string $raw): string
    {
        if (! preg_match('/^0x[a-fA-F0-9]{64}$/', $raw)) {
            throw new InvalidArgumentException('Pending deposit amount is not a valid uint256 value.');
        }

        return BigInteger::fromBase(substr($raw, 2), 16)->toBase(10);
    }

    private function formatRows(array $rows): array
    {
        foreach ($rows as &$row) {
            foreach (['available', 'pending', 'reserved', 'total_deposits', 'total_withdrawals'] as $name) {
                $row[$name] = $this->formatter->formatAtomic($row[$name.'_atomic'], $row['token_decimals']);
            }
        }
        unset($row);

        return array_values($rows);
    }

    private function emptyRow(int $chainId, string $contract, int $decimals): array
    {
        return [
            'chain_id' => $chainId,
            'token_contract' => strtolower($contract),
            'token_decimals' => $decimals,
            'available_atomic' => '0',
            'pending_atomic' => '0',
            'reserved_atomic' => '0',
            'clearing_atomic' => '0',
            'total_deposits_atomic' => '0',
            'total_withdrawals_atomic' => '0',
            'available' => '0',
            'pending' => '0',
            'reserved' => '0',
            'total_deposits' => '0',
            'total_withdrawals' => '0',
        ];
    }

    private function assetKey(int $chainId, string $contract, int $decimals): string
    {
        return $chainId.':'.strtolower($contract).':'.$decimals;
    }
}
