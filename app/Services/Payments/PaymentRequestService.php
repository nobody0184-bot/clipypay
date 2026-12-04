<?php

namespace App\Services\Payments;

use App\Models\Deposit;
use App\Models\DepositLedgerReference;
use App\Models\Merchant;
use App\Models\PaymentRequest;
use App\Models\PaymentRequestEvent;
use App\Services\Blockchain\BscAddress;
use App\Services\Blockchain\TokenAmountFormatter;
use Brick\Math\BigInteger;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;
use LogicException;

class PaymentRequestService
{
    private const OPEN_STATUSES = [
        PaymentRequest::STATUS_PENDING,
        PaymentRequest::STATUS_PARTIALLY_PAID,
    ];

    private const ALLOWED_TRANSITIONS = [
        PaymentRequest::STATUS_PENDING => [
            PaymentRequest::STATUS_PARTIALLY_PAID,
            PaymentRequest::STATUS_PAID,
            PaymentRequest::STATUS_OVERPAID,
            PaymentRequest::STATUS_EXPIRED,
            PaymentRequest::STATUS_CANCELLED,
        ],
        PaymentRequest::STATUS_PARTIALLY_PAID => [
            PaymentRequest::STATUS_PAID,
            PaymentRequest::STATUS_OVERPAID,
            PaymentRequest::STATUS_UNDERPAID,
            PaymentRequest::STATUS_CANCELLED,
        ],
        PaymentRequest::STATUS_PAID => [
            PaymentRequest::STATUS_OVERPAID,
        ],
        PaymentRequest::STATUS_OVERPAID => [],
        PaymentRequest::STATUS_EXPIRED => [],
        PaymentRequest::STATUS_CANCELLED => [],
        PaymentRequest::STATUS_UNDERPAID => [],
    ];

    public function __construct(private readonly TokenAmountFormatter $formatter) {}

    public function supportedAsset(): array
    {
        $contract = config('services.bsc.usdt_contract_address');
        $decimals = (int) config('services.bsc.usdt_decimals', 18);

        if (
            config('services.bsc.network') !== 'testnet'
            || (int) config('services.bsc.chain_id') !== 97
            || ! is_string($contract)
            || trim($contract) === ''
            || $decimals < 0
            || $decimals > 36
        ) {
            throw new LogicException('Payment requests require the configured BSC Testnet cUSDT asset.');
        }

        try {
            $contract = BscAddress::normalize(trim($contract));
        } catch (InvalidArgumentException $exception) {
            throw new LogicException('The configured BSC Testnet cUSDT contract is invalid.', previous: $exception);
        }

        return [
            'network' => 'BSC Testnet',
            'asset_symbol' => 'cUSDT',
            'chain_id' => 97,
            'token_contract' => $contract,
            'token_decimals' => $decimals,
        ];
    }

    public function createForMerchant(
        Merchant $merchant,
        mixed $amount,
        DateTimeInterface $expiresAt,
        ?string $clientReference = null,
        ?array $metadata = null,
    ): PaymentRequest {
        if (! is_string($amount)) {
            throw new InvalidArgumentException('Amount must be provided as a decimal string.');
        }

        $asset = $this->supportedAsset();
        $amountAtomic = $this->toAtomicUnits($amount, $asset['token_decimals']);
        $expiry = Carbon::instance(
            \DateTime::createFromInterface($expiresAt),
        )->utc();

        if ($expiry->lessThanOrEqualTo(now())) {
            throw new InvalidArgumentException('Expiration must be in the future.');
        }

        $clientReference = $this->normalizeClientReference($clientReference);
        $requestHash = $clientReference === null
            ? null
            : $this->requestHash($asset, $amountAtomic, $expiry, $metadata);

        return DB::transaction(function () use (
            $merchant,
            $asset,
            $amountAtomic,
            $expiry,
            $clientReference,
            $requestHash,
            $metadata,
        ): PaymentRequest {
            $lockedMerchant = Merchant::query()
                ->whereKey($merchant->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedMerchant || $lockedMerchant->status !== 'active') {
                throw new LogicException('Payment requests require an active merchant.');
            }

            if ($clientReference !== null) {
                $existing = PaymentRequest::query()
                    ->where('merchant_id', $lockedMerchant->id)
                    ->where('client_reference', $clientReference)
                    ->first();

                if ($existing) {
                    if ($existing->request_hash !== $requestHash) {
                        throw new PaymentRequestIdempotencyException(
                            'This client reference was already used with different request details.'
                        );
                    }

                    return $existing;
                }
            }

            $paymentRequest = PaymentRequest::query()->create([
                'public_reference' => $this->newPublicReference(),
                'merchant_id' => $lockedMerchant->id,
                ...$asset,
                'amount_atomic' => $amountAtomic,
                'amount_display' => $this->formatter->formatAtomic($amountAtomic, $asset['token_decimals']),
                'amount_received_atomic' => '0',
                'status' => PaymentRequest::STATUS_PENDING,
                'expires_at' => $expiry,
                'client_reference' => $clientReference,
                'request_hash' => $requestHash,
                'metadata' => $metadata,
            ]);

            $this->recordEvent(
                $paymentRequest,
                PaymentRequest::STATUS_PENDING,
                'created',
                null,
                ['client_reference' => $clientReference],
            );

            return $paymentRequest;
        }, attempts: 3);
    }

