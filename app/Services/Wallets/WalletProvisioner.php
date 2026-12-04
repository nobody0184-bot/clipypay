<?php

namespace App\Services\Wallets;

use App\Models\Merchant;

interface WalletProvisioner
{
    public function isConfigured(): bool;

    /**
     * Repeating an idempotency key must return the same wallet without allocating a second address.
     */
    public function provision(
        Merchant $merchant,
        string $ownerType,
        string $ownerReference,
        string $idempotencyKey,
    ): ProvisionedWallet;
}
