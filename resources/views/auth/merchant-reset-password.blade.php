@extends('layouts.auth')

@section('title', 'Choose a new password')
@section('content')
    <section class="panel-card mx-auto w-full max-w-lg p-5 sm:p-7" aria-labelledby="reset-password-heading">
        <h1 id="reset-password-heading" class="text-xl font-semibold text-primary">Choose a new password</h1>
        <p class="mt-2 text-xs leading-5 text-muted">Use at least 12 characters. Reset links expire after 60 minutes.</p>
        <form method="POST" action="{{ route('merchant.password.update') }}" class="mt-5 space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div>
                <label for="email" class="mb-1.5 block text-xs font-medium text-secondary">Merchant email</label>
                <input id="email" name="email" type="email" value="{{ old('email', $email) }}" required maxlength="255" autocomplete="email"
                    class="w-full rounded-lg border border-line bg-[#111820] px-3 py-2.5 text-sm text-primary focus:border-brand focus:outline-none">
                @error('email')<p class="mt-1.5 text-xs text-[#ff8585]">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="password" class="mb-1.5 block text-xs font-medium text-secondary">New password</label>
                <input id="password" name="password" type="password" required minlength="12" autocomplete="new-password"
                    class="w-full rounded-lg border border-line bg-[#111820] px-3 py-2.5 text-sm text-primary focus:border-brand focus:outline-none">
                @error('password')<p class="mt-1.5 text-xs text-[#ff8585]">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="password_confirmation" class="mb-1.5 block text-xs font-medium text-secondary">Confirm password</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required minlength="12" autocomplete="new-password"
                    class="w-full rounded-lg border border-line bg-[#111820] px-3 py-2.5 text-sm text-primary focus:border-brand focus:outline-none">
            </div>
            <button class="button-secondary w-full border-brand/40 text-brand hover:border-brand">Update password</button>
        </form>
    </section>
@endsection
