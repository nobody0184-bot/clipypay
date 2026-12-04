@extends('layouts.merchant')

@section('title', 'Transactions')
@section('heading', 'Transactions')

@section('content')
    <div class="mb-5">
        <h2 class="text-xl font-semibold tracking-[-.03em] text-primary">Your ledger history</h2>
        <p class="mt-1.5 text-xs leading-5 text-muted">Only this merchant’s balanced journal entries are shown. Corrections appear as compensating entries.</p>
    </div>
    <section class="panel-card overflow-hidden">
        <div class="border-b border-line"><x-ledger-entry-table :entries="$ledgerEntries" :amounts="$ledgerAmounts" /></div>
        <div class="px-5 py-3">{{ $ledgerEntries->links() }}</div>
    </section>

    @if ($transactions->count() > 0)
        <section class="panel-card mt-5 overflow-hidden">
            <div class="px-5 py-4">
                <h2 class="text-sm font-semibold text-primary">Legacy transaction records</h2>
                <p class="mt-1 text-[10px] text-muted">These historical rows are retained but are not balance-authoritative.</p>
            </div>
            <div class="border-t border-line"><x-transaction-table :transactions="$transactions" /></div>
            <div class="px-5 py-3">{{ $transactions->links() }}</div>
        </section>
    @endif
@endsection
