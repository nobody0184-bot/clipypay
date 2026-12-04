<?php

namespace App\Services\Payments\Addresses;

use App\Models\Deposit;
use App\Models\Merchant;
use App\Models\PaymentRequest;
use App\Models\PaymentRequestAddress;
use App\Models\PaymentRequestAddressEvent;
use App\Models\Wallet;
use App\Services\Blockchain\BscAddress;
use App\Services\Payments\PaymentRequestAddressException;
use App\Services\Payments\PaymentRequestService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use Throwable;

class PaymentRequestAddressService
{
    private const OPEN_STATUSES = [
        PaymentRequest::STATUS_PENDING,
        PaymentRequest::STATUS_PARTIALLY_PAID,
    ];

    public function __construct(
        private readonly PaymentRequestAddressProvider $provider,
        private readonly PaymentRequestService $paymentRequests,
    ) {}

    public function isConfigured(): bool
    {
        return $this->provider->isConfigured();
    }

    public function allocate(
        PaymentRequest $paymentRequest,
        ?int $actorId = null,
    ): PaymentRequestAddress {
        $failure = null;
        $allocation = DB::transaction(function () use ($paymentRequest, $actorId, &$failure): PaymentRequestAddress {
            $lockedRequest = PaymentRequest::query()
                ->whereKey($paymentRequest->id)
                ->lockForUpdate()
                ->firstOrFail();
            $merchant = Merchant::query()
                ->whereKey($lockedRequest->merchant_id)
                ->lockForUpdate()
                ->first();

            if (! $merchant || $merchant->status !== 'active') {
                throw new PaymentRequestAddressException(
                    'An active merchant account is required for address allocation.',
                    'merchant_inactive',
                );
            }

            $allocation = PaymentRequestAddress::query()
                ->where('payment_request_id', $lockedRequest->id)
                ->lockForUpdate()
                ->first();

            if ($allocation?->allocation_status === PaymentRequestAddress::STATUS_ACTIVE) {
                return $this->returnExistingAllocation($allocation, $lockedRequest, $actorId, $failure);
            }

            if ($allocation?->allocation_status === PaymentRequestAddress::STATUS_PROVISIONING) {
                throw new PaymentRequestAddressException(
                    'Address allocation is already in progress. Please retry shortly.',
                    'in_progress',
                );
            }

            if ($allocation?->allocation_status === PaymentRequestAddress::STATUS_REVOKED) {
                throw new PaymentRequestAddressException(
                    'The request address was revoked and cannot be reassigned automatically.',
                    'wallet_unavailable',
                );
            }

            if (
                ! in_array($lockedRequest->status, self::OPEN_STATUSES, true)
                || $lockedRequest->expires_at->lessThanOrEqualTo(now())
            ) {
                throw new PaymentRequestAddressException(
                    'An address cannot be allocated to an expired or closed payment request.',
                    'request_ineligible',
                );
            }

            $allocation ??= new PaymentRequestAddress([
                'payment_request_id' => $lockedRequest->id,
                'merchant_id' => $lockedRequest->merchant_id,
                'network' => $lockedRequest->network,
                'chain_id' => $lockedRequest->chain_id,
                'token_contract' => strtolower($lockedRequest->token_contract),
            ]);

            try {
                $asset = $this->paymentRequests->supportedAsset();
            } catch (LogicException $exception) {
                $this->recordFailure(
                    $allocation,
                    $lockedRequest,
                    $actorId,
                    'unsupported_asset',
                    PaymentRequestAddress::STATUS_FAILED,
                );
                $failure = new PaymentRequestAddressException(
                    'Address allocation requires the configured BSC Testnet cUSDT asset.',
                    'unsupported_asset',
                    $exception,
                );

                return $allocation;
            }

            if (
                $lockedRequest->network !== $asset['network']
                || $lockedRequest->chain_id !== $asset['chain_id']
                || $lockedRequest->asset_symbol !== $asset['asset_symbol']
                || strtolower($lockedRequest->token_contract) !== $asset['token_contract']
                || $lockedRequest->token_decimals !== $asset['token_decimals']
            ) {
                $this->recordFailure(
                    $allocation,
                    $lockedRequest,
                    $actorId,
                    'unsupported_asset',
                    PaymentRequestAddress::STATUS_FAILED,
                );
                $failure = new PaymentRequestAddressException(
                    'Address allocation is limited to the configured BSC Testnet cUSDT asset.',
                    'unsupported_asset',
                );

                return $allocation;
            }

            if (! $this->provider->isConfigured()) {
                $previousStatus = $allocation->exists ? $allocation->allocation_status : null;
                $allocation->allocation_status = PaymentRequestAddress::STATUS_UNCONFIGURED;
                $allocation->save();
                $this->recordEvent(
                    $allocation,
                    $lockedRequest,
                    'provider_unconfigured',
                    $previousStatus,
                    PaymentRequestAddress::STATUS_UNCONFIGURED,
                    $actorId,
                );
                $failure = new PaymentRequestAddressException(
                    'No secure address provider is configured. Address provisioning is disabled.',
                    'provider_unconfigured',
                );

                return $allocation;
            }

            $previousStatus = $allocation->exists ? $allocation->allocation_status : null;
            $allocation->allocation_status = PaymentRequestAddress::STATUS_PROVISIONING;
            $allocation->save();
            $this->recordEvent(
                $allocation,
                $lockedRequest,
                'allocation_started',
                $previousStatus,
                PaymentRequestAddress::STATUS_PROVISIONING,
                $actorId,
            );

            try {
                $provisioned = $this->provider->provision(
                    $merchant,
                    $lockedRequest,
                    hash('sha256', 'payment-request-address'."\0".$lockedRequest->id),
                );
            } catch (Throwable $exception) {
                $this->recordFailure(
                    $allocation,
                    $lockedRequest,
                    $actorId,
                    'provider_failure',
                    PaymentRequestAddress::STATUS_FAILED,
                    PaymentRequestAddress::STATUS_PROVISIONING,
                );
                $failure = new PaymentRequestAddressException(
                    'Address allocation failed safely. Verify the configured provider and retry.',
                    'provider_failure',
                    $exception,
                );

                return $allocation;
            }

            try {
                [$wallet, $address, $providerReference] = $this->validateProvisionedAddress(
                    $provisioned,
                    $merchant,
                    $allocation,
                    $asset,
                );
            } catch (PaymentRequestAddressException $exception) {
                $this->recordFailure(
                    $allocation,
                    $lockedRequest,
                    $actorId,
                    $exception->reason,
                    PaymentRequestAddress::STATUS_FAILED,
                    PaymentRequestAddress::STATUS_PROVISIONING,
                );
                $failure = $exception;

                return $allocation;
            }

            $allocation->fill([
                'wallet_id' => $wallet->id,
                'network' => $asset['network'],
                'chain_id' => $asset['chain_id'],
                'token_contract' => $asset['token_contract'],
                'public_address' => $address,
                'provider_reference' => $providerReference,
                'allocation_status' => PaymentRequestAddress::STATUS_ACTIVE,
            ])->save();
            $this->recordEvent(
                $allocation,
                $lockedRequest,
                'address_allocated',
                PaymentRequestAddress::STATUS_PROVISIONING,
                PaymentRequestAddress::STATUS_ACTIVE,
                $actorId,
            );

            return $allocation;
        });

        if ($failure instanceof PaymentRequestAddressException) {
            throw $failure;
        }

        return $allocation;
    }

