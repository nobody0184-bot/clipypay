<?php

namespace App\Services\Payments\Addresses;

use App\Models\Merchant;
use App\Models\PaymentRequest;

interface PaymentRequestAddressProvider
{
    public function isConfigured(): bool;

    public function provision(
        Merchant $merchant,
        PaymentRequest $paymentRequest,
        string $idempotencyKey,
    ): ProvisionedPaymentRequestAddress;
}
