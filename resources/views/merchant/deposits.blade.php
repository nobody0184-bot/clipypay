@extends('layouts.merchant')

@section('title', 'Deposits')
@section('heading', 'Deposits')

@section('content')
    <div class="mb-5">
        <h2 class="text-xl font-semibold tracking-[-.03em] text-primary">Matched deposits</h2>
        <p class="mt-1.5 text-xs leading-5 text-muted">Only deposit records linked to your merchant account are shown. Deposits are not balance credits.</p>
    </div>
    <section class="panel-card overflow-hidden" aria-labelledby="merchant-deposits-table">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[800px] text-left">
                <thead><tr class="border-b border-line text-[10px] uppercase tracking-[.08em] text-muted"><th class="px-5 py-3.5">Transaction hash</th><th class="px-4 py-3.5">Recipient</th><th class="px-4 py-3.5">Amount</th><th class="px-4 py-3.5">Confirmations</th><th class="px-5 py-3.5 text-right">Status</th></tr></thead>
                <tbody class="divide-y divide-line/70">
                    @forelse ($deposits as $deposit)
                        <tr>
                            <td class="max-w-64 break-all px-5 py-4 font-mono text-[10px] text-secondary">{{ $deposit->transaction_hash }}</td>
                            <td class="px-4 py-4 font-mono text-[10px] text-secondary">{{ $deposit->recipient_address }}</td>
                            <td class="px-4 py-4 font-mono text-[11px] text-primary">{{ $formattedAmounts[$deposit->id] }} cUSDT</td>
                            <td class="px-4 py-4 text-[11px] text-secondary">{{ number_format($deposit->confirmations) }}</td>
                            <td class="px-5 py-4 text-right"><span class="status-pill {{ $deposit->status === 'confirmed' ? 'status-success' : ($deposit->status === 'failed' ? 'status-error' : 'status-pending') }}">{{ ucfirst($deposit->status) }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-5 py-14 text-center text-xs text-muted">No deposits are matched to this merchant.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3">{{ $deposits->links() }}</div>
    </section>
@endsection
