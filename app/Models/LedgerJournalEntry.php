<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class LedgerJournalEntry extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'idempotency_key',
        'source_type',
        'source_reference',
        'entry_type',
        'merchant_id',
        'chain_id',
        'token_contract',
        'token_decimals',
        'amount_atomic',
        'source_chain_id',
        'source_tx_hash',
        'source_log_index',
        'source_generation',
        'reversal_of_id',
        'actor_type',
        'actor_id',
        'description',
        'metadata',
        'posted_at',
    ];

    protected function casts(): array
    {
        return [
            'merchant_id' => 'integer',
            'chain_id' => 'integer',
            'token_decimals' => 'integer',
            'source_chain_id' => 'integer',
            'source_log_index' => 'integer',
            'source_generation' => 'integer',
            'actor_id' => 'integer',
            'metadata' => 'array',
            'posted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Posted journal entries are immutable.'));
        static::deleting(fn () => throw new LogicException('Posted journal entries are immutable.'));
    }

    public function postings(): HasMany
    {
        return $this->hasMany(LedgerPosting::class, 'journal_entry_id');
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class)->withTrashed();
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }
}
