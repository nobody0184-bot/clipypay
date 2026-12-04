@extends('layouts.merchant')

@section('title', 'Payment request')
@section('heading', 'Payment request')

@section('content')
    <div class="mb-4">
        <a href="{{ route('merchant.payment-requests.index') }}" class="text-[11px] font-medium text-brand hover:text-[#80ebbd]">← All payment requests</a>
    </div>

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-brand/30 bg-brand/10 px-4 py-3 text-xs text-brand">{{ session('status') }}</p>
    @endif
    @if (session('addressAllocationError'))
        <p class="mb-4 rounded-lg border border-[#665127]/60 bg-[#292316]/40 px-4 py-3 text-xs text-[#dbc997]">{{ session('addressAllocationError') }}</p>
    @endif

    <div class="grid gap-4 xl:grid-cols-[minmax(0,1.3fr)_minmax(280px,.7fr)]">
        <section class="panel-card p-5 sm:p-7 xl:order-1">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-[10px] uppercase tracking-[.1em] text-muted">Public reference</p>
                    <p class="mt-1 break-all font-mono text-sm text-primary">{{ $paymentRequest->public_reference }}</p>
                </div>
                <span @class([
                    'status-pill',
                    'status-success' => $paymentRequest->status === 'paid',
                    'status-error' => in_array($paymentRequest->status, ['expired', 'cancelled', 'underpaid'], true),
                    'status-pending' => in_array($paymentRequest->status, ['pending', 'partially_paid', 'overpaid'], true),
                ])>{{ str($paymentRequest->status)->replace('_', ' ')->title() }}</span>
            </div>

            <div class="mt-7 grid gap-5 sm:grid-cols-2">
                <div>
                    <p class="text-[10px] text-muted">Requested amount</p>
                    <p class="mt-1 font-mono text-lg text-primary">{{ $paymentRequest->amount_display }} {{ $paymentRequest->asset_symbol }}</p>
                </div>
                <div>
                    <p class="text-[10px] text-muted">Confirmed amount received</p>
                    <p class="mt-1 font-mono text-lg text-primary">{{ $amountReceivedDisplay }} {{ $paymentRequest->asset_symbol }}</p>
                </div>
                <div>
                    <p class="text-[10px] text-muted">Network</p>
                    <p class="mt-1 text-xs text-secondary">{{ $paymentRequest->network }} · Chain {{ $paymentRequest->chain_id }}</p>
                </div>
                <div>
                    <p class="text-[10px] text-muted">Token contract</p>
                    <p class="mt-1 break-all font-mono text-[10px] text-secondary">{{ $paymentRequest->token_contract }}</p>
                </div>
                <div>
                    <p class="text-[10px] text-muted">Created</p>
                    <p class="mt-1 text-xs text-secondary">{{ $paymentRequest->created_at->format('M j, Y H:i:s') }}</p>
                </div>
                <div>
                    <p class="text-[10px] text-muted">Expires</p>
                    <p class="mt-1 text-xs text-secondary">{{ $paymentRequest->expires_at->format('M j, Y H:i:s') }}</p>
                </div>
                @if ($paymentRequest->paid_at)
                    <div>
                        <p class="text-[10px] text-muted">Paid at</p>
                        <p class="mt-1 text-xs text-secondary">{{ $paymentRequest->paid_at->format('M j, Y H:i:s') }}</p>
                    </div>
                @endif
                @if ($paymentRequest->client_reference)
                    <div>
                        <p class="text-[10px] text-muted">Your client reference</p>
                        <p class="mt-1 break-all font-mono text-[10px] text-secondary">{{ $paymentRequest->client_reference }}</p>
                    </div>
                @endif
            </div>

            @if (in_array($paymentRequest->status, ['pending', 'partially_paid'], true) && $paymentRequest->expires_at->isFuture())
                <form method="POST" action="{{ route('merchant.payment-requests.cancel', $paymentRequest->public_reference) }}" class="mt-7 border-t border-line pt-4">
                    @csrf
                    <button type="submit" class="button-secondary">Cancel request</button>
                    @error('payment_request')<p class="mt-2 text-[10px] text-red-400">{{ $message }}</p>@enderror
                </form>
            @endif
        </section>

        <section class="panel-card p-5 sm:p-7 xl:order-3 xl:col-span-2">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-sm font-semibold text-primary">Receiving address</h2>
                    <p class="mt-1 text-[10px] text-muted">Each payment request uses its own BSC Testnet address. Private keys and signer references are never shown.</p>
                </div>
                <span @class([
                    'status-pill',
                    'status-success' => $addressIsActive,
                    'status-error' => in_array($addressAllocationStatus, ['failed', 'revoked'], true),
                    'status-pending' => ! $addressIsActive && ! in_array($addressAllocationStatus, ['failed', 'revoked'], true),
                ])>{{ str($addressAllocationStatus)->title() }}</span>
            </div>

            @if ($addressIsActive && in_array($paymentRequest->status, ['pending', 'partially_paid'], true) && $paymentRequest->expires_at->isFuture())
                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <p class="text-[10px] text-muted">Public receiving address</p>
                        <p class="mt-1 break-all rounded-lg border border-line bg-[#111820] px-3 py-2.5 font-mono text-xs text-primary">{{ $addressAllocation->public_address }}</p>
                    </div>
                    <div>
                        <p class="text-[10px] text-muted">Network / chain</p>
                        <p class="mt-1 text-xs text-secondary">BSC Testnet · Chain ID 97</p>
                    </div>
                    <div>
                        <p class="text-[10px] text-muted">Asset / amount</p>
                        <p class="mt-1 font-mono text-xs text-secondary">{{ $paymentRequest->amount_display }} cUSDT</p>
                    </div>
                    <div>
                        <p class="text-[10px] text-muted">Expires at</p>
                        <p class="mt-1 text-xs text-secondary">{{ $paymentRequest->expires_at->format('M j, Y H:i:s') }}</p>
                    </div>
                </div>
            @elseif (! in_array($paymentRequest->status, ['pending', 'partially_paid'], true) || $paymentRequest->expires_at->isPast())
                <p class="mt-4 text-[11px] text-muted">This request is closed or expired. Do not send funds to its address.</p>
            @elseif (! $addressProviderConfigured || $addressAllocationStatus === 'unconfigured')
                <p class="mt-4 text-[11px] leading-5 text-muted">
                    No secure address provider is configured, so an address has not been assigned. Address provisioning fails closed; configure an approved testnet wallet provider before accepting payments.
                </p>
            @elseif ($addressAllocationStatus === 'failed' || $addressAllocationStatus === 'revoked')
                <p class="mt-4 text-[11px] leading-5 text-muted">The address is unavailable. Do not send funds until a valid address is allocated.</p>
            @else
                <p class="mt-4 text-[11px] text-muted">No receiving address is allocated yet.</p>
            @endif

            @if ($addressCanAllocate)
                <form method="POST" action="{{ route('merchant.payment-requests.address', $paymentRequest->public_reference) }}" class="mt-5">
                    @csrf
                    <button type="submit" class="button-secondary border-brand/40 text-brand hover:border-brand">
                        {{ $addressProviderConfigured ? 'Allocate or retry address' : 'Check address provider' }}
                    </button>
                </form>
            @endif

            @if ($addressEvents->isNotEmpty())
                <ol class="mt-5 space-y-2 border-t border-line pt-4">
                    @foreach ($addressEvents as $addressEvent)
                        <li class="flex flex-wrap justify-between gap-2 text-[10px]">
                            <span class="text-secondary">{{ str($addressEvent->event_type)->replace('_', ' ')->title() }}</span>
                            <time class="text-muted">{{ $addressEvent->created_at->format('M j, Y H:i:s') }}</time>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>

        <section class="panel-card p-5 xl:order-2">
            <h2 class="text-sm font-semibold text-primary">Payment status history</h2>
            <ol class="mt-4 space-y-4">
                @foreach ($events as $event)
                    <li class="relative border-l border-line pl-4">
                        <span class="absolute -left-[4px] top-1 h-1.5 w-1.5 rounded-full bg-brand"></span>
                        <p class="text-[11px] font-medium text-secondary">{{ str($event->event_type)->replace('_', ' ')->title() }}</p>
                        @if ($event->from_status !== null && $event->from_status !== $event->to_status)
                            <p class="mt-1 text-[10px] text-muted">{{ str($event->from_status)->replace('_', ' ')->title() }} → {{ str($event->to_status)->replace('_', ' ')->title() }}</p>
                        @else
                            <p class="mt-1 text-[10px] text-muted">{{ str($event->to_status)->replace('_', ' ')->title() }}</p>
                        @endif
                        <p class="mt-1 text-[9px] text-muted">{{ $event->created_at->format('M j, Y H:i:s') }}</p>
                    </li>
                @endforeach
            </ol>
        </section>
    </div>

    <p class="mt-4 rounded-lg border border-[#665127]/60 bg-[#292316]/40 px-4 py-3 text-[10px] leading-5 text-[#dbc997]">
        Address allocation does not associate scanner-detected deposits with requests yet. A request can only become paid after matching deposit confirmation and ledger-credit integration are enabled.
    </p>
@endsection
