@extends('layouts.merchant')

@section('title', 'Wallets')
@section('heading', 'Wallets')

@section('content')
    <div class="mb-5">
        <h2 class="text-xl font-semibold tracking-[-.03em] text-primary">Your wallets</h2>
        <p class="mt-1.5 text-xs leading-5 text-muted">Public BSC Testnet addresses registered to your merchant account.</p>
    </div>
    <section class="panel-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[700px] text-left">
                <thead><tr class="border-b border-line text-[10px] uppercase tracking-[.08em] text-muted"><th class="px-5 py-3.5">Public address</th><th class="px-4 py-3.5">Owner</th><th class="px-4 py-3.5">Network</th><th class="px-5 py-3.5 text-right">Status</th></tr></thead>
                <tbody class="divide-y divide-line/70">
                    @forelse ($wallets as $wallet)
                        <tr>
                            <td class="break-all px-5 py-4 font-mono text-[10px] text-secondary">{{ $wallet->address }}</td>
                            <td class="px-4 py-4 text-[11px] text-secondary">{{ ucfirst($wallet->owner_type) }} · {{ $wallet->owner_reference }}</td>
                            <td class="px-4 py-4 text-[11px] text-secondary">{{ $wallet->network }} · {{ $wallet->chain_id }}</td>
                            <td class="px-5 py-4 text-right"><span class="status-pill {{ $wallet->status === 'active' ? 'status-success' : 'status-pending' }}">{{ ucfirst($wallet->status) }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-5 py-14 text-center text-xs text-muted">No wallets are registered to this merchant.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3">{{ $wallets->links() }}</div>
    </section>
@endsection
