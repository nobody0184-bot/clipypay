@extends('layouts.app')

@section('title', $section[0])
@section('heading', $section[0])

@section('content')
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="text-xl font-semibold tracking-[-.03em] text-primary">{{ $section[0] }}</h2>
            <p class="mt-1.5 max-w-2xl text-xs leading-5 text-muted">{{ $section[1] }}</p>
        </div>
        @if (in_array($sectionKey, ['payouts', 'merchants', 'api-keys'], true))
            <span class="inline-flex items-center gap-2 self-start rounded-md border border-[#665127]/60 bg-[#292316]/60 px-3 py-2 text-[10px] font-medium text-[#dbc997] sm:self-auto">
                <x-icon name="lock" class="h-3.5 w-3.5" />
                Configuration required · no live processing
            </span>
        @endif
    </div>

    @if ($hasDemoData)
        <div class="mb-5 flex items-start gap-2.5 rounded-lg border border-[#665127]/70 bg-[#292316]/70 px-4 py-3 text-xs leading-5 text-[#dbc997]" role="status">
            <x-icon name="alert" class="mt-0.5 h-4 w-4 shrink-0 text-[#d8b558]" />
            <p><span class="font-semibold text-[#f0d992]">Demo data.</span> Sample records are for interface preview only. No live blockchain activity, funds, or payment processing is connected.</p>
        </div>
    @endif

    @if ($sectionKey === 'transactions')
        <section class="panel-card overflow-hidden">
            <div class="flex items-center justify-between px-5 py-4 sm:px-6">
                <div>
                    <h3 class="text-sm font-semibold text-primary">All transactions</h3>
                    <p class="mt-1 text-[10px] text-muted">Database records · blockchain hashes link to BscScan only when valid</p>
                </div>
                <span class="rounded-md border border-line px-2.5 py-1.5 text-[10px] text-muted">{{ $transactions->total() }} total</span>
            </div>
            <div class="border-t border-line"><x-transaction-table :transactions="$transactions" /></div>
            <div class="px-5 py-3 sm:px-6">{{ $transactions->links() }}</div>
        </section>
    @elseif ($sectionKey === 'security')
        <div class="mb-4 rounded-lg border border-[#665127]/70 bg-[#292316]/70 p-4 text-xs leading-5 text-[#dbc997]">
            <span class="font-semibold text-[#f0d992]">Admin login is enabled for wallet and deposit tools.</span>
            Two-factor authentication, login history, API controls, and webhook signing are not configured. Do not use this test workspace for real funds.
        </div>
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
            @foreach ([
                ['Two-factor authentication', 'lock', 'Not configured', 'Require a second factor for workspace sign-in.'],
                ['API key management', 'key', 'No keys issued', 'Use scoped, revocable keys and store secrets outside source control.'],
                ['Withdrawal limits', 'wallet', 'Not configured', 'Set per-transaction and daily payout thresholds.'],
                ['Login history', 'login', 'No history available', 'Sign-in events will appear when authentication is connected.'],
                ['Active sessions', 'monitor', 'No sessions available', 'Revoke sessions from your identity provider.'],
                ['Webhook security', 'webhook', 'Signing not configured', 'Validate request signatures and reject stale deliveries.'],
            ] as [$title, $icon, $state, $description])
                <article class="panel-card p-5">
                    <div class="flex items-start justify-between gap-3">
                        <span class="grid h-9 w-9 place-items-center rounded-lg border border-line bg-[#131b22] text-secondary"><x-icon :name="$icon" class="h-[17px] w-[17px]" /></span>
                        <span class="rounded-md border border-[#665127]/60 bg-[#292316]/60 px-2 py-1 text-[9px] font-medium text-[#dbc997]">{{ $state }}</span>
                    </div>
                    <h3 class="mt-4 text-xs font-semibold text-primary">{{ $title }}</h3>
                    <p class="mt-1.5 min-h-8 text-[10px] leading-4 text-muted">{{ $description }}</p>
                </article>
            @endforeach
        </div>
    @else
        <section class="panel-card grid min-h-[330px] place-items-center px-6 py-12 text-center">
            <div class="max-w-sm">
                <span class="mx-auto grid h-12 w-12 place-items-center rounded-xl border border-line bg-[#131b22] text-secondary">
                    @php
                        $sectionIcon = [
                            'payouts' => 'arrow-up',
                            'merchants' => 'users',
                            'api-keys' => 'key',
                            'webhooks' => 'webhook',
                            'analytics' => 'chart',
                            'settings' => 'settings',
                            'support' => 'support',
                        ][$sectionKey] ?? 'grid';
                    @endphp
                    <x-icon :name="$sectionIcon" class="h-5 w-5" />
                </span>
                <h3 class="mt-4 text-sm font-semibold text-primary">{{ $sectionKey === 'analytics' ? 'Analytics will appear here' : 'Connect your workspace to continue' }}</h3>
                <p class="mt-2 text-xs leading-5 text-muted">
                    @if ($sectionKey === 'payouts')
                        Payout execution is not implemented. This dashboard does not sign or send transactions.
                    @elseif ($sectionKey === 'api-keys')
                        API key issuance is not enabled. Add an authenticated key-management service and secure secret storage before creating credentials.
                    @elseif ($sectionKey === 'webhooks')
                        Webhook delivery is not enabled. Configure an endpoint and signing secret before registering events.
                    @elseif ($sectionKey === 'merchants')
                        Merchant management will be available after workspace onboarding is configured.
                    @elseif ($sectionKey === 'support')
                        Contact your workspace administrator for assistance.
                    @else
                        Live analytics are unavailable until a data source is connected.
                    @endif
                </p>
                <a href="{{ route('admin.dashboard') }}" class="button-secondary mx-auto mt-5">Back to dashboard</a>
            </div>
        </section>
    @endif
@endsection
