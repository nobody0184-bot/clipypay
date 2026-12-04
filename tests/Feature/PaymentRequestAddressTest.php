<?php

namespace Tests\Feature;

use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Models\PaymentRequest;
use App\Models\PaymentRequestAddress;
use App\Models\PaymentRequestAddressEvent;
use App\Models\Wallet;
use App\Services\Payments\Addresses\PaymentRequestAddressProvider;
use App\Services\Payments\Addresses\PaymentRequestAddressService;
use App\Services\Payments\Addresses\ProvisionedPaymentRequestAddress;
use App\Services\Payments\PaymentRequestAddressException;
use App\Services\Payments\PaymentRequestService;
use App\Services\Wallets\ProvisionedWallet;
use App\Services\Wallets\WalletProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PaymentRequestAddressTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.bsc.network' => 'testnet',
            'services.bsc.chain_id' => 97,
            'services.bsc.usdt_contract_address' => '0x'.str_repeat('c', 40),
            'services.bsc.usdt_decimals' => 18,
        ]);
    }

    public function test_payment_requests_receive_unique_testnet_addresses(): void
    {
        $merchant = $this->merchant('Unique Address Merchant', 'unique-address@example.test');
        $provider = $this->bindProvider(fn (Merchant $owner, PaymentRequest $request, int $call) => $this->provision($owner, $request, $call));
        $first = $this->request($merchant);
        $second = $this->request($merchant);
        $service = app(PaymentRequestAddressService::class);

        $firstAllocation = $service->allocate($first);
        $secondAllocation = $service->allocate($second);

        $this->assertSame(2, $provider->calls);
        $this->assertSame(PaymentRequestAddress::STATUS_ACTIVE, $firstAllocation->allocation_status);
        $this->assertSame(PaymentRequestAddress::STATUS_ACTIVE, $secondAllocation->allocation_status);
        $this->assertNotSame($firstAllocation->public_address, $secondAllocation->public_address);
        $this->assertDatabaseCount('payment_request_addresses', 2);
        $this->assertDatabaseCount('payment_request_address_events', 4);
    }

    public function test_default_address_adapter_reuses_the_existing_external_wallet_boundary(): void
    {
        $merchant = $this->merchant('Adapter Merchant', 'adapter@example.test');
        $request = $this->request($merchant);
        $walletProvisioner = new class implements WalletProvisioner
        {
            public int $calls = 0;

            public array $idempotencyKeys = [];

            public function isConfigured(): bool
            {
                return true;
            }

            public function provision(
                Merchant $merchant,
                string $ownerType,
                string $ownerReference,
                string $idempotencyKey,
            ): ProvisionedWallet {
                $this->calls++;
                $this->idempotencyKeys[] = $idempotencyKey;

                return new ProvisionedWallet('0x'.str_repeat('e', 40), 'kms:testnet/adapter-only', 97);
            }
        };
        $this->app->instance(WalletProvisioner::class, $walletProvisioner);
        $addressProvider = app(PaymentRequestAddressProvider::class);

        $first = $addressProvider->provision($merchant['merchant'], $request, 'stable-provider-key');
        $retry = $addressProvider->provision($merchant['merchant'], $request, 'stable-provider-key');

        $this->assertTrue($addressProvider->isConfigured());
        $this->assertSame($first->wallet->id, $retry->wallet->id);
        $this->assertSame('wallet:'.$first->wallet->id, $first->providerReference);
        $this->assertSame(1, $walletProvisioner->calls);
        $this->assertSame(hash('sha256', 'stable-provider-key'), $walletProvisioner->idempotencyKeys[0]);
        $this->assertSame('payment-request:'.$request->public_reference, $first->wallet->owner_reference);
        $this->assertArrayNotHasKey('signer_reference', $first->wallet->toArray());
    }

    public function test_repeated_allocation_is_idempotent_for_the_same_request(): void
    {
        $merchant = $this->merchant('Idempotent Address Merchant', 'idempotent-address@example.test');
        $provider = $this->bindProvider(fn (Merchant $owner, PaymentRequest $request, int $call) => $this->provision($owner, $request, $call));
        $paymentRequest = $this->request($merchant);
        $service = app(PaymentRequestAddressService::class);

        $first = $service->allocate($paymentRequest);
        $retry = $service->allocate($paymentRequest->fresh());

        $this->assertSame($first->id, $retry->id);
        $this->assertSame($first->public_address, $retry->public_address);
        $this->assertSame(1, $provider->calls);
        $this->assertDatabaseCount('payment_request_addresses', 1);
        $this->assertDatabaseCount('payment_request_address_events', 2);
    }

    public function test_an_address_already_allocated_to_another_request_is_rejected(): void
    {
        $merchant = $this->merchant('Reused Address Merchant', 'reused-address@example.test');
        $sharedWallet = null;
        $provider = $this->bindProvider(function (Merchant $owner, PaymentRequest $request) use (&$sharedWallet) {
            $sharedWallet ??= $this->wallet($owner, $request, 1);

            return new ProvisionedPaymentRequestAddress($sharedWallet, 'test-provider:shared-wallet');
        });
        $first = $this->request($merchant);
        $second = $this->request($merchant);
        $service = app(PaymentRequestAddressService::class);
        $service->allocate($first);

        try {
            $service->allocate($second);
            $this->fail('A receiving address cannot be reused for another request.');
        } catch (PaymentRequestAddressException $exception) {
            $this->assertSame('address_already_used', $exception->reason);
        }

        $this->assertSame(2, $provider->calls);
        $this->assertDatabaseCount('payment_request_addresses', 2);
        $this->assertDatabaseHas('payment_request_addresses', [
            'payment_request_id' => $first->id,
            'allocation_status' => PaymentRequestAddress::STATUS_ACTIVE,
        ]);
        $this->assertDatabaseHas('payment_request_addresses', [
            'payment_request_id' => $second->id,
            'allocation_status' => PaymentRequestAddress::STATUS_FAILED,
            'public_address' => null,
        ]);
    }

    public function test_concurrent_allocation_attempt_observes_the_in_progress_reservation(): void
    {
        $merchant = $this->merchant('Concurrent Address Merchant', 'concurrent-address@example.test');
        $request = $this->request($merchant);
        $secondAttemptWasBlocked = false;
        $provider = $this->bindProvider(function (Merchant $owner, PaymentRequest $paymentRequest, int $call) use (&$secondAttemptWasBlocked) {
            try {
                app(PaymentRequestAddressService::class)->allocate($paymentRequest);
            } catch (PaymentRequestAddressException $exception) {
                $secondAttemptWasBlocked = $exception->reason === 'in_progress';
            }

            return $this->provision($owner, $paymentRequest, $call);
        });

        $allocation = app(PaymentRequestAddressService::class)->allocate($request);

        $this->assertTrue($secondAttemptWasBlocked);
        $this->assertSame(1, $provider->calls);
        $this->assertSame(PaymentRequestAddress::STATUS_ACTIVE, $allocation->allocation_status);
        $this->assertDatabaseCount('payment_request_addresses', 1);
    }

    public function test_expired_and_cancelled_requests_cannot_receive_addresses(): void
    {
        $merchant = $this->merchant('Closed Request Merchant', 'closed-request@example.test');
        $provider = $this->bindProvider(fn (Merchant $owner, PaymentRequest $request, int $call) => $this->provision($owner, $request, $call));
        $expired = $this->request($merchant);
        PaymentRequest::query()->whereKey($expired->id)->update(['expires_at' => now()->subMinute()]);

        try {
            app(PaymentRequestAddressService::class)->allocate($expired->fresh());
            $this->fail('Expired requests must not receive an address.');
        } catch (PaymentRequestAddressException $exception) {
            $this->assertSame('request_ineligible', $exception->reason);
        }

        $cancelled = $this->request($merchant);
        app(PaymentRequestService::class)->cancelForMerchant($merchant['merchant'], $cancelled->id);

        try {
            app(PaymentRequestAddressService::class)->allocate($cancelled->fresh());
            $this->fail('Cancelled requests must not receive an address.');
        } catch (PaymentRequestAddressException $exception) {
            $this->assertSame('request_ineligible', $exception->reason);
        }

        $this->assertSame(0, $provider->calls);
        $this->assertDatabaseCount('payment_request_addresses', 0);
    }

    public function test_revoked_provider_wallet_is_rejected_and_not_exposed(): void
    {
        $merchant = $this->merchant('Revoked Wallet Merchant', 'revoked-wallet@example.test');
        $provider = $this->bindProvider(function (Merchant $owner, PaymentRequest $request) {
            return new ProvisionedPaymentRequestAddress(
                $this->wallet($owner, $request, 1, 'revoked'),
                'test-provider:revoked',
            );
        });
        $paymentRequest = $this->request($merchant);

        try {
            app(PaymentRequestAddressService::class)->allocate($paymentRequest);
            $this->fail('A revoked wallet must not be allocated.');
        } catch (PaymentRequestAddressException $exception) {
            $this->assertSame('invalid_wallet', $exception->reason);
        }

        $this->assertSame(1, $provider->calls);
        $this->assertDatabaseHas('payment_request_addresses', [
            'payment_request_id' => $paymentRequest->id,
            'allocation_status' => PaymentRequestAddress::STATUS_FAILED,
            'public_address' => null,
        ]);
        $this->assertDatabaseHas('payment_request_address_events', [
            'payment_request_id' => $paymentRequest->id,
            'event_type' => 'allocation_failed',
        ]);
    }

    public function test_provider_failure_is_recorded_without_exposing_provider_details(): void
    {
        $merchant = $this->merchant('Provider Failure Merchant', 'provider-failure@example.test');
        $provider = $this->bindProvider(function () {
            throw new \RuntimeException('private_key=must-not-be-persisted');
        });
        $paymentRequest = $this->request($merchant);

        try {
            app(PaymentRequestAddressService::class)->allocate($paymentRequest);
            $this->fail('Provider failures must be surfaced.');
        } catch (PaymentRequestAddressException $exception) {
            $this->assertSame('provider_failure', $exception->reason);
            $this->assertStringNotContainsString('private_key', $exception->getMessage());
        }

        $this->assertSame(1, $provider->calls);
        $this->assertDatabaseHas('payment_request_addresses', [
            'payment_request_id' => $paymentRequest->id,
            'allocation_status' => PaymentRequestAddress::STATUS_FAILED,
        ]);
        $event = PaymentRequestAddressEvent::query()
            ->where('event_type', 'allocation_failed')
            ->sole();
        $this->assertStringNotContainsString('must-not-be-persisted', json_encode($event->details));
    }

    public function test_wrong_network_or_chain_configuration_is_rejected_before_provider_use(): void
    {
        $merchant = $this->merchant('Wrong Network Merchant', 'wrong-network@example.test');
        $provider = $this->bindProvider(fn (Merchant $owner, PaymentRequest $request, int $call) => $this->provision($owner, $request, $call));
        $paymentRequest = $this->request($merchant);

        config(['services.bsc.network' => 'mainnet']);

        try {
            app(PaymentRequestAddressService::class)->allocate($paymentRequest);
            $this->fail('Mainnet configuration must be rejected.');
        } catch (PaymentRequestAddressException $exception) {
            $this->assertSame('unsupported_asset', $exception->reason);
        }

        config([
            'services.bsc.network' => 'testnet',
            'services.bsc.chain_id' => 56,
        ]);

        try {
            app(PaymentRequestAddressService::class)->allocate($paymentRequest->fresh());
            $this->fail('A chain other than BSC Testnet chain ID 97 must be rejected.');
        } catch (PaymentRequestAddressException $exception) {
            $this->assertSame('unsupported_asset', $exception->reason);
        }

        $this->assertSame(0, $provider->calls);
    }

    public function test_provider_wallet_with_wrong_network_or_chain_is_rejected(): void
    {
        $merchant = $this->merchant('Wrong Provider Wallet Merchant', 'wrong-provider-wallet@example.test');
        $invalidWallets = [
            ['BSC Mainnet', 97],
            ['BSC Testnet', 56],
        ];
        $provider = $this->bindProvider(function (Merchant $owner, PaymentRequest $request, int $call) use ($invalidWallets) {
            [$network, $chainId] = $invalidWallets[$call - 1];
            $wallet = $this->rawWallet($owner, $request, $call, $network, $chainId);

            return new ProvisionedPaymentRequestAddress($wallet, 'test-provider:invalid-'.$call);
        });
        $service = app(PaymentRequestAddressService::class);

        foreach (array_keys($invalidWallets) as $_index) {
            try {
                $service->allocate($this->request($merchant));
                $this->fail('A provider wallet for the wrong network or chain must be rejected.');
            } catch (PaymentRequestAddressException $exception) {
                $this->assertSame('invalid_wallet', $exception->reason);
            }
        }

        $this->assertSame(2, $provider->calls);
        $this->assertSame(2, PaymentRequestAddress::query()
            ->where('allocation_status', PaymentRequestAddress::STATUS_FAILED)
            ->count());
    }

    public function test_merchant_cannot_view_or_retry_another_merchants_address(): void
    {
        $first = $this->merchant('Address Owner', 'address-owner@example.test');
        $second = $this->merchant('Other Address Merchant', 'other-address@example.test');
        $this->bindProvider(fn (Merchant $owner, PaymentRequest $request, int $call) => $this->provision($owner, $request, $call));
        $paymentRequest = $this->request($first);
        $allocation = app(PaymentRequestAddressService::class)->allocate($paymentRequest);

        $this->actingAs($second['user'], 'merchant')
            ->get(route('merchant.payment-requests.show', $paymentRequest->public_reference))
            ->assertNotFound();

        $this->actingAs($second['user'], 'merchant')
            ->post(route('merchant.payment-requests.address', $paymentRequest->public_reference))
            ->assertNotFound();

        $this->actingAs($first['user'], 'merchant')
            ->get(route('merchant.payment-requests.show', $paymentRequest->public_reference))
            ->assertOk()
            ->assertSee($allocation->public_address)
            ->assertSee('BSC Testnet')
            ->assertDontSee('test-provider:allocation')
            ->assertDontSee('kms:dev');
    }

    public function test_no_private_key_or_seed_phrase_columns_are_added_for_allocations(): void
    {
        $columns = array_merge(
            Schema::getColumnListing('payment_request_addresses'),
            Schema::getColumnListing('payment_request_address_events'),
        );

        $this->assertNotContains('private_key', $columns);
        $this->assertNotContains('seed_phrase', $columns);
        $this->assertNotContains('signer_reference', $columns);
    }

    private function bindProvider(callable $callback, bool $configured = true): object
    {
        $provider = new class($callback, $configured) implements PaymentRequestAddressProvider
        {
            public int $calls = 0;

            private \Closure $callback;

            public function __construct(callable $callback, private readonly bool $configured)
            {
                $this->callback = \Closure::fromCallable($callback);
            }

            public function isConfigured(): bool
            {
                return $this->configured;
            }

            public function provision(
                Merchant $merchant,
                PaymentRequest $paymentRequest,
                string $idempotencyKey,
            ): ProvisionedPaymentRequestAddress {
                $this->calls++;

                return ($this->callback)($merchant, $paymentRequest, $this->calls, $idempotencyKey);
            }
        };
        $this->app->instance(PaymentRequestAddressProvider::class, $provider);

        return $provider;
    }

    private function provision(Merchant $merchant, PaymentRequest $paymentRequest, int $number): ProvisionedPaymentRequestAddress
    {
        $wallet = $this->wallet($merchant, $paymentRequest, $number);

        return new ProvisionedPaymentRequestAddress(
            $wallet,
            'test-provider:allocation-'.$number,
        );
    }

    private function wallet(
        Merchant $merchant,
        PaymentRequest $paymentRequest,
        int $number,
        string $status = 'active',
    ): Wallet {
        return Wallet::query()->create([
            'merchant_id' => $merchant->id,
            'owner_type' => 'customer',
            'owner_reference' => 'payment-request:'.$paymentRequest->public_reference,
            'address' => '0x'.str_pad(dechex($number), 40, '0', STR_PAD_LEFT),
            'signer_reference' => $status === 'active' ? 'kms:testnet/request-'.$paymentRequest->id : null,
            'source' => 'external',
            'network' => 'BSC Testnet',
            'chain_id' => 97,
            'status' => $status,
        ]);
    }

    private function rawWallet(
        Merchant $merchant,
        PaymentRequest $paymentRequest,
        int $number,
        string $network,
        int $chainId,
    ): Wallet {
        $walletId = DB::table('wallets')->insertGetId([
            'merchant_id' => $merchant->id,
            'owner_type' => 'customer',
            'owner_reference' => 'wrong-provider:'.$paymentRequest->public_reference,
            'address' => '0x'.str_pad(dechex($number + 10), 40, '0', STR_PAD_LEFT),
            'signer_reference' => 'kms:testnet/wrong-provider-'.$number,
            'source' => 'external',
            'network' => $network,
            'chain_id' => $chainId,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Wallet::query()->findOrFail($walletId);
    }

    private function request(array $merchant): PaymentRequest
    {
        return app(PaymentRequestService::class)->createForMerchant(
            $merchant['merchant'],
            '1.25',
            now()->addDay(),
        );
    }

    private function merchant(string $name, string $email): array
    {
        $merchant = Merchant::query()->create([
            'name' => $name,
            'status' => 'active',
        ]);
        $user = MerchantUser::query()->create([
            'merchant_id' => $merchant->id,
            'name' => $name.' User',
            'email' => $email,
            'password' => 'A secure merchant password 123!',
        ]);

        return ['merchant' => $merchant, 'user' => $user];
    }
}
