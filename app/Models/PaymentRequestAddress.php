<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentRequestAddress extends Model
{
    public const STATUS_PROVISIONING = 'provisioning';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_UNCONFIGURED = 'unconfigured';

    public const STATUS_FAILED = 'failed';

    public const STATUS_REVOKED = 'revoked';

    protected $fillable = [
        'payment_request_id',
        'merchant_id',
        'wallet_id',
        'network',
        'chain_id',
        'token_contract',
        'public_address',
        'provider_reference',
        'allocation_status',
    ];

    protected $hidden = [
        'wallet_id',
        'provider_reference',
        'merchant_id',
    ];

    protected function casts(): array
    {
        return [
            'payment_request_id' => 'integer',
            'merchant_id' => 'integer',
            'wallet_id' => 'integer',
            'chain_id' => 'integer',
        ];
    }

    public function paymentRequest(): BelongsTo
    {
        return $this->belongsTo(PaymentRequest::class);
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class)->withTrashed();
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(PaymentRequestAddressEvent::class)->orderBy('id');
    }
}
