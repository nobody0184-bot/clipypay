<?php

namespace App\Services\Payments\Addresses;

use App\Models\Merchant;
use App\Models\PaymentRequest;
use App\Services\Wallets\WalletManager;

class WalletManagerPaymentRequestAddressProvider implements PaymentRequestAddressProvider
{
    public function __construct(private readonly WalletManager $walletManager) {}

    public function isConfigured(): bool
    {
        return $this->walletManager->isConfigured();
    }

    public function provision(
        Merchant $merchant,
        PaymentRequest $paymentRequest,
        string $idempotencyKey,
    ): ProvisionedPaymentRequestAddress {
        $wallet = $this->walletManager->provisionDepositWallet(
            $merchant,
            'customer',
            'payment-request:'.$paymentRequest->public_reference,
            $idempotencyKey,
        );

        return new ProvisionedPaymentRequestAddress(
            $wallet,
            'wallet:'.$wallet->getKey(),
        );
    }
}