    private function returnExistingAllocation(
        PaymentRequestAddress $allocation,
        PaymentRequest $paymentRequest,
        ?int $actorId,
        ?PaymentRequestAddressException &$failure,
    ): PaymentRequestAddress {
        $wallet = Wallet::query()->whereKey($allocation->wallet_id)->lockForUpdate()->first();

        if (
            ! $wallet
            || $allocation->merchant_id !== $paymentRequest->merchant_id
            || $allocation->network !== $paymentRequest->network
            || $allocation->chain_id !== $paymentRequest->chain_id
            || $allocation->token_contract !== strtolower($paymentRequest->token_contract)
            || $wallet->merchant_id !== $paymentRequest->merchant_id
            || $wallet->network !== $allocation->network
            || $wallet->chain_id !== $allocation->chain_id
            || $wallet->status !== 'active'
            || strtolower($wallet->address) !== $allocation->public_address
        ) {
            $allocation->allocation_status = PaymentRequestAddress::STATUS_REVOKED;
            $allocation->save();
            $this->recordEvent(
                $allocation,
                $paymentRequest,
                'wallet_unavailable',
                PaymentRequestAddress::STATUS_ACTIVE,
                PaymentRequestAddress::STATUS_REVOKED,
                $actorId,
            );
            $failure = new PaymentRequestAddressException(
                'The allocated wallet is no longer active. This request cannot be reassigned automatically.',
                'wallet_unavailable',
            );
        }

        return $allocation;
    }

