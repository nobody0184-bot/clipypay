<?php

namespace App\Services\Wallets;

use App\Models\Merchant;

class UnconfiguredWalletProvisioner implements WalletProvisioner
{
    public function isConfigured(): bool
    {
        return false;
    }

    public function provision(
        Merchant $merchant,
        string $ownerType,
        string $ownerReference,
        string $idempotencyKey,
    ): ProvisionedWallet {
        throw new WalletProvisioningException(
            'Wallet generation is disabled. Configure and bind a secure external key-management service first.'
        );
    }
}
