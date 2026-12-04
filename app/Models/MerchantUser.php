<?php

namespace App\Models;

use App\Notifications\MerchantResetPasswordNotification;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MerchantUser extends Authenticatable implements CanResetPasswordContract
{
    use CanResetPassword, Notifiable;

    protected $fillable = [
        'merchant_id',
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
        ];
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new MerchantResetPasswordNotification($token));
    }
}
