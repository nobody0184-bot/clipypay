<?php

namespace App\Http\Controllers;

use App\Models\Merchant;
use App\Models\PaymentRequest;
use App\Models\PaymentRequestAddress;
use App\Models\PaymentRequestAddressEvent;
use App\Models\PaymentRequestEvent;
use App\Services\Blockchain\TokenAmountFormatter;
use App\Services\Payments\Addresses\PaymentRequestAddressService;
use App\Services\Payments\PaymentRequestAddressException;
use App\Services\Payments\PaymentRequestIdempotencyException;
use App\Services\Payments\PaymentRequestService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;

class MerchantPaymentRequestController extends Controller
{
    public function index(Request $request, PaymentRequestService $paymentRequests): View
    {
        $merchant = $this->merchant($request);
        $paymentRequests->expireDueRequests($merchant->id);

        return view('merchant.payment-requests.index', [
            'paymentRequests' => PaymentRequest::query()
                ->where('merchant_id', $merchant->id)
                ->latest()
                ->paginate(15),
        ]);
    }

    public function create(Request $request, PaymentRequestService $paymentRequests): View
    {
        return view('merchant.payment-requests.create', [
            'asset' => $paymentRequests->supportedAsset(),
            'defaultExpiresAt' => now()->addDay()->format('Y-m-d\TH:i'),
        ]);
    }

