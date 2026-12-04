@extends('layouts.app')

@section('title', 'Merchants')
@section('heading', 'Merchant management')

@section('content')
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="text-xl font-semibold tracking-[-.03em] text-primary">Merchant management</h2>
            <p class="mt-1.5 max-w-2xl text-xs leading-5 text-muted">Manage merchant access without deleting their wallets or financial history.</p>
        </div>
        <a href="{{ route('admin.merchants.create') }}" class="button-secondary border-brand/40 text-brand hover:border-brand">Create merchant</a>
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-lg border border-brand/30 bg-[#12342b] px-4 py-3 text-xs text-[#9ce7c7]" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="mb-4 rounded-lg border border-[#713535]/60 bg-[#301c20] px-4 py-3 text-xs text-[#ffabab]" role="alert">{{ $errors->first() }}</div>
    @endif

    <section class="panel-card overflow-hidden" aria-labelledby="merchant-list-heading">
        <div class="flex items-center justify-between px-5 py-4 sm:px-6">
            <div>
                <h3 id="merchant-list-heading" class="text-sm font-semibold text-primary">Merchants</h3>
                <p class="mt-1 text-[10px] text-muted">Deleted accounts are retained with their financial records.</p>
            </div>
            <span class="rounded-md border border-line px-2.5 py-1.5 text-[10px] text-muted">{{ $merchants->total() }} total</span>
        </div>
        <div class="overflow-x-auto border-t border-line">
            <table class="w-full min-w-[840px] text-left">
                <thead>
                    <tr class="border-b border-line text-[10px] font-medium uppercase tracking-[.09em] text-muted">
                        <th scope="col" class="px-5 py-3.5">Merchant</th>
                        <th scope="col" class="px-4 py-3.5">Login</th>
                        <th scope="col" class="px-4 py-3.5">Status</th>
                        <th scope="col" class="px-4 py-3.5">Financial records</th>
                        <th scope="col" class="px-5 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line/70">
                    @forelse ($merchants as $merchant)
                        @php($merchantUser = $merchant->merchantUsers->first())
                        <tr>
                            <td class="px-5 py-4">
                                <a href="{{ $merchant->trashed() ? '#' : route('admin.merchants.show', $merchant) }}" class="text-xs font-medium text-primary hover:text-brand">{{ $merchant->name }}</a>
                                <span class="mt-1 block text-[10px] text-muted">ID {{ $merchant->id }}</span>
                            </td>
                            <td class="px-4 py-4 text-[11px] text-secondary">{{ $merchantUser?->email ?? 'Not assigned' }}</td>
                            <td class="px-4 py-4">
                                <span class="status-pill {{ $merchant->trashed() ? 'status-error' : ($merchant->status === 'active' ? 'status-success' : 'status-pending') }}">
                                    {{ $merchant->trashed() ? 'Deleted' : ucfirst($merchant->status) }}
                                </span>
                            </td>
                            <td class="px-4 py-4 text-[10px] text-muted">
                                {{ $merchant->wallets_count }} wallets · {{ $merchant->deposits_count }} deposits · {{ $merchant->transactions_count }} transactions
                            </td>
                            <td class="px-5 py-4">
                                <div class="flex justify-end gap-2">
                                    @if ($merchant->trashed())
                                        <form method="POST" action="{{ route('admin.merchants.restore', $merchant->id) }}">
                                            @csrf
                                            <button class="button-secondary min-h-0 px-2.5 py-1.5 text-[10px]">Restore</button>
                                        </form>
                                    @else
                                        <a href="{{ route('admin.merchants.edit', $merchant) }}" class="button-secondary min-h-0 px-2.5 py-1.5 text-[10px]">Edit</a>
                                        <a href="{{ route('admin.merchants.show', $merchant) }}" class="button-secondary min-h-0 px-2.5 py-1.5 text-[10px]">Details</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-5 py-12 text-center text-xs text-muted">No merchants have been created.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3 sm:px-6">{{ $merchants->links() }}</div>
    </section>
@endsection
