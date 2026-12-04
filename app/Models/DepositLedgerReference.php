<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DepositLedgerReference extends Model
{
    protected $fillable = [
        'deposit_id',
        'credit_entry_id',
        'reversal_entry_id',
        'chain_id',
        'transaction_hash',
        'log_index',
        'generation',
        'canonical_block_hash',
        'credited_at',
        'reversed_at',
    ];

    protected function casts(): array
    {
        return [
            'chain_id' => 'integer',
            'log_index' => 'integer',
            'generation' => 'integer',
            'credited_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    public function deposit(): BelongsTo
    {
        return $this->belongsTo(Deposit::class);
    }

    public function creditEntry(): BelongsTo
    {
        return $this->belongsTo(LedgerJournalEntry::class, 'credit_entry_id');
    }

    public function reversalEntry(): BelongsTo
    {
        return $this->belongsTo(LedgerJournalEntry::class, 'reversal_entry_id');
    }
}
