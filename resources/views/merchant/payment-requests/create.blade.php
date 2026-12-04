@extends('layouts.merchant')

@section('title', 'Create payment request')
@section('heading', 'Create payment request')

@section('content')
    <section class="panel-card max-w-2xl p-5 sm:p-7">
        <div class="mb-6">
            <h2 class="text-sm font-semibold text-primary">New request</h2>
            <p class="mt-1 text-[11px] leading-5 text-muted">Enter the exact amount and an expiry. Amounts are converted to atomic units without floating-point arithmetic.</p>
        </div>

        <form method="POST" action="{{ route('merchant.payment-requests.store') }}" class="space-y-5">
            @csrf

            <div>
                <label for="amount" class="mb-1.5 block text-[11px] font-medium text-secondary">Amount ({{ $asset['asset_symbol'] }})</label>
                <input id="amount" name="amount" type="text" inputmode="decimal" autocomplete="off" required maxlength="100"
                    value="{{ old('amount') }}" placeholder="10.00"
                    class="w-full rounded-lg border border-line bg-[#111820] px-3 py-2.5 font-mono text-sm text-primary focus:border-brand focus:outline-none" aria-describedby="amount-help">
                <p id="amount-help" class="mt-1.5 text-[10px] text-muted">BSC Testnet · Chain {{ $asset['chain_id'] }} · up to {{ $asset['token_decimals'] }} decimal places</p>
                @error('amount')<p class="mt-1 text-[10px] text-red-400">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="expires_at" class="mb-1.5 block text-[11px] font-medium text-secondary">Expires at</label>
                <input id="expires_at" name="expires_at" type="datetime-local" required
                    value="{{ old('expires_at', $defaultExpiresAt) }}"
                    class="w-full rounded-lg border border-line bg-[#111820] px-3 py-2.5 text-sm text-primary focus:border-brand focus:outline-none">
                <p class="mt-1.5 text-[10px] text-muted">The default expiry is 24 hours from creation.</p>
                @error('expires_at')<p class="mt-1 text-[10px] text-red-400">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="client_reference" class="mb-1.5 block text-[11px] font-medium text-secondary">Your idempotency reference <span class="text-muted">(optional)</span></label>
                <input id="client_reference" name="client_reference" type="text" maxlength="191"
                    value="{{ old('client_reference') }}" placeholder="order-12345"
                    class="w-full rounded-lg border border-line bg-[#111820] px-3 py-2.5 font-mono text-sm text-primary focus:border-brand focus:outline-none">
                <p class="mt-1.5 text-[10px] text-muted">Reusing this reference with the same details returns the existing request.</p>
                @error('client_reference')<p class="mt-1 text-[10px] text-red-400">{{ $message }}</p>@enderror
            </div>

            <div class="rounded-lg border border-[#665127]/60 bg-[#292316]/40 px-4 py-3 text-[10px] leading-5 text-[#dbc997]">
                A receiving address is not assigned in this phase. This request is for lifecycle and dashboard testing only; no wallet address will be generated.
            </div>

            <div class="flex flex-wrap gap-2 pt-1">
                <button type="submit" class="button-secondary border-brand/40 bg-brand text-[#07241a] hover:border-brand hover:bg-[#34d99d]">Create request</button>
                <a href="{{ route('merchant.payment-requests.index') }}" class="button-secondary">Cancel</a>
            </div>
        </form>
    </section>
@endsection
