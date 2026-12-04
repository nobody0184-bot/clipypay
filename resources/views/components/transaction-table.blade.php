@props(['transactions', 'compact' => false])
<div class="overflow-x-auto">
    <table class="w-full min-w-[690px] text-left">
        <thead>
            <tr class="border-b border-line text-[10px] font-medium uppercase tracking-[.09em] text-muted">
                <th scope="col" class="px-5 py-3.5">Transaction</th>
                <th scope="col" class="px-4 py-3.5">Type</th>
                <th scope="col" class="px-4 py-3.5">Amount</th>
                <th scope="col" class="px-4 py-3.5">Network</th>
                <th scope="col" class="px-4 py-3.5">Status</th>
                <th scope="col" class="px-5 py-3.5 text-right">Date</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-line/70">
            @forelse ($transactions as $transaction)
                <tr class="transition-colors hover:bg-white/[.018]">
                    <td class="px-5 py-4">
                        <div class="flex items-center gap-3">
                            <span @class([
                                'grid h-8 w-8 shrink-0 place-items-center rounded-lg',
                                'bg-[#12342b] text-brand' => $transaction->type === 'deposit',
                                'bg-[#1e2931] text-secondary' => $transaction->type !== 'deposit',
                            ])>
                                <x-icon :name="$transaction->type === 'deposit' ? 'arrow-down' : 'arrow-up'" class="h-4 w-4" />
                            </span>
                            <span class="min-w-0">
                                <span class="block font-mono text-[11px] font-medium text-primary">{{ $transaction->transaction_id }}</span>
                                @if ($transaction->explorer_url)
                                    <a href="{{ $transaction->explorer_url }}" target="_blank" rel="noopener noreferrer" class="mt-1 inline-flex items-center gap-1 font-mono text-[10px] text-muted hover:text-brand">
                                        {{ \Illuminate\Support\Str::limit($transaction->tx_hash, 13, '…') }}
                                        <x-icon name="external" class="h-3 w-3" />
                                    </a>
                                @elseif ($transaction->tx_hash)
                                    <span class="mt-1 block font-mono text-[10px] text-muted">{{ \Illuminate\Support\Str::limit($transaction->tx_hash, 13, '…') }}</span>
                                @else
                                    <span class="mt-1 block text-[10px] text-muted">No on-chain hash</span>
                                @endif
                            </span>
                        </div>
                    </td>
                    <td class="px-4 py-4 text-xs capitalize text-secondary">{{ $transaction->type }}</td>
                    <td class="px-4 py-4">
                        <span @class([
                            'text-xs font-semibold tabular-nums',
                            'text-brand' => $transaction->type === 'deposit',
                            'text-primary' => $transaction->type !== 'deposit',
                        ])>
                            {{ $transaction->type === 'deposit' ? '+' : '−' }}{{ rtrim(rtrim((string) $transaction->amount, '0'), '.') }}
                            <span class="text-[10px] font-medium text-muted">USDT</span>
                        </span>
                    </td>
                    <td class="px-4 py-4">
                        <span class="inline-flex items-center gap-1.5 whitespace-nowrap text-[11px] text-secondary">
                            <span class="h-1.5 w-1.5 rounded-full bg-[#f0b90b]"></span>{{ $transaction->network }}
                        </span>
                    </td>
                    <td class="px-4 py-4">
                        <span @class([
                            'status-pill',
                            'status-success' => in_array($transaction->status, ['confirmed', 'completed'], true),
                            'status-error' => $transaction->status === 'failed',
                            'status-pending' => ! in_array($transaction->status, ['confirmed', 'completed', 'failed'], true),
                        ])>
                            <span class="h-1.5 w-1.5 rounded-full bg-current"></span>{{ ucfirst($transaction->status) }}
                        </span>
                        @if ($transaction->confirmations > 0)
                            <span class="mt-1 block pl-1 text-[9px] text-muted">{{ $transaction->confirmations }} confirmations</span>
                        @endif
                    </td>
                    <td class="px-5 py-4 text-right text-[11px] text-muted">{{ $transaction->created_at?->format('M j, H:i') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="px-5 py-14 text-center">
                        <span class="mx-auto grid h-10 w-10 place-items-center rounded-xl border border-line bg-[#131b22] text-muted"><x-icon name="arrows" class="h-5 w-5" /></span>
                        <p class="mt-3 text-sm font-medium text-primary">No transactions yet</p>
                        <p class="mt-1 text-xs text-muted">Payment activity will appear here when your workspace is connected.</p>
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
