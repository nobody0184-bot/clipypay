<?php

namespace App\Services\Blockchain;

use App\Models\Deposit;

class DepositReceiptVerifier
{
    public function __construct(private readonly TransferLogDecoder $decoder)
    {
    }

    public function verify(Deposit $deposit, array $receipt, bool $requireStoredBlock = true): array
    {
        if (
            ! is_string($receipt['transactionHash'] ?? null)
            || strtolower($receipt['transactionHash']) !== strtolower($deposit->transaction_hash)
        ) {
            throw new BscRpcException('Transaction receipt hash does not match the deposit.');
        }

        $receiptStatus = RpcQuantity::toInt($receipt['status'] ?? null, 'receipt.status');
        $blockNumber = RpcQuantity::toInt($receipt['blockNumber'] ?? null, 'receipt.blockNumber');
        $blockHash = $receipt['blockHash'] ?? null;

        if ($receiptStatus !== 1) {
            throw new DepositReceiptMismatchException('Transaction receipt does not report successful execution.');
        }

        if (! is_string($blockHash) || ! preg_match('/^0x[a-fA-F0-9]{64}$/', $blockHash)) {
            throw new BscRpcException('Transaction receipt contains an invalid block hash.');
        }

        if ($requireStoredBlock && $blockNumber !== (int) $deposit->block_number) {
            throw new DepositReceiptMismatchException('Transaction receipt block no longer matches the stored deposit.');
        }

        $storedLog = $deposit->raw_metadata['log'] ?? null;

        if (! is_array($storedLog)) {
            throw new DepositReceiptMismatchException("Deposit {$deposit->id} is missing its stored Transfer log.");
        }

        $expected = $this->decoder->decode($storedLog);

        if (
            $expected->contractAddress !== strtolower($deposit->token_contract)
            || $expected->transactionHash !== strtolower($deposit->transaction_hash)
            || $expected->logIndex !== (int) $deposit->log_index
            || $expected->senderAddress !== strtolower($deposit->sender_address)
            || $expected->recipientAddress !== strtolower($deposit->recipient_address)
            || $expected->amountRaw !== strtolower($deposit->amount_raw)
        ) {
            throw new DepositReceiptMismatchException('Stored Transfer event does not match the deposit record.');
        }

        $logs = $receipt['logs'] ?? null;

        if (! is_array($logs) || ! array_is_list($logs)) {
            throw new BscRpcException('Successful transaction receipt has no valid logs array.');
        }

        foreach ($logs as $log) {
            if (! is_array($log) || array_is_list($log)) {
                continue;
            }

            try {
                $event = $this->decoder->decode($log);
            } catch (BscRpcException|DepositScanException) {
                continue;
            }

            if (
                $event->contractAddress === $expected->contractAddress
                && $event->transactionHash === $expected->transactionHash
                && $event->logIndex === $expected->logIndex
                && $event->senderAddress === $expected->senderAddress
                && $event->recipientAddress === $expected->recipientAddress
                && $event->amountRaw === $expected->amountRaw
                && $event->blockNumber === $blockNumber
            ) {
                return [
                    'block_number' => $blockNumber,
                    'block_hash' => strtolower($blockHash),
                    'event' => $event,
                ];
            }
        }

        throw new DepositReceiptMismatchException('Receipt does not contain the exact stored Transfer event.');
    }
}