    public function cancelForMerchant(
        Merchant $merchant,
        int $paymentRequestId,
        ?int $actorId = null,
    ): PaymentRequest {
        return DB::transaction(function () use ($merchant, $paymentRequestId, $actorId): PaymentRequest {
            $paymentRequest = PaymentRequest::query()
                ->where('merchant_id', $merchant->id)
                ->whereKey($paymentRequestId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->expireIfDue($paymentRequest)) {
                return $paymentRequest;
            }

            if (! in_array($paymentRequest->status, self::OPEN_STATUSES, true)) {
                throw new LogicException('Only open payment requests can be cancelled.');
            }

            $this->changeStatus(
                $paymentRequest,
                PaymentRequest::STATUS_CANCELLED,
                'cancelled',
                'merchant',
                $actorId,
                ['reason' => 'Cancelled by merchant.'],
            );

            return $paymentRequest;
        }, attempts: 3);
    }

    public function expireDueRequests(?int $merchantId = null, int $limit = 500): int
    {
        if ($limit < 1 || $limit > 5000) {
            throw new InvalidArgumentException('Expiration batch size must be between 1 and 5000.');
        }

        $query = PaymentRequest::query()
            ->whereIn('status', self::OPEN_STATUSES)
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->limit($limit);

        if ($merchantId !== null) {
            $query->where('merchant_id', $merchantId);
        }

        $ids = $query->pluck('id');
        $expired = 0;

        foreach ($ids as $id) {
            $changed = DB::transaction(function () use ($id, $merchantId): bool {
                $requestQuery = PaymentRequest::query()->whereKey($id);

                if ($merchantId !== null) {
                    $requestQuery->where('merchant_id', $merchantId);
                }

                $paymentRequest = $requestQuery->lockForUpdate()->first();

                return $paymentRequest ? $this->expireIfDue($paymentRequest) : false;
            }, attempts: 3);
            $expired += $changed ? 1 : 0;
        }

        return $expired;
    }

