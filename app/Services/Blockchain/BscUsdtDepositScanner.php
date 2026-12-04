<?php

namespace App\Services\Blockchain;

use App\Models\BlockchainScanCursor;
use App\Models\Deposit;
use App\Models\Wallet;
use App\Services\Ledger\DepositCreditService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class BscUsdtDepositScanner
{
    private const MAX_LOG_RPC_REQUESTS_PER_SCAN = 64;

    public function __construct(
        private readonly BscRpcService $rpc,
        private readonly TransferLogDecoder $decoder,
        private readonly DepositCreditService $depositCreditService,
    ) {
    }

    public function scan(): array
    {
        $settings = $this->settings();
        $network = $this->retry(fn () => $this->rpc->getNetworkStatus());
        $latestBlock = $network['latest_block'];
        $tokenDecimals = $this->retry(fn () => $this->rpc->getErc20Decimals($settings['contract']));

        if ($tokenDecimals !== $settings['decimals']) {
            throw new DepositScanException(
                "BSC_USDT_DECIMALS is configured as {$settings['decimals']}, but the token contract reports {$tokenDecimals}."
            );
        }

        if ($settings['logs_rpc_url'] !== null) {
            $logsNetwork = $this->retry(
                fn () => $this->rpc->getNetworkStatus($settings['logs_rpc_url'])
            );
            $latestBlock = min($latestBlock, $logsNetwork['latest_block']);
        }

        $cursor = BlockchainScanCursor::query()->firstOrCreate(
            [
                'network' => 'BSC Testnet',
                'chain_id' => 97,
                'token_contract' => $settings['contract'],
            ],
            [
                'next_block' => $settings['start_block'] ?? $latestBlock,
                'next_deposit_id' => 0,
            ],
        );
        $fromBlock = (int) $cursor->next_block;
        $toBlock = $fromBlock <= $latestBlock
            ? min($latestBlock, $fromBlock + $settings['batch_size'] - 1)
            : null;
        $wallets = $this->registeredWallets();
        $walletsByAddress = $wallets->keyBy(fn (Wallet $wallet) => strtolower($wallet->address));
        [$outstanding, $nextDepositId] = $this->outstandingBatch($cursor, $settings['pending_batch_size']);
        $receiptCache = [];
        $refreshes = [];

        foreach ($outstanding as $deposit) {
            $event = $this->storedEvent($deposit, $settings['contract']);
            $receipt = $this->receipt($event->transactionHash, $receiptCache);
            $refreshes[] = [
                $deposit,
                $this->depositAttributes(
                    $event,
                    $settings['contract'],
                    $walletsByAddress->get($event->recipientAddress),
                    $receipt,
                    $latestBlock,
                    $settings['confirmations'],
                    $settings['decimals'],
                ),
            ];
        }

        $logs = $toBlock === null
            ? []
            : $this->getLogsWithRangeRecovery(
                $settings['contract'],
                $fromBlock,
                $toBlock,
                [TransferLogDecoder::TRANSFER_TOPIC],
                $settings['logs_rpc_url'],
            );

        $events = [];
        $seen = [];

        foreach ($logs as $log) {
            $event = $this->decoder->decode($log);

            if ($event->contractAddress !== $settings['contract']) {
                throw new DepositScanException('RPC returned a log from an unexpected token contract.');
            }

            if ($event->blockNumber < $fromBlock || $event->blockNumber > $toBlock) {
                throw new DepositScanException('RPC returned a Transfer log outside the requested block range.');
            }

            $eventKey = $event->transactionHash.':'.$event->logIndex;

            if (isset($seen[$eventKey])) {
                throw new DepositScanException('RPC returned a duplicate Transfer log in one block range.');
            }

            $seen[$eventKey] = true;
            $receipt = $this->receipt($event->transactionHash, $receiptCache);
            $events[] = [
                $event,
                $this->depositAttributes(
                    $event,
                    $settings['contract'],
                    $walletsByAddress->get($event->recipientAddress),
                    $receipt,
                    $latestBlock,
                    $settings['confirmations'],
                    $settings['decimals'],
                ),
            ];
        }

        $created = 0;
        $updated = 0;

        DB::transaction(function () use (
            $refreshes,
            $events,
            $cursor,
            $nextDepositId,
            $toBlock,
            &$created,
            &$updated,
        ): void {
            foreach ($refreshes as [$deposit, $attributes]) {
                $deposit->fill($attributes)->save();
                $updated++;
            }

            foreach ($events as [$event, $attributes]) {
                $identity = [
                    'chain_id' => 97,
                    'transaction_hash' => $event->transactionHash,
                    'log_index' => $event->logIndex,
                ];
                $deposit = Deposit::query()->where($identity)->first();

                if ($deposit) {
                    $deposit->fill($attributes)->save();
                    $updated++;
                } else {
                    Deposit::query()->create($identity + $attributes);
                    $created++;
                }
            }

            $cursor->next_deposit_id = $nextDepositId;

            if ($toBlock !== null) {
                $cursor->next_block = $toBlock + 1;
                $cursor->last_scanned_block = $toBlock;
                $cursor->last_scanned_at = now();
            }

            $cursor->save();
        });
        $creditsPosted = $this->depositCreditService->creditConfirmedUnposted();

        return [
            'network' => 'BSC Testnet',
            'chain_id' => 97,
            'latest_block' => $latestBlock,
            'from_block' => $toBlock === null ? null : $fromBlock,
            'to_block' => $toBlock,
            'logs_found' => count($logs),
            'created' => $created,
            'updated' => $updated,
            'credits_posted' => $creditsPosted,
            'confirmations_required' => $settings['confirmations'],
            'token_decimals' => $settings['decimals'],
        ];
    }

    private function settings(): array
    {
        if (config('services.bsc.network') !== 'testnet' || (int) config('services.bsc.chain_id') !== 97) {
            throw new DepositScanException('Deposit monitoring requires BSC Testnet (chain ID 97).');
        }

        $configuredContract = config('services.bsc.usdt_contract_address');

        if (! is_string($configuredContract) || trim($configuredContract) === '') {
            throw new DepositScanException('Set BSC_USDT_CONTRACT_ADDRESS to a verified BSC Testnet USDT contract before scanning.');
        }

        try {
            $contract = BscAddress::normalize(trim($configuredContract));
        } catch (InvalidArgumentException $exception) {
            throw new DepositScanException('BSC_USDT_CONTRACT_ADDRESS is not a valid EVM address.', previous: $exception);
        }

        $confirmations = (int) config('services.bsc.confirmations_required');
        $batchSize = (int) config('services.bsc.scan_batch_size');
        $retries = (int) config('services.bsc.scan_retries');
        $retryDelay = (int) config('services.bsc.scan_retry_delay_ms');
        $pendingBatchSize = (int) config('services.bsc.pending_refresh_batch_size');
        $decimals = (int) config('services.bsc.usdt_decimals', 18);
        $startBlock = config('services.bsc.scan_start_block');
        $configuredLogsRpcUrl = config('services.bsc.logs_rpc_url');

        if ($configuredLogsRpcUrl !== null && ! is_string($configuredLogsRpcUrl)) {
            throw new DepositScanException('BSC_LOGS_RPC_URL must be a URL string.');
        }

        $logsRpcUrl = is_string($configuredLogsRpcUrl) && trim($configuredLogsRpcUrl) !== ''
            ? trim($configuredLogsRpcUrl)
            : null;

        if ($decimals < 0 || $decimals > 36) {
            throw new DepositScanException('BSC_USDT_DECIMALS must be between 0 and 36.');
        }

        if ($confirmations < 1 || $confirmations > 100_000) {
            throw new DepositScanException('BSC_CONFIRMATIONS_REQUIRED must be between 1 and 100000.');
        }

        if ($batchSize < 1 || $batchSize > 5000) {
            throw new DepositScanException('BSC_SCAN_BATCH_SIZE must be between 1 and 5000 blocks.');
        }

        if ($retries < 1 || $retries > 10 || $retryDelay < 0 || $retryDelay > 10_000) {
            throw new DepositScanException('BSC scan retry settings are outside the supported range.');
        }

        if ($pendingBatchSize < 1 || $pendingBatchSize > 1000) {
            throw new DepositScanException('BSC_PENDING_REFRESH_BATCH_SIZE must be between 1 and 1000.');
        }

        if ($startBlock !== null && (int) $startBlock < 0) {
            throw new DepositScanException('BSC_SCAN_START_BLOCK cannot be negative.');
        }

        return [
            'contract' => $contract,
            'confirmations' => $confirmations,
            'batch_size' => $batchSize,
            'retries' => $retries,
            'retry_delay_ms' => $retryDelay,
            'pending_batch_size' => $pendingBatchSize,
            'decimals' => $decimals,
            'start_block' => $startBlock === null ? null : (int) $startBlock,
            'logs_rpc_url' => $logsRpcUrl,
        ];
    }

    private function getLogsWithRangeRecovery(
        string $contract,
        int $fromBlock,
        int $toBlock,
        array $topics,
        ?string $rpcUrl,
    ): array {
        $requestCount = 0;

        return $this->fetchLogRange($contract, $fromBlock, $toBlock, $topics, $rpcUrl, $requestCount);
    }

    private function fetchLogRange(
        string $contract,
        int $fromBlock,
        int $toBlock,
        array $topics,
        ?string $rpcUrl,
        int &$requestCount,
    ): array {
        if ($requestCount >= self::MAX_LOG_RPC_REQUESTS_PER_SCAN) {
            throw new DepositScanException(
                'BSC eth_getLogs exceeded the bounded split-query budget. The cursor was not advanced.'
            );
        }

        $requestCount++;

        try {
            return $this->retry(fn () => $this->rpc->getLogs(
                $contract,
                $fromBlock,
                $toBlock,
                $topics,
                $rpcUrl,
            ));
        } catch (BscRpcException $exception) {
            if ($exception->rpcCode !== -32005) {
                throw $exception;
            }

            if ($fromBlock === $toBlock) {
                throw new DepositScanException(
                    'The configured BSC log RPC returned -32005 for a single-block eth_getLogs query. Configure a provider that supports BSC Testnet logs; the cursor was not advanced.',
                    previous: $exception,
                );
            }

            $midpoint = $fromBlock + intdiv($toBlock - $fromBlock, 2);

            return array_merge(
                $this->fetchLogRange($contract, $fromBlock, $midpoint, $topics, $rpcUrl, $requestCount),
                $this->fetchLogRange($contract, $midpoint + 1, $toBlock, $topics, $rpcUrl, $requestCount),
            );
        }
    }

    private function registeredWallets(): Collection
    {
        return Wallet::query()
            ->where('network', 'BSC Testnet')
            ->where('chain_id', 97)
            ->where('status', 'active')
            ->get(['id', 'merchant_id', 'address']);
    }

    private function outstandingBatch(BlockchainScanCursor $cursor, int $limit): array
    {
        $baseQuery = Deposit::query()
            ->where('chain_id', 97)
            ->where('token_contract', $cursor->token_contract)
            ->whereIn('status', [Deposit::STATUS_PENDING, Deposit::STATUS_UNMATCHED]);
        $afterCursor = (clone $baseQuery)
            ->where('id', '>', $cursor->next_deposit_id)
            ->orderBy('id')
            ->limit($limit)
            ->get();
        $deposits = $afterCursor;

        if ($deposits->count() < $limit && $cursor->next_deposit_id > 0) {
            $deposits = $deposits->concat(
                (clone $baseQuery)
                    ->where('id', '<=', $cursor->next_deposit_id)
                    ->orderBy('id')
                    ->limit($limit - $deposits->count())
                    ->get()
            );
        }

        return [$deposits, $deposits->isEmpty() ? 0 : (int) $deposits->last()->id];
    }

    private function storedEvent(Deposit $deposit, string $contract): DecodedTransfer
    {
        $rawLog = $deposit->raw_metadata['log'] ?? null;

        if (! is_array($rawLog)) {
            throw new DepositScanException("Deposit {$deposit->id} is missing its raw Transfer log.");
        }

        $event = $this->decoder->decode($rawLog);

        if (
            $event->contractAddress !== $contract
            || $event->transactionHash !== $deposit->transaction_hash
            || $event->logIndex !== $deposit->log_index
        ) {
            throw new DepositScanException("Stored Transfer log metadata does not match deposit {$deposit->id}.");
        }

        return $event;
    }

    private function receipt(string $transactionHash, array &$receiptCache): ?array
    {
        if (! array_key_exists($transactionHash, $receiptCache)) {
            $receiptCache[$transactionHash] = $this->retry(
                fn () => $this->rpc->getTransactionReceipt($transactionHash)
            );
        }

        return $receiptCache[$transactionHash];
    }

    private function depositAttributes(
        DecodedTransfer $event,
        string $contract,
        ?Wallet $wallet,
        ?array $receipt,
        int $latestBlock,
        int $confirmationsRequired,
        int $tokenDecimals,
    ): array {
        $status = $wallet ? Deposit::STATUS_PENDING : Deposit::STATUS_UNMATCHED;
        $confirmations = 0;
        $blockNumber = $event->blockNumber;
        $failureReason = null;
        $receiptMetadata = null;

        if ($receipt !== null) {
            $receiptStatus = RpcQuantity::toInt($receipt['status'] ?? null, 'receipt.status');
            $receiptBlock = RpcQuantity::toInt($receipt['blockNumber'] ?? null, 'receipt.blockNumber');

            if ($receiptBlock !== $event->blockNumber) {
                throw new DepositScanException('Transaction receipt block does not match the Transfer event block.');
            }

            if (! is_string($receipt['blockHash'] ?? null) || ! preg_match('/^0x[a-fA-F0-9]{64}$/', $receipt['blockHash'])) {
                throw new DepositScanException('Transaction receipt contains an invalid block hash.');
            }

            if ($receiptStatus !== 0 && $receiptStatus !== 1) {
                throw new DepositScanException('Transaction receipt contains an unsupported status value.');
            }

            if ($receiptStatus === 0) {
                $status = Deposit::STATUS_FAILED;
                $failureReason = 'Transaction receipt reports execution failure.';
            } else {
                $this->assertReceiptContainsEvent($receipt, $event);
                $confirmations = max(0, $latestBlock - $receiptBlock + 1);
                $status = ! $wallet
                    ? Deposit::STATUS_UNMATCHED
                    : ($confirmations >= $confirmationsRequired ? Deposit::STATUS_CONFIRMED : Deposit::STATUS_PENDING);
            }

            $blockNumber = $receiptBlock;
            $receiptMetadata = array_filter([
                'transactionHash' => strtolower((string) ($receipt['transactionHash'] ?? '')),
                'blockHash' => strtolower($receipt['blockHash']),
                'blockNumber' => $receipt['blockNumber'],
                'status' => $receipt['status'],
                'gasUsed' => $receipt['gasUsed'] ?? null,
                'effectiveGasPrice' => $receipt['effectiveGasPrice'] ?? null,
            ], fn ($value) => $value !== null && $value !== '');
        }

        return [
            'chain_id' => 97,
            'token_contract' => $contract,
            'transaction_hash' => $event->transactionHash,
            'log_index' => $event->logIndex,
            'wallet_id' => $wallet?->id,
            'merchant_id' => $wallet?->merchant_id,
            'sender_address' => $event->senderAddress,
            'recipient_address' => $event->recipientAddress,
            'amount_raw' => $event->amountRaw,
            'token_decimals' => $tokenDecimals,
            'block_number' => $blockNumber,
            'confirmations' => $confirmations,
            'status' => $status,
            'failure_reason' => $failureReason,
            'raw_metadata' => [
                'log' => $event->rawLog,
                'receipt' => $receiptMetadata,
            ],
            'last_checked_at' => now(),
        ];
    }

    private function assertReceiptContainsEvent(array $receipt, DecodedTransfer $event): void
    {
        $logs = $receipt['logs'] ?? null;

        if (! is_array($logs) || ! array_is_list($logs)) {
            throw new DepositScanException('Successful transaction receipt has no valid logs array.');
        }

        foreach ($logs as $log) {
            if (! is_array($log) || array_is_list($log)) {
                continue;
            }

            try {
                $receiptEvent = $this->decoder->decode($log);
            } catch (BscRpcException|DepositScanException) {
                continue;
            }

            if (
                $receiptEvent->contractAddress === $event->contractAddress
                && $receiptEvent->transactionHash === $event->transactionHash
                && $receiptEvent->logIndex === $event->logIndex
                && $receiptEvent->senderAddress === $event->senderAddress
                && $receiptEvent->recipientAddress === $event->recipientAddress
                && $receiptEvent->amountRaw === $event->amountRaw
            ) {
                return;
            }
        }

        throw new DepositScanException('Successful transaction receipt does not contain the matching Transfer event.');
    }

    private function retry(callable $operation): mixed
    {
        $attempts = (int) config('services.bsc.scan_retries', 3);
        $delay = (int) config('services.bsc.scan_retry_delay_ms', 250);
        $lastException = null;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                return $operation();
            } catch (BscRpcException $exception) {
                $lastException = $exception;

                if ($exception->rpcCode === -32005) {
                    throw $exception;
                }

                if ($attempt < $attempts && $delay > 0) {
                    usleep($delay * 1000);
                }
            }
        }

        throw $lastException ?? new BscRpcException('BSC RPC request failed without a response.');
    }
}
