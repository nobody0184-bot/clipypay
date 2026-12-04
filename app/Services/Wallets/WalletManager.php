<?php

namespace App\Services\Wallets;

use App\Models\Merchant;
use App\Models\Wallet;
use App\Services\Blockchain\BscAddress;
use Illuminate\Support\Facades\DB;

class WalletManager
{
    public function __construct(private readonly WalletProvisioner $provisioner) {}

    public function isConfigured(): bool
    {
        return $this->provisioner->isConfigured();
    }

    public function provisionDepositWallet(
        Merchant $merchant,
        string $ownerType,
        string $ownerReference,
        ?string $idempotencyKey = null,
    ): Wallet {
        $ownerReference = trim($ownerReference);

        if (
            ! $merchant->exists
            || ! in_array($ownerType, ['merchant', 'customer'], true)
            || $ownerReference === ''
            || strlen($ownerReference) > 191
            || ($idempotencyKey !== null && ($idempotencyKey === '' || strlen($idempotencyKey) > 191))
        ) {
            throw new WalletProvisioningException('A valid merchant or customer owner reference is required.');
        }

        $owner = [
            'merchant_id' => $merchant->getKey(),
            'owner_type' => $ownerType,
            'owner_reference' => $ownerReference,
        ];
        $existing = Wallet::query()->where($owner)->first();

        if ($existing) {
            return $existing;
        }

        if (! $this->provisioner->isConfigured()) {
            throw new WalletProvisioningException(
                'Wallet generation is disabled. Configure and bind a secure external key-management service first.'
            );
        }

        $idempotencyKey = hash('sha256', $idempotencyKey ?? (
            $merchant->getKey()."\0".$ownerType."\0".$ownerReference
        ));
        $provisioned = $this->provisioner->provision(
            $merchant,
            $ownerType,
            $ownerReference,
            $idempotencyKey,
        );

        if ($provisioned->chainId !== 97) {
            throw new WalletProvisioningException('The key-management service returned a wallet for the wrong chain.');
        }

        try {
            $address = BscAddress::normalize($provisioned->address);
        } catch (\InvalidArgumentException $exception) {
            throw new WalletProvisioningException('The key-management service returned an invalid wallet address.', previous: $exception);
        }

        if (! WalletSignerReference::isValid($provisioned->signerReference)) {
            throw new WalletProvisioningException('The key-management service returned an invalid non-secret signer reference.');
        }

        $existing = Wallet::query()->where($owner)->first();

        if ($existing) {
            return $existing;
        }

        if (Wallet::query()->where('address', $address)->exists()) {
            throw new WalletProvisioningException('The key-management service returned an address already assigned to a wallet.');
        }

        return DB::transaction(fn () => Wallet::query()->create([
            ...$owner,
            'address' => $address,
            'signer_reference' => $provisioned->signerReference,
            'source' => 'external',
            'network' => 'BSC Testnet',
            'chain_id' => 97,
            'status' => 'active',
        ]));
    }
}
