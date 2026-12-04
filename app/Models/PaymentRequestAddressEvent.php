<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class PaymentRequestAddressEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'payment_request_address_id',
        'payment_request_id',
        'merchant_id',
        'event_type',
        'from_status',
        'to_status',
        'actor_type',
        'actor_id',
        'details',
    ];

    protected $hidden = [
        'payment_request_address_id',
        'merchant_id',
        'actor_id',
        'details',
    ];

    protected function casts(): array
    {
        return [
            'payment_request_address_id' => 'integer',
            'payment_request_id' => 'integer',
            'merchant_id' => 'integer',
            'actor_id' => 'integer',
            'details' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Payment request address events are immutable.'));
        static::deleting(fn () => throw new LogicException('Payment request address events are immutable.'));
    }

    public function paymentRequestAddress(): BelongsTo
    {
        return $this->belongsTo(PaymentRequestAddress::class);
    }

    public function paymentRequest(): BelongsTo
    {
        return $this->belongsTo(PaymentRequest::class);
    }
}
