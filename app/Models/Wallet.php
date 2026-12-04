<?php

namespace App\Models;

use App\Services\Blockchain\BscAddress;
use App\Services\Wallets\WalletSignerReference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

class Wallet extends Model
{
    protected $hidden = [
        'signer_reference',
    ];

    protected $fillable = [
        'merchant_id',
        'owner_type',
        'owner_reference',
        'address',
        'signer_reference',
        'source',
        'network',
        'chain_id',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'chain_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Wallet $wallet): void {
            if (! is_string($wallet->address) || $wallet->address === '') {
                throw new InvalidArgumentException('A wallet address is required.');
            }

            $wallet->address = BscAddress::normalize($wallet->address);

            if (! is_string($wallet->owner_reference)) {
                throw new InvalidArgumentException('Wallets require a merchant or customer owner reference.');
            }

            $wallet->owner_reference = trim($wallet->owner_reference);

            if (
                ! in_array($wallet->owner_type, ['merchant', 'customer'], true)
                || $wallet->owner_reference === ''
                || strlen($wallet->owner_reference) > 191
            ) {
                throw new InvalidArgumentException('Wallets require a merchant or customer owner reference.');
            }

            if ($wallet->network !== 'BSC Testnet' || (int) $wallet->chain_id !== 97) {
                throw new InvalidArgumentException('Wallets may only be registered for BSC Testnet (chain ID 97).');
            }

            if (! in_array($wallet->status, ['active', 'pending', 'revoked'], true)) {
                throw new InvalidArgumentException('Wallet status must be active, pending, or revoked.');
            }

            if (
                ! in_array($wallet->source, ['external', 'manual'], true)
                || ($wallet->source === 'external'
                    && $wallet->status === 'active'
                    && (! is_string($wallet->signer_reference) || ! WalletSignerReference::isValid($wallet->signer_reference)))
                || ($wallet->source === 'manual' && $wallet->signer_reference !== null)
                || ($wallet->signer_reference !== null && ! WalletSignerReference::isValid($wallet->signer_reference))
            ) {
                throw new InvalidArgumentException('Wallet source and signer reference are inconsistent.');
            }
        });
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }
}
