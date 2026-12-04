@extends('layouts.app')

@section('title', 'Deposits')
@section('heading', 'Deposit monitoring')

@section('content')
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="text-xl font-semibold tracking-[-.03em] text-primary">Deposit monitoring</h2>
            <p class="mt-1.5 max-w-2xl text-xs leading-5 text-muted">Read-only ClipyPay Test USDT (cUSDT) Transfer events on BNB Smart Chain Testnet.</p>
        </div>
        <span class="inline-flex items-center gap-2 self-start rounded-md border border-line bg-panel px-3 py-2 text-[10px] font-medium text-secondary sm:self-auto">
            <span class="h-1.5 w-1.5 rounded-full bg-[#f0b90b]"></span>
            BSC Testnet · Chain ID 97
        </span>
    </div>

    @if (! $contractConfigured)
        <div class="mb-5 flex items-start gap-3 rounded-lg border border-[#665127]/70 bg-[#292316]/70 px-4 py-3.5 text-xs leading-5 text-[#dbc997]" role="alert">
            <x-icon name="alert" class="mt-0.5 h-4 w-4 shrink-0 text-[#d8b558]" />
            <p><span class="font-semibold text-[#f0d992]">Monitoring is disabled.</span> After deploying the unofficial ClipyPay Test USDT (cUSDT) contract on BSC Testnet, set its address in <code class="rounded bg-black/20 px-1.5 py-0.5 font-mono">BSC_USDT_CONTRACT_ADDRESS</code>. Set <code class="rounded bg-black/20 px-1.5 py-0.5 font-mono">BSC_USDT_DECIMALS</code> to the contract's decimals (18 for cUSDT). No address is assumed or fabricated.</p>
        </div>
    @else
        <div class="mb-5 flex flex-col gap-2 rounded-lg border border-line bg-panel px-4 py-3 text-[11px] text-secondary sm:flex-row sm:items-center sm:justify-between">
            <span>Unofficial cUSDT contract: <code class="font-mono text-primary">{{ $contractAddress }}</code> · {{ $tokenDecimals }} decimals</span>
            <span>
                @if ($lastScannedBlock !== null)
                    Last scanned through block {{ number_format($lastScannedBlock) }}
                    @if ($lastScannedAt) · {{ $lastScannedAt->format('M j, H:i:s T') }} @endif
                @else
                    Scanner has not run yet
                @endif
            </span>
        </div>
    @endif

    <div class="mb-5 flex items-start gap-2.5 rounded-lg border border-line bg-[#141c23] px-4 py-3 text-[11px] leading-5 text-muted" role="note">
        <x-icon name="lock" class="mt-0.5 h-4 w-4 shrink-0 text-secondary" />
        <p>Pending deposits are not spendable. Confirmed matched deposits are credited only after the ledger service re-verifies the receipt, canonical block, token decimals, and merchant wallet. cUSDT is an unofficial test token, not official USDT.</p>
    </div>

    <section class="mb-5 grid grid-cols-2 gap-3 xl:grid-cols-4" aria-label="Deposit status totals">
        <x-metric-card label="Pending" :value="number_format($counts['pending'])" caption="Awaiting confirmations" icon="clock" />
        <x-metric-card label="Confirmed" :value="number_format($counts['confirmed'])" caption="Confirmation threshold met" icon="check" :accent="true" />
        <x-metric-card label="Failed" :value="number_format($counts['failed'])" caption="Receipt reports failure" icon="alert" />
        <x-metric-card label="Unmatched" :value="number_format($counts['unmatched'])" caption="Recipient not registered" icon="search" />
    </section>

    <section class="panel-card overflow-hidden" aria-labelledby="deposit-list-heading">
        <div class="flex flex-col gap-4 px-5 py-4 sm:px-6 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h3 id="deposit-list-heading" class="text-sm font-semibold text-primary">Transfer events</h3>
                <p class="mt-1 text-[10px] text-muted">{{ number_format($counts['all']) }} recorded · confirmation target {{ number_format($confirmationsRequired) }}</p>
            </div>
            <nav class="flex w-fit flex-wrap gap-1 rounded-lg border border-line bg-[#121920] p-1" aria-label="Filter deposits">
                @foreach ([
                    'all' => 'All',
                    'pending' => 'Pending',
                    'confirmed' => 'Confirmed',
                    'failed' => 'Failed',
                    'unmatched' => 'Unmatched',
                ] as $filter => $label)
                    <a href="{{ $filter === 'all' ? route('deposits.index') : route('deposits.index', ['status' => $filter]) }}"
                       @class([
                           'rounded-md px-2.5 py-1.5 text-[10px] font-medium transition-colors',
                           'bg-[#26332f] text-brand' => ($selectedStatus ?? 'all') === $filter,
                           'text-muted hover:text-primary' => ($selectedStatus ?? 'all') !== $filter,
                       ])
                       @if (($selectedStatus ?? 'all') === $filter) aria-current="page" @endif>
                        {{ $label }} <span class="ml-0.5 text-[9px] opacity-70">{{ $counts[$filter] }}</span>
                    </a>
                @endforeach
            </nav>
        </div>

        <div class="overflow-x-auto border-t border-line">
            <table class="w-full min-w-[1000px] text-left">
                <thead>
                    <tr class="border-b border-line text-[10px] font-medium uppercase tracking-[.09em] text-muted">
                        <th scope="col" class="px-5 py-3.5">Transaction hash</th>
                        <th scope="col" class="px-4 py-3.5">Recipient</th>
                        <th scope="col" class="px-4 py-3.5">Token amount</th>
                        <th scope="col" class="px-4 py-3.5">Block / confirmations</th>
                        <th scope="col" class="px-4 py-3.5">Status</th>
                        <th scope="col" class="px-5 py-3.5 text-right">Observed</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line/70">
                    @forelse ($deposits as $deposit)
                        <tr class="hover:bg-white/[.018]">
                            <td class="px-5 py-4">
                                @if ($explorerUrl && preg_match('/^0x[a-fA-F0-9]{64}$/', $deposit->transaction_hash))
                                    <a href="{{ $explorerUrl }}/tx/{{ $deposit->transaction_hash }}" target="_blank" rel="noopener noreferrer" class="block max-w-64 break-all font-mono text-[10px] leading-4 text-primary hover:text-brand" title="{{ $deposit->transaction_hash }}">
                                        {{ $deposit->transaction_hash }}
                                        <x-icon name="external" class="h-3 w-3" />
                                    </a>
                                @else
                                    <span class="block max-w-64 break-all font-mono text-[10px] leading-4 text-primary" title="{{ $deposit->transaction_hash }}">{{ $deposit->transaction_hash }}</span>
                                @endif
                                <span class="mt-1 block text-[9px] text-muted">Log #{{ $deposit->log_index }}</span>
                            </td>
                            <td class="px-4 py-4">
                                <span class="block max-w-44 truncate font-mono text-[10px] text-secondary" title="{{ $deposit->recipient_address }}">{{ $deposit->recipient_address }}</span>
                                <span class="mt-1 block max-w-44 truncate text-[10px] {{ $deposit->wallet ? 'text-muted' : 'text-[#dfc174]' }}">
                                    {{ $deposit->merchant?->name ?? 'Unmatched address' }}
                                </span>
                            </td>
                            <td class="px-4 py-4">
                                <span class="block font-mono text-[11px] tabular-nums text-primary">{{ $formattedAmounts[$deposit->id] }} cUSDT</span>
                                <span class="mt-1 block max-w-40 truncate font-mono text-[9px] text-muted" title="{{ $deposit->amount_raw }}">Raw: {{ $deposit->amount_raw }}</span>
                            </td>
                            <td class="px-4 py-4">
                                <span class="block text-[11px] tabular-nums text-secondary">{{ number_format($deposit->block_number) }}</span>
                                <span class="mt-1 block text-[9px] text-muted">{{ number_format($deposit->confirmations) }} / {{ number_format($confirmationsRequired) }}</span>
                            </td>
                            <td class="px-4 py-4">
                                <span @class([
                                    'status-pill',
                                    'status-success' => $deposit->status === 'confirmed',
                                    'status-error' => $deposit->status === 'failed',
                                    'status-pending' => in_array($deposit->status, ['pending', 'unmatched'], true),
                                ])>{{ ucfirst($deposit->status) }}</span>
                                @if ($deposit->failure_reason)
                                    <span class="mt-1 block max-w-32 text-[9px] text-[#ff8585]" title="{{ $deposit->failure_reason }}">Receipt failed</span>
                                @endif
                            </td>
                            <td class="px-5 py-4 text-right text-[10px] text-muted">{{ $deposit->created_at?->format('M j, H:i:s') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-16 text-center">
                                <span class="mx-auto grid h-10 w-10 place-items-center rounded-xl border border-line bg-[#131b22] text-muted">
                                    <x-icon name="arrow-down" class="h-5 w-5" />
                                </span>
                                <p class="mt-3 text-sm font-medium text-primary">No deposit events found</p>
                                <p class="mx-auto mt-1 max-w-md text-xs leading-5 text-muted">
                                    @if ($contractConfigured)
                                        The scanner has not recorded matching Transfer events yet. It advances in configured block batches.
                                    @else
                                        Configure a verified testnet contract and run <code class="font-mono text-secondary">php artisan blockchain:scan-deposits</code> to begin monitoring.
                                    @endif
                                </p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3 sm:px-6">{{ $deposits->links() }}</div>
    </section>
@endsection
