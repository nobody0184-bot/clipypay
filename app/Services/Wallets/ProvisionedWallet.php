<?php

namespace App\Services\Wallets;

final readonly class ProvisionedWallet
{
    public function __construct(
        public string $address,
        public string $signerReference,
        public int $chainId,
    ) {
    }
}
