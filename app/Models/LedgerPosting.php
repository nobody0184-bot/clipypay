<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class LedgerPosting extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'journal_entry_id',
        'ledger_account_id',
        'side',
        'amount_atomic',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Posted ledger postings are immutable.'));
        static::deleting(fn () => throw new LogicException('Posted ledger postings are immutable.'));
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(LedgerJournalEntry::class, 'journal_entry_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }
}
