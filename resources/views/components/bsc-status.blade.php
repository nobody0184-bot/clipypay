@props(['status'])

<article class="panel-card p-5" aria-labelledby="blockchain-status-heading" aria-live="polite">
    <div class="flex items-center justify-between gap-3">
        <h2 id="blockchain-status-heading" class="text-sm font-semibold text-primary">Blockchain status</h2>
        <span @class([
            'status-pill',
            'status-success' => $status['connected'],
            'status-error' => ! $status['connected'],
        ])>
            <span class="h-1.5 w-1.5 rounded-full bg-current"></span>
            {{ $status['connected'] ? 'Connected' : 'Unavailable' }}
        </span>
    </div>

    @if (! $status['connected'])
        <div class="mt-3 rounded-lg border border-[#653536]/70 bg-[#2b191b]/70 px-3 py-2.5 text-[10px] leading-4 text-[#ffaaaa]" role="alert">
            {{ $status['error'] ?? 'The BSC Testnet RPC did not return a successful status.' }}
        </div>
    @endif

    <dl class="mt-4 grid grid-cols-2 gap-x-4 gap-y-3">
        <div>
            <dt class="text-[10px] text-muted">Network</dt>
            <dd class="mt-1 text-[11px] font-medium text-primary">{{ $status['network_name'] }}</dd>
        </div>
        <div>
            <dt class="text-[10px] text-muted">Chain ID</dt>
            <dd class="mt-1 text-[11px] font-medium tabular-nums text-primary">{{ $status['chain_id'] }}</dd>
        </div>
        <div>
            <dt class="text-[10px] text-muted">Latest block</dt>
            <dd class="mt-1 text-[11px] font-medium tabular-nums text-primary">
                {{ $status['latest_block'] === null ? 'Unavailable' : number_format($status['latest_block']) }}
            </dd>
        </div>
        <div>
            <dt class="text-[10px] text-muted">Native currency</dt>
            <dd class="mt-1 text-[11px] font-medium text-primary">{{ $status['native_currency'] }}</dd>
        </div>
        <div>
            <dt class="text-[10px] text-muted">RPC response</dt>
            <dd class="mt-1 text-[11px] font-medium tabular-nums text-primary">
                {{ $status['response_time_ms'] === null ? 'Unavailable' : $status['response_time_ms'].' ms' }}
            </dd>
        </div>
        <div>
            <dt class="text-[10px] text-muted">Last successful connection</dt>
            <dd class="mt-1 text-[10px] font-medium leading-4 text-secondary">
                @if ($status['last_successful_at'])
                    {{ \Illuminate\Support\Carbon::parse($status['last_successful_at'])->format('M j, Y H:i:s T') }}
                @else
                    Never
                @endif
            </dd>
        </div>
    </dl>
</article>
