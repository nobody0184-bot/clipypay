@extends('layouts.merchant')

@section('title', 'Profile')
@section('heading', 'Profile')

@section('content')
    <div class="mb-5">
        <h2 class="text-xl font-semibold tracking-[-.03em] text-primary">Merchant profile</h2>
        <p class="mt-1.5 text-xs leading-5 text-muted">Edit only your own merchant profile and login display name.</p>
    </div>
    @if (session('status'))
        <div class="mb-4 rounded-lg border border-brand/30 bg-[#12342b] px-4 py-3 text-xs text-[#9ce7c7]" role="status">{{ session('status') }}</div>
    @endif
    <form method="POST" action="{{ route('merchant.profile.update') }}" class="panel-card max-w-2xl space-y-4 p-5 sm:p-6">
        @csrf
        @method('PUT')
        <div>
            <label for="merchant_name" class="mb-1.5 block text-xs font-medium text-secondary">Business name</label>
            <input id="merchant_name" name="merchant_name" value="{{ old('merchant_name', $merchant->name) }}" required maxlength="255" class="w-full rounded-lg border border-line bg-[#111820] px-3 py-2.5 text-sm text-primary focus:border-brand focus:outline-none">
            @error('merchant_name')<p class="mt-1 text-xs text-[#ff8585]">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="website" class="mb-1.5 block text-xs font-medium text-secondary">Website (optional)</label>
            <input id="website" name="website" type="url" value="{{ old('website', $merchant->website) }}" maxlength="255" class="w-full rounded-lg border border-line bg-[#111820] px-3 py-2.5 text-sm text-primary focus:border-brand focus:outline-none">
            @error('website')<p class="mt-1 text-xs text-[#ff8585]">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="account_name" class="mb-1.5 block text-xs font-medium text-secondary">Login display name</label>
            <input id="account_name" name="account_name" value="{{ old('account_name', $merchantUser->name) }}" required maxlength="255" class="w-full rounded-lg border border-line bg-[#111820] px-3 py-2.5 text-sm text-primary focus:border-brand focus:outline-none">
            @error('account_name')<p class="mt-1 text-xs text-[#ff8585]">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="mb-1.5 block text-xs font-medium text-secondary">Login email</label>
            <p class="rounded-lg border border-line bg-[#111820] px-3 py-2.5 text-sm text-muted">{{ $merchantUser->email }}</p>
            <p class="mt-1 text-[10px] text-muted">Ask an administrator to change your login email.</p>
        </div>
        <button class="button-secondary border-brand/40 text-brand hover:border-brand">Save profile</button>
    </form>
@endsection
