<?php

namespace App\Services\Ledger;

use App\Models\Deposit;
use App\Models\DepositLedgerReference;
use App\Models\FinancialAuditLog;
use App\Services\Blockchain\BscAddress;
use App\Services\Blockchain\BscRpcService;
use App\Services\Blockchain\DepositReceiptMismatchException;
use App\Services\Blockchain\DepositReceiptVerifier;
use Illuminate\Support\Facades\DB;

class DepositReconciliationService
{
    public function __construct(
        private readonly BscRpcService $rpc,
        private readonly DepositReceiptVerifier $receiptVerifier,
        private readonly LedgerPostingService $postingService,
    ) {
    }

    public function reconcileConfirmed(int $limit = 100): array
    {
        $settings = $this->settings();
        $network = $this->rpc->getNetworkStatus();
        $contractDecimals = $this->rpc->getErc20Decimals($settings['contract']);

        if ($contractDecimals !== $settings['decimals']) {
            throw new DepositCreditException('Configured token decimals do not match the BSC Testnet contract.');
        }

        $references = DepositLedgerReference::query()
            ->with('deposit')
            ->whereNull('reversed_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();
        $result = ['checked' => 0, 'reversed' => 0, 'updated' => 0];

        foreach ($references as $reference) {
            $deposit = $reference->deposit;

            if (
                ! $deposit
                || $deposit->chain_id !== 97
                || strtolower($deposit->token_contract) !== $settings['contract']
            ) {
                continue;
            }

            $result['checked']++;

            if ($deposit->status !== Deposit::STATUS_CONFIRMED) {
                $this->reverse(
                    $reference->id,
                    'Previously credited deposit is no longer in confirmed status.',
                    $deposit->status === Deposit::STATUS_PENDING ? Deposit::STATUS_PENDING : Deposit::STATUS_FAILED,
                    confirmations: $deposit->confirmations,
                );
                $result['reversed']++;

                continue;
            }

            if ($deposit->token_decimals !== $settings['decimals']) {
                throw new DepositCreditException('Stored deposit decimals do not match the configured testnet token.');
            }

            $receipt = $this->rpc->getTransactionReceipt($deposit->transaction_hash);

            if ($receipt === null) {
                $this->reverse($reference->id, 'Transaction receipt is no longer available on the canonical chain.');
                $result['reversed']++;

                continue;
            }

            try {
                $receiptDetails = $this->receiptVerifier->verify($deposit, $receipt, requireStoredBlock: false);
            } catch (DepositReceiptMismatchException $exception) {
                $this->reverse($reference->id, $exception->getMessage());
                $result['reversed']++;

                continue;
            }

            $canonicalBlock = $this->rpc->getBlockByNumber($receiptDetails['block_number']);

            if ($canonicalBlock === null) {
                $this->reverse($reference->id, 'The deposit block is no longer present on the canonical chain.');
                $result['reversed']++;

                continue;
            }

            if (strtolower($canonicalBlock['hash']) !== $receiptDetails['block_hash']) {
                $this->reverse($reference->id, 'The transaction receipt block hash is no longer canonical.');
                $result['reversed']++;

                continue;
            }

            $confirmations = max(0, $network['latest_block'] - $receiptDetails['block_number'] + 1);
            $requiredConfirmations = (int) config('services.bsc.confirmations_required', 12);

            if ($confirmations < $requiredConfirmations) {
                $this->reverse(
                    $reference->id,
                    'A chain reorganization reduced the deposit below its confirmation threshold.',
                    Deposit::STATUS_PENDING,
                    $receiptDetails,
                    $confirmations,
                );
                $result['reversed']++;

                continue;
            }

            if (
                strtolower($reference->canonical_block_hash) !== $receiptDetails['block_hash']
                || $deposit->block_number !== $receiptDetails['block_number']
            ) {
                $this->updateCanonicalInclusion($reference->id, $receiptDetails, $confirmations);
                $result['updated']++;
            }
        }

        return $result;
    }

    private function reverse(
        int $referenceId,
        string $reason,
        string $nextDepositStatus = Deposit::STATUS_FAILED,
        ?array $receiptDetails = null,
        int $confirmations = 0,
    ): void {
        DB::transaction(function () use ($referenceId, $reason, $nextDepositStatus, $receiptDetails, $confirmations): void {
            $reference = DepositLedgerReference::query()
                ->whereKey($referenceId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($reference->reversed_at !== null) {
                return;
            }

            $deposit = Deposit::query()
                ->whereKey($reference->deposit_id)
                ->lockForUpdate()
                ->firstOrFail();
            $creditEntry = $reference->creditEntry()->firstOrFail();
            $reversal = $this->postingService->postDepositReversal($deposit, $creditEntry, $reason);
            $reference->fill([
                'reversal_entry_id' => $reversal->id,
                'reversed_at' => now(),
            ])->save();

            $depositAttributes = [
                'status' => $nextDepositStatus,
                'failure_reason' => $nextDepositStatus === Deposit::STATUS_FAILED ? $reason : null,
                'confirmations' => $confirmations,
            ];

            if ($receiptDetails !== null) {
                $depositAttributes['block_number'] = $receiptDetails['block_number'];
                $metadata = $deposit->raw_metadata ?? [];
                $metadata['log'] = $receiptDetails['event']->rawLog;
                $metadata['receipt'] = [
                    'transactionHash' => strtolower($deposit->transaction_hash),
                    'blockHash' => $receiptDetails['block_hash'],
                    'blockNumber' => '0x'.dechex($receiptDetails['block_number']),
                    'status' => '0x1',
                ];
                $depositAttributes['raw_metadata'] = $metadata;
            }

            $deposit->fill($depositAttributes)->save();

            FinancialAuditLog::query()->create([
                'merchant_id' => $deposit->merchant_id,
                'deposit_id' => $deposit->id,
                'journal_entry_id' => $reversal->id,
                'actor_type' => 'system',
                'action' => 'deposit_reversed',
                'summary' => 'Confirmed deposit credit reversed with compensating ledger postings.',
                'details' => [
                    'source_reference' => $creditEntry->source_reference,
                    'amount_atomic' => $creditEntry->amount_atomic,
                    'reason' => $reason,
                    'reversal_entry_id' => $reversal->id,
                ],
            ]);
        }, attempts: 3);
    }

    private function updateCanonicalInclusion(int $referenceId, array $receiptDetails, int $confirmations): void
    {
        DB::transaction(function () use ($referenceId, $receiptDetails, $confirmations): void {
            $reference = DepositLedgerReference::query()
                ->whereKey($referenceId)
                ->lockForUpdate()
                ->firstOrFail();
            $deposit = Deposit::query()
                ->whereKey($reference->deposit_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($reference->reversed_at !== null) {
                return;
            }

            $metadata = $deposit->raw_metadata ?? [];
            $metadata['log'] = $receiptDetails['event']->rawLog;
            $metadata['receipt'] = [
                'transactionHash' => strtolower($deposit->transaction_hash),
                'blockHash' => $receiptDetails['block_hash'],
                'blockNumber' => '0x'.dechex($receiptDetails['block_number']),
                'status' => '0x1',
            ];

            $reference->canonical_block_hash = $receiptDetails['block_hash'];
            $reference->save();
            $deposit->fill([
                'block_number' => $receiptDetails['block_number'],
                'confirmations' => $confirmations,
                'raw_metadata' => $metadata,
            ])->save();

            FinancialAuditLog::query()->create([
                'merchant_id' => $deposit->merchant_id,
                'deposit_id' => $deposit->id,
                'journal_entry_id' => $reference->credit_entry_id,
                'actor_type' => 'system',
                'action' => 'deposit_recanonicalized',
                'summary' => 'Deposit receipt was verified in a replacement canonical block.',
                'details' => [
                    'source_reference' => $reference->chain_id.':'.strtolower($reference->transaction_hash).':'.$reference->log_index,
                    'canonical_block_hash' => $receiptDetails['block_hash'],
                    'block_number' => $receiptDetails['block_number'],
                    'confirmations' => $confirmations,
                ],
            ]);
        }, attempts: 3);
    }

    private function settings(): array
    {
        if (config('services.bsc.network') !== 'testnet' || (int) config('services.bsc.chain_id') !== 97) {
            throw new DepositCreditException('Deposit reconciliation is restricted to BSC Testnet chain ID 97.');
        }

        $configuredContract = config('services.bsc.usdt_contract_address');

        if (! is_string($configuredContract) || trim($configuredContract) === '') {
            throw new DepositCreditException('A configured BSC Testnet token contract is required for reconciliation.');
        }

        return [
            'contract' => BscAddress::normalize(trim($configuredContract)),
            'decimals' => (int) config('services.bsc.usdt_decimals', 18),
        ];
    }
}