    public function applyVerifiedDeposit(Deposit $deposit): PaymentRequest
    {
        return DB::transaction(function () use ($deposit): PaymentRequest {
            $lockedDeposit = Deposit::query()->whereKey($deposit->id)->lockForUpdate()->firstOrFail();

            if ($lockedDeposit->payment_request_id === null) {
                throw new LogicException('Deposit is not associated with a payment request.');
            }

            $paymentRequest = PaymentRequest::query()
                ->whereKey($lockedDeposit->payment_request_id)
                ->where('merchant_id', $lockedDeposit->merchant_id)
                ->lockForUpdate()
                ->firstOrFail();

            $reference = DepositLedgerReference::query()
                ->with('creditEntry')
                ->where('deposit_id', $lockedDeposit->id)
                ->whereNull('reversed_at')
                ->lockForUpdate()
                ->first();

            $creditEntry = $reference?->creditEntry;
            $asset = $this->supportedAsset();

            if (
                $lockedDeposit->status !== Deposit::STATUS_CONFIRMED
                || ! $reference
                || ! $creditEntry
                || ! in_array($creditEntry->entry_type, ['deposit_credit', 'deposit_recredit'], true)
                || $creditEntry->merchant_id !== $paymentRequest->merchant_id
                || $lockedDeposit->chain_id !== $paymentRequest->chain_id
                || strtolower($lockedDeposit->token_contract) !== $paymentRequest->token_contract
                || $lockedDeposit->token_decimals !== $paymentRequest->token_decimals
                || $paymentRequest->chain_id !== $asset['chain_id']
                || $paymentRequest->token_contract !== $asset['token_contract']
                || $paymentRequest->token_decimals !== $asset['token_decimals']
            ) {
                throw new LogicException('Only a confirmed, ledger-credited deposit for the request asset can be applied.');
            }

            $depositAmount = $this->rawAmountAtomic($lockedDeposit->amount_raw);

            if ($creditEntry->amount_atomic !== $depositAmount) {
                throw new LogicException('Deposit amount does not match its ledger credit.');
            }

            $existingEvent = PaymentRequestEvent::query()
                ->where('source_deposit_id', $lockedDeposit->id)
                ->first();

            if ($existingEvent) {
                if (
                    $existingEvent->payment_request_id !== $paymentRequest->id
                    || $existingEvent->merchant_id !== $paymentRequest->merchant_id
                ) {
                    throw new LogicException('Deposit is already recorded against a different payment request.');
                }

                return $paymentRequest;
            }

            if (
                in_array($paymentRequest->status, self::OPEN_STATUSES, true)
                && $paymentRequest->expires_at->lessThanOrEqualTo(now())
            ) {
                $this->expireIfDue($paymentRequest);
            }

            if (! in_array($paymentRequest->status, [
                PaymentRequest::STATUS_PENDING,
                PaymentRequest::STATUS_PARTIALLY_PAID,
                PaymentRequest::STATUS_PAID,
            ], true)) {
                $this->recordEvent(
                    $paymentRequest,
                    $paymentRequest->status,
                    'late_confirmed_deposit',
                    $lockedDeposit->id,
                    [
                        'amount_atomic' => $depositAmount,
                        'reason' => 'Request is expired, underpaid, cancelled, or already overpaid.',
                    ],
                    $paymentRequest->amount_received_atomic,
                );

                return $paymentRequest;
            }

            $received = BigInteger::of($paymentRequest->amount_received_atomic)->plus($depositAmount)->toBase(10);

            if (strlen($received) > 78) {
                throw new LogicException('Total received amount exceeds the supported atomic-unit range.');
            }

            $fromStatus = $paymentRequest->status;
            $requested = BigInteger::of($paymentRequest->amount_atomic);
            $receivedValue = BigInteger::of($received);
            $nextStatus = match ($receivedValue->compareTo($requested)) {
                -1 => PaymentRequest::STATUS_PARTIALLY_PAID,
                0 => PaymentRequest::STATUS_PAID,
                1 => PaymentRequest::STATUS_OVERPAID,
            };

            if ($nextStatus !== $fromStatus) {
                $this->assertTransitionAllowed($fromStatus, $nextStatus);
                $paymentRequest->status = $nextStatus;
            }

            $paymentRequest->amount_received_atomic = $received;

            if ($receivedValue->compareTo($requested) >= 0 && $paymentRequest->paid_at === null) {
                $paymentRequest->paid_at = now();
            }

            $paymentRequest->save();
            $this->recordEvent(
                $paymentRequest,
                $nextStatus,
                'confirmed_deposit_applied',
                $lockedDeposit->id,
                ['amount_atomic' => $depositAmount],
                $received,
                $fromStatus,
            );

            return $paymentRequest;
        }, attempts: 3);
    }

    private function expireIfDue(PaymentRequest $paymentRequest): bool
    {
        if (
            ! in_array($paymentRequest->status, self::OPEN_STATUSES, true)
            || $paymentRequest->expires_at->isFuture()
        ) {
            return false;
        }

        $nextStatus = BigInteger::of($paymentRequest->amount_received_atomic)->isZero()
            ? PaymentRequest::STATUS_EXPIRED
            : PaymentRequest::STATUS_UNDERPAID;

        $this->changeStatus(
            $paymentRequest,
            $nextStatus,
            'expired',
            'system',
            null,
            ['expired_at' => now()->toIso8601String()],
        );

        return true;
    }

