<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PaymentRequest extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PARTIALLY_PAID = 'partially_paid';

    public const STATUS_PAID = 'paid';

    public const STATUS_OVERPAID = 'overpaid';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_UNDERPAID = 'underpaid';

    protected $fillable = [
        'public_reference',
        'merchant_id',
        'network',
        'asset_symbol',
        'chain_id',
        'token_contract',
        'token_decimals',
        'amount_atomic',
        'amount_display',
        'amount_received_atomic',
        'status',
        'expires_at',
        'paid_at',
        'client_reference',
        'request_hash',
        'metadata',
    ];

    protected $hidden = [
        'request_hash',
    ];

    protected function casts(): array
    {
        return [
            'merchant_id' => 'integer',
            'chain_id' => 'integer',
            'token_decimals' => 'integer',
            'metadata' => 'array',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public static function statuses(): array
    {
        return [
            self::STATUS_PENDING,
            self::STATUS_PARTIALLY_PAID,
            self::STATUS_PAID,
            self::STATUS_OVERPAID,
            self::STATUS_EXPIRED,
            self::STATUS_CANCELLED,
            self::STATUS_UNDERPAID,
        ];
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class)->withTrashed();
    }

    public function events(): HasMany
    {
        return $this->hasMany(PaymentRequestEvent::class)->orderBy('id');
    }

    public function deposits(): HasMany
    {
        return $this->hasMany(Deposit::class);
    }

    public function addressAllocation(): HasOne
    {
        return $this->hasOne(PaymentRequestAddress::class);
    }
}
