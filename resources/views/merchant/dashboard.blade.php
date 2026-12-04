@extends('layouts.merchant')

@section('title', 'Merchant dashboard')
@section('heading', 'Merchant dashboard')

@section('content')
    <div class="mb-6">
        <p class="text-xs text-muted">Payment activity for <span class="font-medium text-primary">{{ $merchant->name }}</span>.</p>
        <p class="mt-1 max-w-3xl text-[10px] leading-4 text-muted">Balances come from confirmed, verified deposit journal entries. Pending deposits are not spendable; withdrawals and payout signing remain disabled.</p>
    </div>

    @if ($hasDemoData)
        <div class="mb-5 rounded-lg border border-[#665127]/70 bg-[#292316]/70 px-4 py-3 text-xs leading-5 text-[#dbc997]" role="status">
            <span class="font-semibold text-[#f0d992]">Demo records are present.</span> They are not blockchain activity and do not represent payable funds.
        </div>
    @endif

    <section class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3" aria-label="Merchant metrics">
        <x-metric-card label="Ledger assets" :value="number_format(count($balances))" caption="Balances are asset-specific" icon="wallet" :accent="true" />
        <x-metric-card label="Confirmed deposits" :value="number_format($confirmedDepositCount)" caption="On-chain confirmation threshold met" icon="arrow-down" />
        <x-metric-card label="Wallets" :value="number_format($walletCount)" caption="Registered for this merchant" icon="wallet" />
    </section>

    <section class="panel-card mt-5 overflow-hidden" aria-labelledby="merchant-balances-heading">
        <div class="px-5 py-4">
            <h2 id="merchant-balances-heading" class="text-sm font-semibold text-primary">Your balances by asset</h2>
            <p class="mt-1 text-[10px] text-muted">Pending deposits are not available to spend. Withdrawal and payout functions are disabled.</p>
        </div>
        <div class="overflow-x-auto border-t border-line">
            <table class="w-full min-w-[960px] text-left text-[11px]">
                <thead><tr class="border-b border-line text-[10px] uppercase tracking-[.08em] text-muted"><th class="px-5 py-3">Asset</th><th class="px-4 py-3 text-right">Available</th><th class="px-4 py-3 text-right">Pending</th><th class="px-4 py-3 text-right">Reserved</th><th class="px-4 py-3 text-right">Total deposits</th><th class="px-5 py-3 text-right">Total withdrawals</th></tr></thead>
                <tbody class="divide-y divide-line/70">
                    @forelse ($balances as $asset)
                        <tr>
                            <td class="px-5 py-3.5"><span class="block font-medium text-primary">BSC Testnet · chain {{ $asset['chain_id'] }}</span><span class="mt-1 block max-w-64 truncate font-mono text-[9px] text-muted" title="{{ $asset['token_contract'] }}">{{ $asset['token_contract'] }} · {{ $asset['token_decimals'] }} decimals</span></td>
                            <td class="px-4 py-3.5 text-right font-mono text-primary">{{ $asset['available'] }}</td>
                            <td class="px-4 py-3.5 text-right font-mono text-secondary">{{ $asset['pending'] }}</td>
                            <td class="px-4 py-3.5 text-right font-mono text-secondary">{{ $asset['reserved'] }}</td>
                            <td class="px-4 py-3.5 text-right font-mono text-primary">{{ $asset['total_deposits'] }}</td>
                            <td class="px-5 py-3.5 text-right font-mono text-secondary">{{ $asset['total_withdrawals'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-10 text-center text-xs text-muted">No ledger balance is posted yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <div class="mt-5 grid grid-cols-1 gap-4 xl:grid-cols-2">
        <section class="panel-card overflow-hidden" aria-labelledby="merchant-deposits-heading">
            <div class="flex items-center justify-between px-5 py-4">
                <div>
                    <h2 id="merchant-deposits-heading" class="text-sm font-semibold text-primary">Recent deposits</h2>
                    <p class="mt-1 text-[10px] text-muted">{{ number_format($depositCount) }} matched deposit records</p>
                </div>
                <a href="{{ route('merchant.deposits') }}" class="text-[11px] font-medium text-brand hover:text-[#80ebbd]">View all →</a>
            </div>
            <div class="overflow-x-auto border-t border-line">
                <table class="w-full min-w-[560px] text-left text-[11px]">
                    <thead><tr class="border-b border-line text-[10px] uppercase tracking-[.08em] text-muted"><th class="px-5 py-3">Transaction</th><th class="px-4 py-3">Amount</th><th class="px-5 py-3 text-right">Status</th></tr></thead>
                    <tbody class="divide-y divide-line/70">
                        @forelse ($deposits as $deposit)
                            <tr>
                                <td class="px-5 py-3.5 font-mono text-secondary">{{ \Illuminate\Support\Str::limit($deposit->transaction_hash, 18, '…') }}</td>
                                <td class="px-4 py-3.5 font-mono text-primary">{{ $formattedAmounts[$deposit->id] }} cUSDT</td>
                                <td class="px-5 py-3.5 text-right"><span class="status-pill {{ $deposit->status === 'confirmed' ? 'status-success' : ($deposit->status === 'failed' ? 'status-error' : 'status-pending') }}">{{ ucfirst($deposit->status) }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-5 py-10 text-center text-xs text-muted">No matched deposits yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel-card p-5 sm:p-6" aria-labelledby="merchant-safety-heading">
            <div class="flex items-center gap-3">
                <span class="grid h-9 w-9 place-items-center rounded-lg border border-line bg-[#131b22] text-brand"><x-icon name="shield" class="h-4 w-4" /></span>
                <div>
                    <h2 id="merchant-safety-heading" class="text-sm font-semibold text-primary">Account and funds</h2>
                    <p class="mt-1 text-[10px] text-muted">BSC Testnet · Chain ID 97</p>
                </div>
            </div>
            <div class="mt-4 rounded-lg border border-[#665127]/60 bg-[#292316]/50 p-3 text-[11px] leading-5 text-[#dbc997]">
                Confirmed deposits are credited through balanced journal entries after receipt and wallet verification. Payout signing is not available.
            </div>
            <div class="mt-4 flex flex-wrap gap-2">
                <a href="{{ route('merchant.wallets') }}" class="button-secondary">View wallets</a>
                <a href="{{ route('merchant.security') }}" class="button-secondary">Security settings</a>
            </div>
        </section>
    </div>

    <section class="panel-card mt-5 overflow-hidden" aria-labelledby="merchant-ledger-heading">
        <div class="flex items-center justify-between px-5 py-4">
            <div>
                <h2 id="merchant-ledger-heading" class="text-sm font-semibold text-primary">Recent ledger history</h2>
                <p class="mt-1 text-[10px] text-muted">Only this merchant’s immutable journal entries are shown.</p>
            </div>
            <a href="{{ route('merchant.transactions') }}" class="text-[11px] font-medium text-brand hover:text-[#80ebbd]">View all →</a>
        </div>
        <div class="border-t border-line"><x-ledger-entry-table :entries="$ledgerEntries" :amounts="$ledgerAmounts" /></div>
    </section>

    @if ($transactionCount > 0)
        <section class="panel-card mt-5 overflow-hidden" aria-labelledby="legacy-merchant-transactions-heading">
            <div class="px-5 py-4">
                <h2 id="legacy-merchant-transactions-heading" class="text-sm font-semibold text-primary">Legacy transaction records</h2>
                <p class="mt-1 text-[10px] text-muted">Retained historical rows; not included in balance calculations.</p>
            </div>
            <div class="border-t border-line"><x-transaction-table :transactions="$transactions" compact /></div>
        </section>
    @endif
@endsection
