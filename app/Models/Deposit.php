<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Deposit extends Model
{
    protected $hidden = [
        'raw_metadata',
    ];

    public const STATUS_PENDING = 'pending';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_UNMATCHED = 'unmatched';

    protected $fillable = [
        'chain_id',
        'token_contract',
        'transaction_hash',
        'log_index',
        'wallet_id',
        'merchant_id',
        'payment_request_id',
        'sender_address',
        'recipient_address',
        'amount_raw',
        'token_decimals',
        'block_number',
        'confirmations',
        'status',
        'failure_reason',
        'raw_metadata',
        'last_checked_at',
    ];

    protected function casts(): array
    {
        return [
            'chain_id' => 'integer',
            'log_index' => 'integer',
            'payment_request_id' => 'integer',
            'token_decimals' => 'integer',
            'block_number' => 'integer',
            'confirmations' => 'integer',
            'raw_metadata' => 'array',
            'last_checked_at' => 'datetime',
        ];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function ledgerReference(): HasOne
    {
        return $this->hasOne(DepositLedgerReference::class);
    }

    public function paymentRequest(): BelongsTo
    {
        return $this->belongsTo(PaymentRequest::class);
    }
}
