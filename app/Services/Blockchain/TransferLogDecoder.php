<?php

namespace App\Services\Blockchain;

use InvalidArgumentException;

class TransferLogDecoder
{
    public const TRANSFER_TOPIC = '0xddf252ad1be2c89b69c2b068fc378daa952ba7f163c4a11628f55a4df523b3ef';

    public function decode(array $log): DecodedTransfer
    {
        try {
            $contractAddress = BscAddress::normalize($log['address'] ?? '');
        } catch (InvalidArgumentException $exception) {
            throw new DepositScanException('Transfer log contains an invalid token contract address.', previous: $exception);
        }

        $topics = $log['topics'] ?? null;

        if (
            ! is_array($topics)
            || ! array_is_list($topics)
            || count($topics) !== 3
            || ! is_string($topics[0])
            || ! preg_match('/^0x[a-fA-F0-9]{64}$/', $topics[0])
            || strtolower($topics[0]) !== self::TRANSFER_TOPIC
        ) {
            throw new DepositScanException('RPC log is not a valid ERC-20 Transfer event.');
        }

        $senderAddress = $this->decodeIndexedAddress($topics[1], 'sender');
        $recipientAddress = $this->decodeIndexedAddress($topics[2], 'recipient');
        $amount = $log['data'] ?? null;

        if (! is_string($amount) || ! preg_match('/^0x[a-fA-F0-9]{64}$/', $amount)) {
            throw new DepositScanException('Transfer log contains invalid uint256 data.');
        }

        $transactionHash = $log['transactionHash'] ?? null;

        if (! is_string($transactionHash) || ! preg_match('/^0x[a-fA-F0-9]{64}$/', $transactionHash)) {
            throw new DepositScanException('Transfer log contains an invalid transaction hash.');
        }

        if (array_key_exists('removed', $log) && $log['removed'] !== false) {
            throw new DepositScanException('Removed or malformed Transfer logs cannot be processed.');
        }

        $blockNumber = RpcQuantity::toInt($log['blockNumber'] ?? null, 'log.blockNumber');
        $logIndex = RpcQuantity::toInt($log['logIndex'] ?? null, 'log.logIndex');

        return new DecodedTransfer(
            contractAddress: $contractAddress,
            senderAddress: $senderAddress,
            recipientAddress: $recipientAddress,
            amountRaw: strtolower($amount),
            transactionHash: strtolower($transactionHash),
            blockNumber: $blockNumber,
            logIndex: $logIndex,
            rawLog: [
                'address' => strtolower($log['address']),
                'topics' => array_map('strtolower', $topics),
                'data' => strtolower($amount),
                'blockNumber' => $log['blockNumber'],
                'transactionHash' => strtolower($transactionHash),
                'logIndex' => $log['logIndex'],
                'removed' => false,
            ],
        );
    }

    private function decodeIndexedAddress(mixed $topic, string $field): string
    {
        if (
            ! is_string($topic)
            || ! preg_match('/^0x[a-fA-F0-9]{64}$/', $topic)
            || substr($topic, 2, 24) !== str_repeat('0', 24)
        ) {
            throw new DepositScanException("Transfer log contains an invalid indexed {$field} address.");
        }

        return strtolower('0x'.substr($topic, 26));
    }
}
