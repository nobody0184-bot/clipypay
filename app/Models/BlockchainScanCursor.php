<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BlockchainScanCursor extends Model
{
    protected $fillable = [
        'network',
        'chain_id',
        'token_contract',
        'next_block',
        'next_deposit_id',
        'last_scanned_block',
        'last_scanned_at',
    ];

    protected function casts(): array
    {
        return [
            'chain_id' => 'integer',
            'next_block' => 'integer',
            'next_deposit_id' => 'integer',
            'last_scanned_block' => 'integer',
            'last_scanned_at' => 'datetime',
        ];
    }
}
