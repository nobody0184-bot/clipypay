<?php

namespace Tests\Feature;

use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Models\PaymentRequest;
use App\Models\PaymentRequestEvent;
use App\Services\Payments\PaymentRequestIdempotencyException;
use App\Services\Payments\PaymentRequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Tests\TestCase;

class PaymentRequestTest extends TestCase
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

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_merchant_can_create_and_view_a_payment_request(): void
    {
        $merchant = $this->merchant('Payment Request Merchant', 'requests@example.test');

        $this->actingAs($merchant['user'], 'merchant')
            ->post(route('merchant.payment-requests.store'), [
                'amount' => '10.250000000000000001',
                'expires_at' => now()->addDay()->format('Y-m-d\TH:i'),
                'client_reference' => 'order-123',
            ])
            ->assertRedirect();

        $paymentRequest = PaymentRequest::query()->sole();

        $this->assertSame('10250000000000000001', $paymentRequest->amount_atomic);
        $this->assertSame('10.250000000000000001', $paymentRequest->amount_display);
        $this->assertSame('pending', $paymentRequest->status);
        $this->assertMatchesRegularExpression('/^cp_[a-f0-9]{32}$/', $paymentRequest->public_reference);
        $this->assertDatabaseHas('payment_request_events', [
            'payment_request_id' => $paymentRequest->id,
            'event_type' => 'created',
            'to_status' => 'pending',
        ]);
        $this->assertDatabaseHas('payment_request_addresses', [
            'payment_request_id' => $paymentRequest->id,
            'allocation_status' => 'unconfigured',
            'public_address' => null,
        ]);
        $this->assertDatabaseHas('payment_request_address_events', [
            'payment_request_id' => $paymentRequest->id,
            'event_type' => 'provider_unconfigured',
        ]);

        $this->get(route('merchant.payment-requests.index'))
            ->assertOk()
            ->assertSee($paymentRequest->public_reference)
            ->assertSee('10.250000000000000001');
        $this->get(route('merchant.payment-requests.show', $paymentRequest->public_reference))
            ->assertOk()
            ->assertSee($paymentRequest->public_reference)
            ->assertSee('No secure address provider is configured')
            ->assertSee('Unconfigured');
    }

    public function test_merchant_cannot_access_another_merchants_payment_request(): void
    {
        $first = $this->merchant('First Merchant', 'first@example.test');
        $second = $this->merchant('Second Merchant', 'second@example.test');
        $paymentRequest = app(PaymentRequestService::class)->createForMerchant(
            $first['merchant'],
            '1',
            now()->addDay(),
        );

        $this->actingAs($second['user'], 'merchant')
            ->get(route('merchant.payment-requests.show', $paymentRequest->public_reference))
            ->assertNotFound();

        $this->actingAs($second['user'], 'merchant')
            ->post(route('merchant.payment-requests.cancel', $paymentRequest->public_reference))
            ->assertNotFound();

        $this->assertSame('pending', $paymentRequest->fresh()->status);
    }

    public function test_public_references_are_unique_and_client_idempotency_is_safe(): void
    {
        $merchant = $this->merchant('Idempotency Merchant', 'idempotency@example.test');
        $service = app(PaymentRequestService::class);
        $expiresAt = now()->addDay();

        $first = $service->createForMerchant($merchant['merchant'], '1.25', $expiresAt, 'order-1');
        $retry = $service->createForMerchant($merchant['merchant'], '1.25', $expiresAt, 'ORDER-1');
        $different = $service->createForMerchant($merchant['merchant'], '1.25', $expiresAt);

        $this->assertSame($first->id, $retry->id);
        $this->assertNotSame($first->public_reference, $different->public_reference);
        $this->assertDatabaseCount('payment_requests', 2);

        try {
            $service->createForMerchant($merchant['merchant'], '2', $expiresAt, 'order-1');
            $this->fail('A reused idempotency reference with changed details must fail.');
        } catch (PaymentRequestIdempotencyException) {
            $this->assertDatabaseCount('payment_requests', 2);
        }
    }

    public function test_amounts_require_exact_positive_decimal_strings_with_supported_precision(): void
    {
        $merchant = $this->merchant('Amount Validation Merchant', 'amounts@example.test');
        $service = app(PaymentRequestService::class);

        foreach (['0', '0.000000000000000000', '1e-3', '1.0000000000000000001', '01.2'] as $amount) {
            try {
                $service->createForMerchant($merchant['merchant'], $amount, now()->addDay());
                $this->fail("Expected {$amount} to be rejected.");
            } catch (InvalidArgumentException) {
                $this->assertDatabaseCount('payment_requests', 0);
            }
        }

        try {
            $service->createForMerchant($merchant['merchant'], 1.25, now()->addDay());
            $this->fail('Numeric financial input must not be coerced to a string.');
        } catch (InvalidArgumentException) {
            $this->assertDatabaseCount('payment_requests', 0);
        }

        $this->actingAs($merchant['user'], 'merchant')
            ->from(route('merchant.payment-requests.create'))
            ->post(route('merchant.payment-requests.store'), [
                'amount' => '1.0000000000000000001',
                'expires_at' => now()->addDay()->format('Y-m-d\TH:i'),
            ])
            ->assertSessionHasErrors('amount');
    }

    public function test_expiration_is_audited_and_expired_request_stays_unpaid(): void
    {
        Carbon::setTestNow(now());
        $merchant = $this->merchant('Expiry Merchant', 'expiry@example.test');
        $paymentRequest = app(PaymentRequestService::class)->createForMerchant(
            $merchant['merchant'],
            '5',
            now()->addMinute(),
        );

        Carbon::setTestNow(now()->addMinutes(2));
        $this->assertSame(1, app(PaymentRequestService::class)->expireDueRequests($merchant['merchant']->id));

        $paymentRequest->refresh();
        $this->assertSame(PaymentRequest::STATUS_EXPIRED, $paymentRequest->status);
        $this->assertNull($paymentRequest->paid_at);
        $this->assertDatabaseHas('payment_request_events', [
            'payment_request_id' => $paymentRequest->id,
            'from_status' => PaymentRequest::STATUS_PENDING,
            'to_status' => PaymentRequest::STATUS_EXPIRED,
            'event_type' => 'expired',
        ]);

    }

    public function test_merchant_can_cancel_an_open_request_and_the_change_is_audited(): void
    {
        $merchant = $this->merchant('Cancellation Merchant', 'cancel@example.test');
        $paymentRequest = app(PaymentRequestService::class)->createForMerchant(
            $merchant['merchant'],
            '2',
            now()->addDay(),
        );

        $this->actingAs($merchant['user'], 'merchant')
            ->post(route('merchant.payment-requests.cancel', $paymentRequest->public_reference))
            ->assertRedirect(route('merchant.payment-requests.show', $paymentRequest->public_reference));

        $this->assertSame(PaymentRequest::STATUS_CANCELLED, $paymentRequest->fresh()->status);
        $this->assertDatabaseHas('payment_request_events', [
            'payment_request_id' => $paymentRequest->id,
            'from_status' => PaymentRequest::STATUS_PENDING,
            'to_status' => PaymentRequest::STATUS_CANCELLED,
            'event_type' => 'cancelled',
        ]);
    }

    public function test_payment_request_events_cannot_be_updated_or_deleted(): void
    {
        $merchant = $this->merchant('Immutable Event Merchant', 'immutable@example.test');
        $paymentRequest = app(PaymentRequestService::class)->createForMerchant(
            $merchant['merchant'],
            '1',
            now()->addDay(),
        );
        $event = PaymentRequestEvent::query()->sole();

        try {
            $event->update(['to_status' => 'paid']);
            $this->fail('Payment request events must be immutable.');
        } catch (\LogicException) {
            $this->assertSame('pending', $event->fresh()->to_status);
        }

        try {
            $event->delete();
            $this->fail('Payment request events must not be deletable.');
        } catch (\LogicException) {
            $this->assertDatabaseHas('payment_request_events', [
                'payment_request_id' => $paymentRequest->id,
                'event_type' => 'created',
            ]);
        }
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
