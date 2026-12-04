<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LedgerAccount extends Model
{
    protected $fillable = [
        'account_key',
        'merchant_id',
        'chain_id',
        'token_contract',
        'token_decimals',
        'bucket',
        'normal_side',
        'balance_atomic',
    ];

    protected function casts(): array
    {
        return [
            'chain_id' => 'integer',
            'token_decimals' => 'integer',
        ];
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function postings(): HasMany
    {
        return $this->hasMany(LedgerPosting::class);
    }
}
