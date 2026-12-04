@extends('layouts.merchant')

@section('title', 'Payment requests')
@section('heading', 'Payment requests')

@section('content')
    <section class="panel-card overflow-hidden">
        <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-sm font-semibold text-primary">Your payment requests</h2>
                <p class="mt-1 text-[10px] text-muted">Requests are scoped to your merchant account and expire automatically.</p>
            </div>
            <a href="{{ route('merchant.payment-requests.create') }}" class="button-secondary border-brand/40 bg-brand text-[#07241a] hover:border-brand hover:bg-[#34d99d] self-start sm:self-auto">Create request</a>
        </div>

        <div class="overflow-x-auto border-t border-line">
            <table class="w-full min-w-[780px] text-left text-[11px]">
                <thead>
                    <tr class="border-b border-line text-[10px] uppercase tracking-[.08em] text-muted">
                        <th class="px-5 py-3">Reference</th>
                        <th class="px-4 py-3 text-right">Amount</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Created</th>
                        <th class="px-5 py-3 text-right">Expires</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line/70">
                    @forelse ($paymentRequests as $paymentRequest)
                        <tr>
                            <td class="px-5 py-3.5">
                                <a href="{{ route('merchant.payment-requests.show', $paymentRequest->public_reference) }}" class="font-mono text-brand hover:text-[#80ebbd]">
                                    {{ $paymentRequest->public_reference }}
                                </a>
                            </td>
                            <td class="px-4 py-3.5 text-right font-mono text-primary">{{ $paymentRequest->amount_display }} {{ $paymentRequest->asset_symbol }}</td>
                            <td class="px-4 py-3.5">
                                <span @class([
                                    'status-pill',
                                    'status-success' => $paymentRequest->status === 'paid',
                                    'status-error' => in_array($paymentRequest->status, ['expired', 'cancelled', 'underpaid'], true),
                                    'status-pending' => in_array($paymentRequest->status, ['pending', 'partially_paid', 'overpaid'], true),
                                ])>{{ str($paymentRequest->status)->replace('_', ' ')->title() }}</span>
                            </td>
                            <td class="px-4 py-3.5 text-secondary">{{ $paymentRequest->created_at->format('M j, Y H:i') }}</td>
                            <td class="px-5 py-3.5 text-right text-secondary">{{ $paymentRequest->expires_at->format('M j, Y H:i') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-12 text-center text-xs text-muted">
                                <p>No payment requests yet.</p>
                                <a href="{{ route('merchant.payment-requests.create') }}" class="mt-2 inline-block font-medium text-brand hover:text-[#80ebbd]">Create your first request</a>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($paymentRequests->hasPages())
            <div class="border-t border-line px-5 py-3">{{ $paymentRequests->links() }}</div>
        @endif
    </section>
@endsection
