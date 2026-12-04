<?php

namespace App\Services\Payments\Addresses;

use App\Models\Wallet;

final readonly class ProvisionedPaymentRequestAddress
{
    public function __construct(
        public Wallet $wallet,
        public string $providerReference,
    ) {}
}