    private function changeStatus(
        PaymentRequest $paymentRequest,
        string $nextStatus,
        string $eventType,
        string $actorType,
        ?int $actorId,
        array $details,
    ): void {
        $fromStatus = $paymentRequest->status;
        $this->assertTransitionAllowed($fromStatus, $nextStatus);
        $paymentRequest->status = $nextStatus;

        if (
            in_array($nextStatus, [PaymentRequest::STATUS_PAID, PaymentRequest::STATUS_OVERPAID], true)
            && $paymentRequest->paid_at === null
        ) {
            $paymentRequest->paid_at = now();
        }

        $paymentRequest->save();
        $this->recordEvent($paymentRequest, $nextStatus, $eventType, null, $details, null, $fromStatus, $actorType, $actorId);
    }

    private function assertTransitionAllowed(string $fromStatus, string $toStatus): void
    {
        if (! in_array($toStatus, self::ALLOWED_TRANSITIONS[$fromStatus] ?? [], true)) {
            throw new LogicException("Payment request cannot transition from {$fromStatus} to {$toStatus}.");
        }
    }

    private function recordEvent(
        PaymentRequest $paymentRequest,
        string $toStatus,
        string $eventType,
        ?int $sourceDepositId,
        array $details,
        ?string $amountReceivedAtomic = null,
        ?string $fromStatus = null,
        string $actorType = 'system',
        ?int $actorId = null,
    ): PaymentRequestEvent {
        return PaymentRequestEvent::query()->create([
            'payment_request_id' => $paymentRequest->id,
            'merchant_id' => $paymentRequest->merchant_id,
            'source_deposit_id' => $sourceDepositId,
            'event_type' => $eventType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'amount_received_atomic' => $amountReceivedAtomic,
            'details' => $details,
        ]);
    }

    private function toAtomicUnits(string $amount, int $decimals): string
    {
        if (! preg_match('/^(0|[1-9][0-9]*)(?:\\.([0-9]+))?$/D', $amount, $matches)) {
            throw new InvalidArgumentException('Amount must be a positive decimal string without exponent notation.');
        }

        $whole = $matches[1];
        $fraction = $matches[2] ?? '';

        if (strlen($fraction) > $decimals) {
            throw new InvalidArgumentException("Amount supports at most {$decimals} decimal places.");
        }

        $atomic = ltrim($whole.str_pad($fraction, $decimals, '0'), '0');
        $atomic = $atomic === '' ? '0' : $atomic;

        if ($atomic === '0') {
            throw new InvalidArgumentException('Amount must be greater than zero.');
        }

        if (
            strlen($atomic) > 78
            || BigInteger::of($atomic)->compareTo(BigInteger::fromBase(str_repeat('f', 64), 16)) > 0
        ) {
            throw new InvalidArgumentException('Amount exceeds the supported atomic-unit range.');
        }

        return $atomic;
    }

    private function rawAmountAtomic(string $amountRaw): string
    {
        if (! preg_match('/^0x[a-fA-F0-9]{64}$/', $amountRaw)) {
            throw new InvalidArgumentException('Deposit amount is not a valid uint256 value.');
        }

        return BigInteger::fromBase(substr($amountRaw, 2), 16)->toBase(10);
    }

    private function normalizeClientReference(?string $clientReference): ?string
    {
        if ($clientReference === null || trim($clientReference) === '') {
            return null;
        }

        $clientReference = strtolower(trim($clientReference));

        if (! preg_match('/^[a-z0-9._:-]{1,191}$/', $clientReference)) {
            throw new InvalidArgumentException('Client reference may contain only letters, numbers, dot, underscore, colon, and hyphen.');
        }

        return $clientReference;
    }

    private function requestHash(array $asset, string $amountAtomic, Carbon $expiry, ?array $metadata): string
    {
        try {
            $serialized = json_encode([
                'asset' => $asset,
                'amount_atomic' => $amountAtomic,
                'expires_at' => $expiry->format('Y-m-d\TH:i:s.u\Z'),
                'metadata' => $metadata,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Payment request metadata is not valid JSON data.', previous: $exception);
        }

        return hash('sha256', $serialized);
    }

    private function newPublicReference(): string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $reference = 'cp_'.bin2hex(random_bytes(16));

            if (! PaymentRequest::query()->where('public_reference', $reference)->exists()) {
                return $reference;
            }
        }

        throw new LogicException('Unable to allocate a unique payment reference.');
    }
}
