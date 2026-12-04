<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class PaymentRequestEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'payment_request_id',
        'merchant_id',
        'source_deposit_id',
        'event_type',
        'from_status',
        'to_status',
        'actor_type',
        'actor_id',
        'amount_received_atomic',
        'details',
    ];

    protected $hidden = [
        'merchant_id',
        'source_deposit_id',
        'actor_id',
        'details',
    ];

    protected function casts(): array
    {
        return [
            'payment_request_id' => 'integer',
            'merchant_id' => 'integer',
            'source_deposit_id' => 'integer',
            'actor_id' => 'integer',
            'details' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Payment request events are immutable.'));
        static::deleting(fn () => throw new LogicException('Payment request events are immutable.'));
    }

    public function paymentRequest(): BelongsTo
    {
        return $this->belongsTo(PaymentRequest::class);
    }

    public function sourceDeposit(): BelongsTo
    {
        return $this->belongsTo(Deposit::class, 'source_deposit_id');
    }
}
