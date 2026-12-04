<?php

namespace App\Services\Auth;

use Illuminate\Support\Facades\Password;

class MerchantPasswordResetService
{
    public function sendLink(string $email): string
    {
        abort_unless(
            $this->deliveryConfigured(),
            503,
            'Password reset links are disabled until a private email transport is configured.',
        );

        return Password::broker('merchant-users')->sendResetLink([
            'email' => $email,
        ]);
    }

    public function deliveryConfigured(): bool
    {
        return config('mail.default') !== 'log'
            && (app()->environment('testing') || config('mail.default') !== 'array');
    }
}