    public function store(
        Request $request,
        PaymentRequestService $paymentRequests,
        PaymentRequestAddressService $addresses,
    ): RedirectResponse {
        $validated = $request->validate([
            'amount' => ['required', 'string', 'max:100'],
            'expires_at' => ['required', 'date', 'after:now'],
            'client_reference' => ['nullable', 'string', 'max:191', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        try {
            $paymentRequest = $paymentRequests->createForMerchant(
                $this->merchant($request),
                $validated['amount'],
                CarbonImmutable::parse($validated['expires_at']),
                $validated['client_reference'] ?? null,
            );
        } catch (PaymentRequestIdempotencyException $exception) {
            throw ValidationException::withMessages([
                'client_reference' => $exception->getMessage(),
            ]);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'amount' => $exception->getMessage(),
            ]);
        }

        try {
            $addresses->allocate($paymentRequest, $request->user('merchant')?->id);
        } catch (PaymentRequestAddressException $exception) {
            return redirect()
                ->route('merchant.payment-requests.show', $paymentRequest->public_reference)
                ->with('addressAllocationError', $exception->getMessage());
        }

        return redirect()
            ->route('merchant.payment-requests.show', $paymentRequest->public_reference)
            ->with('status', 'Payment request created with a unique BSC Testnet receiving address.');
    }

    public function show(
        Request $request,
        string $publicReference,
        PaymentRequestService $paymentRequests,
        PaymentRequestAddressService $addresses,
        TokenAmountFormatter $amountFormatter,
    ): View {
        $merchant = $this->merchant($request);
        $paymentRequest = PaymentRequest::query()
            ->where('merchant_id', $merchant->id)
            ->where('public_reference', $publicReference)
            ->firstOrFail();

        $paymentRequests->expireDueRequests($merchant->id);
        $paymentRequest->refresh();
        $addressAllocation = PaymentRequestAddress::query()
            ->with('wallet:id,merchant_id,address,network,chain_id,status')
            ->where('merchant_id', $merchant->id)
            ->where('payment_request_id', $paymentRequest->id)
            ->first();
        $addressProviderConfigured = $addresses->isConfigured();
        $requestIsOpen = in_array($paymentRequest->status, [
            PaymentRequest::STATUS_PENDING,
            PaymentRequest::STATUS_PARTIALLY_PAID,
        ], true) && $paymentRequest->expires_at->isFuture();
        $wallet = $addressAllocation?->wallet;
        $addressIsActive = $addressAllocation?->allocation_status === PaymentRequestAddress::STATUS_ACTIVE
            && $addressAllocation->merchant_id === $merchant->id
            && $addressAllocation->network === $paymentRequest->network
            && $addressAllocation->chain_id === $paymentRequest->chain_id
            && $addressAllocation->token_contract === strtolower($paymentRequest->token_contract)
            && $paymentRequest->network === 'BSC Testnet'
            && $paymentRequest->chain_id === 97
            && $paymentRequest->asset_symbol === 'cUSDT'
            && $wallet?->merchant_id === $merchant->id
            && $wallet?->network === 'BSC Testnet'
            && $wallet?->chain_id === 97
            && $wallet?->status === 'active'
            && strtolower((string) $wallet?->address) === $addressAllocation?->public_address;

        return view('merchant.payment-requests.show', [
            'paymentRequest' => $paymentRequest,
            'amountReceivedDisplay' => $amountFormatter->formatAtomic(
                $paymentRequest->amount_received_atomic,
                $paymentRequest->token_decimals,
            ),
            'addressAllocation' => $addressAllocation,
            'addressProviderConfigured' => $addressProviderConfigured,
            'addressIsActive' => $addressIsActive,
            'addressCanAllocate' => $requestIsOpen && ! $addressIsActive
                && ! in_array($addressAllocation?->allocation_status, [
                    PaymentRequestAddress::STATUS_PROVISIONING,
                    PaymentRequestAddress::STATUS_REVOKED,
                ], true),
            'addressAllocationStatus' => $addressAllocation === null
                ? ($addressProviderConfigured ? 'not allocated' : 'unconfigured')
                : (! $addressIsActive && $addressAllocation->allocation_status === PaymentRequestAddress::STATUS_ACTIVE
                    ? 'revoked'
                    : str($addressAllocation->allocation_status)->replace('_', ' ')->toString()),
            'addressEvents' => PaymentRequestAddressEvent::query()
                ->where('merchant_id', $merchant->id)
                ->where('payment_request_id', $paymentRequest->id)
                ->orderBy('id')
                ->get(['id', 'event_type', 'from_status', 'to_status', 'created_at']),
            'events' => PaymentRequestEvent::query()
                ->where('merchant_id', $merchant->id)
                ->where('payment_request_id', $paymentRequest->id)
                ->orderBy('id')
                ->get(['id', 'event_type', 'from_status', 'to_status', 'created_at']),
        ]);
    }

    public function allocateAddress(
        Request $request,
        string $publicReference,
        PaymentRequestAddressService $addresses,
    ): RedirectResponse {
        $merchant = $this->merchant($request);
        $paymentRequest = PaymentRequest::query()
            ->where('merchant_id', $merchant->id)
            ->where('public_reference', $publicReference)
            ->firstOrFail();

        try {
            $addresses->allocate($paymentRequest, $request->user('merchant')?->id);
        } catch (PaymentRequestAddressException $exception) {
            return redirect()
                ->route('merchant.payment-requests.show', $publicReference)
                ->with('addressAllocationError', $exception->getMessage());
        }

        return redirect()
            ->route('merchant.payment-requests.show', $publicReference)
            ->with('status', 'A unique BSC Testnet receiving address is allocated.');
    }

    public function cancel(Request $request, string $publicReference, PaymentRequestService $paymentRequests): RedirectResponse
    {
        $merchant = $this->merchant($request);
        $ownedRequest = PaymentRequest::query()
            ->where('merchant_id', $merchant->id)
            ->where('public_reference', $publicReference)
            ->firstOrFail();

        try {
            $paymentRequests->cancelForMerchant(
                $merchant,
                $ownedRequest->id,
                $request->user('merchant')?->id,
            );
        } catch (LogicException $exception) {
            throw ValidationException::withMessages([
                'payment_request' => $exception->getMessage(),
            ]);
        }

        return redirect()->route('merchant.payment-requests.show', $publicReference);
    }

    private function merchant(Request $request): Merchant
    {
        return $request->attributes->get('currentMerchant') ?? abort(403);
    }
}
