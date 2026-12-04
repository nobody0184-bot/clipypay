@extends('layouts.app')

@section('title', 'Dashboard')
@section('heading', 'Dashboard')

@section('content')
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs text-muted">A clear view of your payment operations.</p>
            <p class="mt-1 max-w-3xl text-[10px] leading-4 text-muted">Asset-specific balances and deposit totals are calculated from immutable, balanced journal entries. Legacy transaction rows are shown separately and never affect balances.</p>
        </div>
        <a href="{{ route('sections.show', 'transactions') }}" class="button-secondary self-start sm:self-auto">
            <x-icon name="arrows" class="h-4 w-4" />
            View transactions
        </a>
    </div>

    @if ($hasDemoData)
        <div class="mb-5 flex items-start gap-2.5 rounded-lg border border-[#665127]/70 bg-[#292316]/70 px-4 py-3 text-xs leading-5 text-[#dbc997]" role="status">
            <x-icon name="alert" class="mt-0.5 h-4 w-4 shrink-0 text-[#d8b558]" />
            <p><span class="font-semibold text-[#f0d992]">Demo data.</span> Sample workspace records are shown for preview. They are not live blockchain activity; no funds have moved and no transaction hashes have been broadcast.</p>
        </div>
    @endif

    <section aria-label="Workspace metrics" class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
        <x-metric-card label="Ledger assets" :value="number_format(count($ledgerSummary['assets']))" caption="Balances are asset-specific" icon="wallet" :accent="true" />
        <x-metric-card label="Journal entries" :value="number_format($ledgerEntryCount)" caption="Balanced and immutable postings" icon="arrows" />
        <x-metric-card label="Active merchants" :value="number_format($metrics['merchants'])" caption="Connected workspaces" icon="users" />
    </section>

    <section class="panel-card mt-5 overflow-hidden" aria-labelledby="asset-balances-heading">
        <div class="px-5 py-4">
            <h2 id="asset-balances-heading" class="text-sm font-semibold text-primary">Merchant balances by asset</h2>
            <p class="mt-1 text-[10px] text-muted">Available, pending, reserved, and net deposit totals use exact atomic-unit arithmetic.</p>
        </div>
        <div class="overflow-x-auto border-t border-line">
            <table class="w-full min-w-[900px] text-left text-[11px]">
                <thead><tr class="border-b border-line text-[10px] uppercase tracking-[.08em] text-muted"><th class="px-5 py-3">Asset</th><th class="px-4 py-3 text-right">Available</th><th class="px-4 py-3 text-right">Pending</th><th class="px-4 py-3 text-right">Reserved</th><th class="px-4 py-3 text-right">Total deposits</th><th class="px-5 py-3 text-right">Total withdrawals</th></tr></thead>
                <tbody class="divide-y divide-line/70">
                    @forelse ($ledgerSummary['assets'] as $asset)
                        <tr>
                            <td class="px-5 py-3.5"><span class="block font-medium text-primary">BSC Testnet · chain {{ $asset['chain_id'] }}</span><span class="mt-1 block max-w-64 truncate font-mono text-[9px] text-muted" title="{{ $asset['token_contract'] }}">{{ $asset['token_contract'] }} · {{ $asset['token_decimals'] }} decimals</span></td>
                            <td class="px-4 py-3.5 text-right font-mono text-primary">{{ $asset['available'] }}</td>
                            <td class="px-4 py-3.5 text-right font-mono text-secondary">{{ $asset['pending'] }}</td>
                            <td class="px-4 py-3.5 text-right font-mono text-secondary">{{ $asset['reserved'] }}</td>
                            <td class="px-4 py-3.5 text-right font-mono text-primary">{{ $asset['total_deposits'] }}</td>
                            <td class="px-5 py-3.5 text-right font-mono text-secondary">{{ $asset['total_withdrawals'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-10 text-center text-xs text-muted">No ledger balances have been posted.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel-card mt-5 overflow-hidden" aria-labelledby="merchant-balances-heading">
        <div class="px-5 py-4">
            <h2 id="merchant-balances-heading" class="text-sm font-semibold text-primary">Individual merchant balances</h2>
            <p class="mt-1 text-[10px] text-muted">Soft-deleted merchant records remain visible for financial attribution.</p>
        </div>
        <div class="overflow-x-auto border-t border-line">
            <table class="w-full min-w-[760px] text-left text-[11px]">
                <thead><tr class="border-b border-line text-[10px] uppercase tracking-[.08em] text-muted"><th class="px-5 py-3">Merchant</th><th class="px-4 py-3">Asset</th><th class="px-4 py-3 text-right">Available</th><th class="px-4 py-3 text-right">Pending</th><th class="px-5 py-3 text-right">Reserved</th></tr></thead>
                <tbody class="divide-y divide-line/70">
                    @forelse ($ledgerSummary['merchants'] as $merchantBalances)
                        @foreach ($merchantBalances['balances'] as $asset)
                            <tr>
                                <td class="px-5 py-3.5 text-primary">{{ $merchantBalances['merchant']->name }} <span class="text-[9px] text-muted">#{{ $merchantBalances['merchant']->id }}</span></td>
                                <td class="px-4 py-3.5 font-mono text-[9px] text-muted">97 · {{ $asset['token_contract'] }}</td>
                                <td class="px-4 py-3.5 text-right font-mono text-primary">{{ $asset['available'] }}</td>
                                <td class="px-4 py-3.5 text-right font-mono text-secondary">{{ $asset['pending'] }}</td>
                                <td class="px-5 py-3.5 text-right font-mono text-secondary">{{ $asset['reserved'] }}</td>
                            </tr>
                        @endforeach
                    @empty
                        <tr><td colspan="5" class="px-5 py-10 text-center text-xs text-muted">No merchant ledger accounts yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel-card mt-5 overflow-hidden" aria-labelledby="ledger-history-heading">
        <div class="px-5 py-4">
            <h2 id="ledger-history-heading" class="text-sm font-semibold text-primary">Recent ledger history</h2>
            <p class="mt-1 text-[10px] text-muted">Each entry has equal debit and credit totals. Corrections are compensating entries.</p>
        </div>
        <div class="border-t border-line"><x-ledger-entry-table :entries="$ledgerEntries" :amounts="$ledgerAmounts" /></div>
    </section>

    <section class="panel-card mt-5 overflow-hidden" aria-labelledby="financial-audit-heading">
        <div class="px-5 py-4">
            <h2 id="financial-audit-heading" class="text-sm font-semibold text-primary">Financial audit log</h2>
            <p class="mt-1 text-[10px] text-muted">Immutable system records for credits and reconciliation actions.</p>
        </div>
        <div class="overflow-x-auto border-t border-line">
            <table class="w-full min-w-[700px] text-left text-[11px]">
                <thead><tr class="border-b border-line text-[10px] uppercase tracking-[.08em] text-muted"><th class="px-5 py-3">Action</th><th class="px-4 py-3">Merchant</th><th class="px-4 py-3">Details</th><th class="px-5 py-3 text-right">Recorded</th></tr></thead>
                <tbody class="divide-y divide-line/70">
                    @forelse ($financialAuditLogs as $auditLog)
                        <tr><td class="px-5 py-3.5 font-medium text-primary">{{ str($auditLog->action)->replace('_', ' ')->title() }}</td><td class="px-4 py-3.5 text-secondary">{{ $auditLog->merchant?->name ?? 'System' }}</td><td class="px-4 py-3.5 text-secondary">{{ $auditLog->summary }}</td><td class="px-5 py-3.5 text-right text-muted">{{ $auditLog->created_at?->format('M j, H:i:s') }}</td></tr>
                    @empty
                        <tr><td colspan="4" class="px-5 py-10 text-center text-xs text-muted">No financial audit events.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="mt-5 grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1.8fr)_minmax(280px,1fr)]" aria-label="Analytics and workspace status">
        <article class="panel-card min-w-0 p-5 sm:p-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h2 class="text-sm font-semibold text-primary">Legacy transaction activity</h2>
                    <p class="mt-1 text-[11px] text-muted">Display-only records; excluded from all ledger balances</p>
                </div>
                <div class="flex w-fit items-center gap-0.5 rounded-lg border border-line bg-[#121920] p-1" role="group" aria-label="Chart date range">
                    @foreach ([7 => '7 days', 30 => '30 days', 90 => '90 days'] as $days => $label)
                        <a href="{{ route('admin.dashboard', ['range' => $days]) }}"
                           @class([
                               'rounded-md px-2.5 py-1.5 text-[10px] font-medium transition-colors',
                               'bg-[#26332f] text-brand' => $range === $days,
                               'text-muted hover:text-primary' => $range !== $days,
                           ])
                           @if ($range === $days) aria-current="true" @endif>{{ $label }}</a>
                    @endforeach
                </div>
            </div>
            <div class="mt-6 flex items-center gap-4">
                <span class="inline-flex items-center gap-1.5 text-[10px] text-secondary"><i class="h-2 w-2 rounded-full bg-brand"></i>Deposits</span>
                <span class="inline-flex items-center gap-1.5 text-[10px] text-secondary"><i class="h-2 w-2 rounded-full bg-[#6684e8]"></i>Payouts</span>
            </div>
            <div class="relative mt-3 h-[205px] w-full sm:h-[230px]" x-data>
                @if ($chartHasVolume)
                    <canvas id="volume-chart" role="img" aria-label="Chart of confirmed deposit and payout volume for the selected date range"></canvas>
                @else
                    <div class="grid h-full place-items-center rounded-lg border border-dashed border-line bg-[#131b22]/50">
                        <div class="px-5 text-center">
                            <span class="mx-auto grid h-9 w-9 place-items-center rounded-lg bg-[#1a252c] text-muted"><x-icon name="chart" class="h-4 w-4" /></span>
                            <p class="mt-2 text-xs font-medium text-secondary">No settled volume in this period</p>
                            <p class="mt-1 text-[10px] text-muted">Chart data appears after transactions are recorded.</p>
                        </div>
                    </div>
                @endif
            </div>
            <script>window.clipypayChartData = @js($chart);</script>
        </article>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-1">
            <article class="panel-card p-5">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-primary">Security overview</h2>
                    <a href="{{ route('sections.show', 'security') }}" class="text-[10px] font-medium text-brand hover:text-[#80ebbd]">Review <span aria-hidden="true">→</span></a>
                </div>
                <div class="mt-4 flex items-center gap-3 rounded-lg border border-[#5b4b28]/50 bg-[#241f15]/60 p-3">
                    <span class="grid h-8 w-8 place-items-center rounded-lg bg-[#4a3c20]/50 text-[#ddbd6b]"><x-icon name="shield-alert" class="h-4 w-4" /></span>
                    <div>
                        <p class="text-xs font-medium text-primary">Setup required</p>
                        <p class="mt-0.5 text-[10px] text-muted">Configure access controls before launch.</p>
                    </div>
                </div>
                <div class="mt-3 space-y-3">
                    <div class="flex items-center justify-between text-[11px]">
                        <span class="text-secondary">Two-factor authentication</span><span class="text-muted">Not configured</span>
                    </div>
                    <div class="flex items-center justify-between text-[11px]">
                        <span class="text-secondary">Webhook signing</span><span class="text-muted">Not configured</span>
                    </div>
                </div>
            </article>

            <x-bsc-status :status="$blockchainStatus" />
        </div>
    </section>

    <section class="mt-5" aria-labelledby="quick-actions-heading">
        <div class="mb-3 flex items-center justify-between">
            <div>
                <h2 id="quick-actions-heading" class="text-sm font-semibold text-primary">Quick actions</h2>
                <p class="mt-1 text-[10px] text-muted">Setup shortcuts · payment processing is not enabled</p>
            </div>
        </div>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-5">
            @foreach ([
                ['Create deposit', 'Generate a payment request', 'arrow-down', 'deposits'],
                ['Request payout', 'Review payout workflow', 'arrow-up', 'payouts'],
                ['Manage wallets', 'Configure receiving wallets', 'wallet', 'wallets'],
                ['Create API key', 'Open developer credentials', 'key', 'api-keys'],
                ['Add merchant', 'Connect a business account', 'users', 'merchants'],
            ] as [$title, $description, $icon, $section])
                @php($actionUrl = match ($section) {
                    'wallets' => route('wallets.index'),
                    'deposits' => route('deposits.index'),
                    default => route('sections.show', $section),
                })
                <a href="{{ $actionUrl }}" class="action-card group">
                    <span class="grid h-8 w-8 place-items-center rounded-lg border border-line bg-[#131b22] text-secondary transition-colors group-hover:border-brand/40 group-hover:bg-[#193027] group-hover:text-brand"><x-icon :name="$icon" class="h-4 w-4" /></span>
                    <span class="mt-3 block text-xs font-medium text-primary">{{ $title }}</span>
                    <span class="mt-1 block text-[10px] leading-4 text-muted">{{ $description }}</span>
                    <x-icon name="arrow-right" class="absolute right-4 top-4 h-3.5 w-3.5 text-[#596760] transition-colors group-hover:text-brand" />
                </a>
            @endforeach
        </div>
    </section>

    <section class="panel-card mt-5 overflow-hidden" aria-labelledby="recent-transactions-heading">
        <div class="flex items-center justify-between px-5 py-4 sm:px-6">
            <div>
                <h2 id="recent-transactions-heading" class="text-sm font-semibold text-primary">Legacy transaction records</h2>
                <p class="mt-1 text-[10px] text-muted">Historical rows are retained but are not balance-authoritative.</p>
            </div>
            <a href="{{ route('sections.show', 'transactions') }}" class="inline-flex items-center gap-1 text-[11px] font-medium text-brand hover:text-[#80ebbd]">
                View all <x-icon name="arrow-right" class="h-3.5 w-3.5" />
            </a>
        </div>
        <div class="border-t border-line"><x-transaction-table :transactions="$transactions" compact /></div>
    </section>

    @if ($hasDemoData)
        <p class="mt-3 text-right text-[10px] text-muted">Figures are calculated from the seeded demo records in this database.</p>
    @endif
@endsection