    private function validateProvisionedAddress(
        ProvisionedPaymentRequestAddress $provisioned,
        Merchant $merchant,
        PaymentRequestAddress $allocation,
        array $asset,
    ): array {
        $providedWallet = $provisioned->wallet;

        if (! $providedWallet->exists || $providedWallet->getKey() === null) {
            throw new PaymentRequestAddressException(
                'The configured provider did not return a registered wallet.',
                'invalid_wallet',
            );
        }

        $wallet = Wallet::query()->whereKey($providedWallet->getKey())->lockForUpdate()->first();

        if (
            ! $wallet
            || $wallet->merchant_id !== $merchant->id
            || $wallet->network !== $asset['network']
            || $wallet->chain_id !== $asset['chain_id']
            || $wallet->status !== 'active'
        ) {
            throw new PaymentRequestAddressException(
                'The configured provider returned an inactive or mismatched wallet.',
                'invalid_wallet',
            );
        }

        try {
            $address = BscAddress::normalize($wallet->address);
        } catch (InvalidArgumentException $exception) {
            throw new PaymentRequestAddressException(
                'The configured provider returned an invalid BSC address.',
                'invalid_address',
                $exception,
            );
        }

        if (
            $wallet->source !== 'external'
            || (
                $allocation->public_address !== null
                && $address !== $allocation->public_address
            )
            || Deposit::query()->where('wallet_id', $wallet->id)->exists()
            || PaymentRequestAddress::query()
                ->where('network', $asset['network'])
                ->where('chain_id', $asset['chain_id'])
                ->where('token_contract', $asset['token_contract'])
                ->where('public_address', $address)
                ->where('id', '<>', $allocation->id)
                ->exists()
            || PaymentRequestAddress::query()
                ->where('wallet_id', $wallet->id)
                ->where('id', '<>', $allocation->id)
                ->exists()
        ) {
            throw new PaymentRequestAddressException(
                'The provider address is already used or is not eligible for this request.',
                'address_already_used',
            );
        }

        $providerReference = trim($provisioned->providerReference);

        if (
            $providerReference === ''
            || strlen($providerReference) > 191
            || ! preg_match('#^[A-Za-z0-9][A-Za-z0-9._:/-]*$#D', $providerReference)
        ) {
            throw new PaymentRequestAddressException(
                'The configured provider returned an invalid provider reference.',
                'invalid_provider_reference',
            );
        }

        return [$wallet, $address, $providerReference];
    }

    private function recordFailure(
        PaymentRequestAddress $allocation,
        PaymentRequest $paymentRequest,
        ?int $actorId,
        string $reason,
        string $status,
        ?string $fromStatus = null,
    ): void {
        $fromStatus ??= $allocation->exists ? $allocation->allocation_status : null;
        $allocation->allocation_status = $status;
        $allocation->save();
        $this->recordEvent(
            $allocation,
            $paymentRequest,
            'allocation_failed',
            $fromStatus,
            $status,
            $actorId,
            ['reason' => $reason],
        );
    }

    private function recordEvent(
        PaymentRequestAddress $allocation,
        PaymentRequest $paymentRequest,
        string $eventType,
        ?string $fromStatus,
        string $toStatus,
        ?int $actorId,
        array $details = [],
    ): PaymentRequestAddressEvent {
        return PaymentRequestAddressEvent::query()->create([
            'payment_request_address_id' => $allocation->id,
            'payment_request_id' => $paymentRequest->id,
            'merchant_id' => $paymentRequest->merchant_id,
            'event_type' => $eventType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'actor_type' => $actorId === null ? 'system' : 'merchant',
            'actor_id' => $actorId,
            'details' => $details === [] ? null : $details,
        ]);
    }
}
