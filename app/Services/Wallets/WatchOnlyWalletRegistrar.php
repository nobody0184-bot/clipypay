<?php

namespace App\Services\Wallets;

use App\Models\Merchant;
use App\Models\Wallet;
use App\Services\Blockchain\BscAddress;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class WatchOnlyWalletRegistrar
{
    public function register(
        Merchant $merchant,
        string $address,
        string $ownerType,
        string $ownerReference,
    ): Wallet {
        if (! $merchant->exists) {
            throw new InvalidArgumentException('A saved merchant is required.');
        }

        if (! in_array($ownerType, ['merchant', 'customer'], true)) {
            throw new InvalidArgumentException('Owner type must be merchant or customer.');
        }

        $ownerReference = trim($ownerReference);

        if ($ownerReference === '' || strlen($ownerReference) > 191) {
            throw new InvalidArgumentException('Owner reference must contain 1 to 191 characters.');
        }

        $address = BscAddress::normalize($address);
        $owner = [
            'merchant_id' => $merchant->getKey(),
            'owner_type' => $ownerType,
            'owner_reference' => $ownerReference,
        ];
        $existing = Wallet::query()->where($owner)->first();

        if ($existing) {
            if ($existing->address !== $address || $existing->source !== 'manual') {
                throw new InvalidArgumentException('This owner already has a different registered wallet.');
            }

            return $existing;
        }

        if (Wallet::query()->where('address', $address)->exists()) {
            throw new InvalidArgumentException('This address is already associated with a wallet.');
        }

        return DB::transaction(fn () => Wallet::query()->create([
            ...$owner,
            'address' => $address,
            'signer_reference' => null,
            'source' => 'manual',
            'network' => 'BSC Testnet',
            'chain_id' => 97,
            'status' => 'active',
        ]));
    }
}
