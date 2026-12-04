<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    protected $fillable = [
        'transaction_id',
        'merchant_id',
        'type',
        'amount',
        'asset',
        'network',
        'status',
        'tx_hash',
        'confirmations',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:8',
            'confirmations' => 'integer',
        ];
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function getExplorerUrlAttribute(): ?string
    {
        $explorerUrl = rtrim((string) config('services.bsc.explorer_url'), '/');

        if (
            $this->network !== 'BSC Testnet'
            || $explorerUrl === ''
            || ! preg_match('/^0x[a-fA-F0-9]{64}$/', (string) $this->tx_hash)
        ) {
            return null;
        }

        return $explorerUrl.'/tx/'.$this->tx_hash;
    }
}
