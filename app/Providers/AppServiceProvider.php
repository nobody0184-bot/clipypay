<?php

namespace App\Providers;

use App\Services\Payments\Addresses\PaymentRequestAddressProvider;
use App\Services\Payments\Addresses\WalletManagerPaymentRequestAddressProvider;
use App\Services\Wallets\UnconfiguredWalletProvisioner;
use App\Services\Wallets\WalletProvisioner;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(WalletProvisioner::class, UnconfiguredWalletProvisioner::class);
        $this->app->bind(PaymentRequestAddressProvider::class, WalletManagerPaymentRequestAddressProvider::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
