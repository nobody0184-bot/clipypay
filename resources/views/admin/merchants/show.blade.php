@extends('layouts.app')

@section('title', $merchant->name)
@section('heading', 'Merchant details')

@section('content')
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <a href="{{ route('admin.merchants.index') }}" class="text-xs text-brand hover:text-[#80ebbd]">← Merchants</a>
            <h2 class="mt-3 text-xl font-semibold tracking-[-.03em] text-primary">{{ $merchant->name }}</h2>
            <p class="mt-1 text-xs text-muted">Merchant ID {{ $merchant->id }} · {{ $merchant->website ?: 'No website' }}</p>
        </div>
        @unless ($merchant->trashed())
            <a href="{{ route('admin.merchants.edit', $merchant) }}" class="button-secondary">Edit merchant</a>
        @endunless
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-lg border border-brand/30 bg-[#12342b] px-4 py-3 text-xs text-[#9ce7c7]" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="mb-4 rounded-lg border border-[#713535]/60 bg-[#301c20] px-4 py-3 text-xs text-[#ffabab]" role="alert">{{ $errors->first() }}</div>
    @endif

    <section class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Merchant data totals">
        <x-metric-card label="Status" :value="$merchant->trashed() ? 'Deleted' : ucfirst($merchant->status)" caption="Sign-in is blocked while inactive" icon="shield" />
        <x-metric-card label="Wallets" :value="number_format($merchant->wallets_count)" caption="Retained public addresses" icon="wallet" />
        <x-metric-card label="Deposits" :value="number_format($merchant->deposits_count)" caption="On-chain monitoring records" icon="arrow-down" />
        <x-metric-card label="Transactions" :value="number_format($merchant->transactions_count)" caption="Ledger history retained" icon="arrows" />
    </section>

    <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
        <section class="panel-card p-5 sm:p-6" aria-labelledby="merchant-login-details">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h3 id="merchant-login-details" class="text-sm font-semibold text-primary">Merchant login</h3>
                    <p class="mt-1 text-xs text-secondary">{{ $merchant->merchantUsers->first()?->email ?? 'No login assigned' }}</p>
                </div>
                @if ($merchant->merchantUsers->isNotEmpty() && ! $merchant->trashed() && $resetDeliveryConfigured)
                    <form method="POST" action="{{ route('admin.merchants.password-reset', $merchant) }}">
                        @csrf
                        <button class="button-secondary min-h-0 px-2.5 py-1.5 text-[10px]">Send reset link</button>
                    </form>
                @endif
            </div>
            <p class="mt-4 text-[11px] leading-5 text-muted">Passwords are stored as hashes. Reset links are sent to the merchant login email and are not displayed to admins.</p>
            @unless ($resetDeliveryConfigured)
                <p class="mt-2 text-[10px] leading-4 text-[#dbc997]">Reset links are disabled because the current mailer writes messages to logs. Configure a private email transport, or set a new password from Edit.</p>
            @endif
        </section>

        <section class="panel-card p-5 sm:p-6" aria-labelledby="merchant-access-controls">
            <h3 id="merchant-access-controls" class="text-sm font-semibold text-primary">Access controls</h3>
            @if ($merchant->trashed())
                <p class="mt-2 text-xs leading-5 text-muted">This merchant is soft-deleted. All associated financial records remain stored.</p>
                <form method="POST" action="{{ route('admin.merchants.restore', $merchant->id) }}" class="mt-4">
                    @csrf
                    <button class="button-secondary">Restore as suspended</button>
                </form>
            @else
                <div class="mt-3 flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('admin.merchants.status', $merchant) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="status" value="{{ $merchant->status === 'active' ? 'suspended' : 'active' }}">
                        <button class="button-secondary">{{ $merchant->status === 'active' ? 'Suspend access' : 'Activate access' }}</button>
                    </form>
                    <form method="POST" action="{{ route('admin.merchants.destroy', $merchant) }}" onsubmit="return confirm('Soft-delete this merchant? Financial records and wallets will be retained.');">
                        @csrf
                        @method('DELETE')
                        <button class="button-secondary border-[#713535]/70 text-[#ff9d9d] hover:border-[#ff5c5c]">Delete safely</button>
                    </form>
                </div>
            @endif
        </section>
    </div>
@endsection
