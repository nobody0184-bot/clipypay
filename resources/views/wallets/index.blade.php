@extends('layouts.app')

@section('title', 'Wallets')
@section('heading', 'Wallets')

@section('content')
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="text-xl font-semibold tracking-[-.03em] text-primary">Wallet management</h2>
            <p class="mt-1.5 max-w-2xl text-xs leading-5 text-muted">Register and manage public, watch-only addresses for BSC Testnet deposit monitoring.</p>
        </div>
        <a href="#register-watch-address" class="button-secondary">
            <x-icon name="plus" class="h-4 w-4" />
            Register public address
        </a>
    </div>

    <section class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2" aria-label="Wallet metrics">
        <x-metric-card label="Registered addresses" :value="number_format($totalWallets)" caption="Manual watch-only and external addresses" icon="wallet" />
        <x-metric-card label="Active addresses" :value="number_format($activeWallets)" caption="Included in deposit matching" icon="shield" :accent="true" />
    </section>

    @if (session('status'))
        <div class="mb-4 rounded-lg border border-brand/30 bg-[#12342b] px-4 py-3 text-xs text-[#9ce7c7]" role="status">{{ session('status') }}</div>
    @endif

    <section class="mb-5 rounded-xl border border-[#665127]/70 bg-[#292316]/70 p-4 sm:p-5" aria-labelledby="wallet-generation-heading">
        <div class="flex items-start gap-3">
            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg border border-[#665127]/60 bg-[#3a301d] text-[#e2c36e]">
                <x-icon name="lock" class="h-[17px] w-[17px]" />
            </span>
            <div class="min-w-0">
                <h3 id="wallet-generation-heading" class="text-sm font-semibold text-[#f0dfb5]">Key generation disabled · watch-only registration enabled</h3>
                <p id="wallet-generation-help" class="mt-1.5 max-w-3xl text-xs leading-5 text-[#c5b78f]">
                    @if ($provisionerConfigured)
                        Addresses are entered manually and monitored read-only. The configured signing service is not called by this page.
                    @else
                        No secure signing or key-management service is configured. Register an address you control for testnet monitoring. This page never generates wallets or accepts private keys or seed phrases.
                    @endif
                </p>
            </div>
            <span class="ml-auto hidden shrink-0 rounded-md border border-[#665127]/60 px-2 py-1 text-[9px] font-medium text-[#dbc997] sm:inline-flex">
                BSC Testnet · Chain ID 97
            </span>
        </div>
    </section>

    <section id="register-watch-address" class="panel-card mb-5 p-5 sm:p-6" aria-labelledby="register-watch-address-heading">
        <div class="mb-4">
            <h3 id="register-watch-address-heading" class="text-sm font-semibold text-primary">Register a public test address</h3>
            <p class="mt-1 text-[11px] leading-5 text-muted">Only the public address is stored. Choose a merchant name and owner reference to match incoming transfers to this address.</p>
        </div>
        <form method="POST" action="{{ route('wallets.store') }}" class="grid grid-cols-1 gap-4 md:grid-cols-2">
            @csrf
            <div>
                <label for="merchant_name" class="mb-1.5 block text-xs font-medium text-secondary">Merchant / test workspace name</label>
                <input id="merchant_name" name="merchant_name" value="{{ old('merchant_name') }}" required maxlength="255" autocomplete="organization"
                    class="w-full rounded-lg border border-line bg-[#111820] px-3 py-2.5 text-sm text-primary placeholder:text-muted focus:border-brand focus:outline-none"
                    placeholder="My local test merchant" @error('merchant_name') aria-invalid="true" aria-describedby="merchant-name-error" @enderror>
                @error('merchant_name')<p id="merchant-name-error" class="mt-1 text-xs text-[#ff8585]">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="address" class="mb-1.5 block text-xs font-medium text-secondary">Public BSC Testnet address</label>
                <input id="address" name="address" value="{{ old('address') }}" required maxlength="42" autocomplete="off" spellcheck="false"
                    class="w-full rounded-lg border border-line bg-[#111820] px-3 py-2.5 font-mono text-sm text-primary placeholder:text-muted focus:border-brand focus:outline-none"
                    placeholder="0x…" @error('address') aria-invalid="true" aria-describedby="address-error" @enderror>
                @error('address')<p id="address-error" class="mt-1 text-xs text-[#ff8585]">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="owner_type" class="mb-1.5 block text-xs font-medium text-secondary">Address belongs to</label>
                <select id="owner_type" name="owner_type" required class="w-full rounded-lg border border-line bg-[#111820] px-3 py-2.5 text-sm text-primary focus:border-brand focus:outline-none">
                    <option value="customer" @selected(old('owner_type', 'customer') === 'customer')>Customer</option>
                    <option value="merchant" @selected(old('owner_type') === 'merchant')>Merchant</option>
                </select>
                @error('owner_type')<p class="mt-1 text-xs text-[#ff8585]">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="owner_reference" class="mb-1.5 block text-xs font-medium text-secondary">Owner reference</label>
                <input id="owner_reference" name="owner_reference" value="{{ old('owner_reference') }}" required maxlength="191" autocomplete="off"
                    class="w-full rounded-lg border border-line bg-[#111820] px-3 py-2.5 text-sm text-primary placeholder:text-muted focus:border-brand focus:outline-none"
                    placeholder="customer-test-001" @error('owner_reference') aria-invalid="true" aria-describedby="owner-reference-error" @enderror>
                @error('owner_reference')<p id="owner-reference-error" class="mt-1 text-xs text-[#ff8585]">{{ $message }}</p>@enderror
            </div>
            <div class="md:col-span-2">
                <button type="submit" class="button-secondary border-brand/40 text-brand hover:border-brand">Register watch-only address</button>
                <p class="mt-2 text-[10px] leading-4 text-muted">BSC Testnet · Chain ID 97 only. This does not create, import, or sign with a wallet.</p>
            </div>
        </form>
    </section>

    <section class="mb-5 rounded-lg border border-line bg-[#141c23] px-4 py-3 text-[11px] leading-5 text-secondary" role="note">
        <p><span class="font-semibold text-primary">Test token configuration:</span>
            {{ $tokenContractConfigured ? 'A token contract address is configured.' : 'No token contract address is configured yet.' }}
            Scanner expects {{ $tokenDecimals }} decimals from <code class="font-mono text-primary">BSC_USDT_DECIMALS</code>; for ClipyPay Test USDT (cUSDT), set it to <code class="font-mono text-primary">18</code>.
        </p>
    </section>

    <section class="panel-card overflow-hidden" aria-labelledby="wallet-list-heading">
        <div class="flex items-center justify-between gap-3 px-5 py-4 sm:px-6">
            <div>
                <h3 id="wallet-list-heading" class="text-sm font-semibold text-primary">Deposit addresses</h3>
                <p class="mt-1 text-[10px] text-muted">Unique per merchant and owner reference · public addresses only</p>
            </div>
            <span class="rounded-md border border-line px-2.5 py-1.5 text-[10px] text-muted">{{ $wallets->total() }} total</span>
        </div>
        <div class="overflow-x-auto border-t border-line">
            <table class="w-full min-w-[860px] text-left">
                <thead>
                    <tr class="border-b border-line text-[10px] font-medium uppercase tracking-[.09em] text-muted">
                        <th scope="col" class="px-5 py-3.5">Wallet address</th>
                        <th scope="col" class="px-4 py-3.5">Owner</th>
                        <th scope="col" class="px-4 py-3.5">Merchant</th>
                        <th scope="col" class="px-4 py-3.5">Network</th>
                        <th scope="col" class="px-4 py-3.5">Status</th>
                        <th scope="col" class="px-5 py-3.5 text-right">Manage</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line/70">
                    @forelse ($wallets as $wallet)
                        <tr class="hover:bg-white/[.018]">
                            <td class="px-5 py-4 font-mono text-[11px] text-primary" title="{{ $wallet->address }}">
                                {{ substr($wallet->address, 0, 8) }}…{{ substr($wallet->address, -6) }}
                            </td>
                            <td class="px-4 py-4">
                                <span class="block text-xs capitalize text-secondary">{{ $wallet->owner_type }}</span>
                                <span class="mt-1 block max-w-40 truncate font-mono text-[10px] text-muted" title="{{ $wallet->owner_reference }}">{{ $wallet->owner_reference }}</span>
                            </td>
                            <td class="px-4 py-4 text-xs text-secondary">{{ $wallet->merchant->name }}</td>
                            <td class="px-4 py-4 text-[11px] text-secondary">{{ $wallet->network }} · {{ $wallet->chain_id }}<span class="mt-1 block text-[9px] text-muted">{{ $wallet->source === 'manual' ? 'Watch-only' : 'External signer' }}</span></td>
                            <td class="px-4 py-4">
                                <span @class([
                                    'status-pill',
                                    'status-success' => $wallet->status === 'active',
                                    'status-pending' => $wallet->status === 'pending',
                                    'status-error' => $wallet->status === 'revoked',
                                ])>{{ ucfirst($wallet->status) }}</span>
                            </td>
                            <td class="px-5 py-4 text-right">
                                @if ($wallet->source === 'manual')
                                    <form method="POST" action="{{ route('wallets.status', $wallet) }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="status" value="{{ $wallet->status === 'active' ? 'revoked' : 'active' }}">
                                        <button type="submit" class="text-[10px] font-medium {{ $wallet->status === 'active' ? 'text-[#ff8585] hover:text-[#ffaaaa]' : 'text-brand hover:text-[#9ce7c7]' }}">
                                            {{ $wallet->status === 'active' ? 'Revoke' : 'Reactivate' }}
                                        </button>
                                    </form>
                                @else
                                    <span class="text-[10px] text-muted">Managed externally</span>
                                @endif
                                <span class="mt-1 block text-[9px] text-muted">{{ $wallet->created_at?->format('M j, Y') }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-16 text-center">
                                <span class="mx-auto grid h-10 w-10 place-items-center rounded-xl border border-line bg-[#131b22] text-muted">
                                    <x-icon name="wallet" class="h-5 w-5" />
                                </span>
                                <p class="mt-3 text-sm font-medium text-primary">No deposit wallets yet</p>
                                <p class="mx-auto mt-1 max-w-md text-xs leading-5 text-muted">No addresses are fabricated or generated. Register a public test address above to monitor it read-only.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3 sm:px-6">{{ $wallets->links() }}</div>
    </section>
@endsection
