<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class FinancialAuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'merchant_id',
        'deposit_id',
        'journal_entry_id',
        'actor_type',
        'actor_id',
        'action',
        'summary',
        'details',
    ];

    protected function casts(): array
    {
        return [
            'details' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Financial audit logs are immutable.'));
        static::deleting(fn () => throw new LogicException('Financial audit logs are immutable.'));
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class)->withTrashed();
    }

    public function deposit(): BelongsTo
    {
        return $this->belongsTo(Deposit::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(LedgerJournalEntry::class, 'journal_entry_id');
    }
}
