<?php

namespace App\Services\Blockchain;

final readonly class DecodedTransfer
{
    public function __construct(
        public string $contractAddress,
        public string $senderAddress,
        public string $recipientAddress,
        public string $amountRaw,
        public string $transactionHash,
        public int $blockNumber,
        public int $logIndex,
        public array $rawLog,
    ) {
    }
}
