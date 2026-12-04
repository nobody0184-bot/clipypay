@extends('layouts.auth')

@section('title', 'Reset merchant password')
@section('content')
    <section class="panel-card mx-auto w-full max-w-lg p-5 sm:p-7" aria-labelledby="forgot-password-heading">
        <h1 id="forgot-password-heading" class="text-xl font-semibold text-primary">Reset your password</h1>
        <p class="mt-2 text-xs leading-5 text-muted">If the email belongs to an active merchant login, we will send a time-limited reset link.</p>
        @if (session('status'))
            <p class="mt-4 rounded-lg border border-brand/30 bg-[#12342b] px-3 py-2.5 text-xs text-[#9ce7c7]" role="status">{{ session('status') }}</p>
        @endif
        @if ($resetDeliveryConfigured)
            <form method="POST" action="{{ route('merchant.password.email') }}" class="mt-5 space-y-4">
                @csrf
                <div>
                    <label for="email" class="mb-1.5 block text-xs font-medium text-secondary">Merchant email</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" required maxlength="255" autocomplete="email"
                        class="w-full rounded-lg border border-line bg-[#111820] px-3 py-2.5 text-sm text-primary focus:border-brand focus:outline-none">
                    @error('email')<p class="mt-1.5 text-xs text-[#ff8585]">{{ $message }}</p>@enderror
                </div>
                <button class="button-secondary w-full border-brand/40 text-brand hover:border-brand">Send reset link</button>
            </form>
        @else
            <p class="mt-5 rounded-lg border border-[#665127]/60 bg-[#292316]/50 p-3 text-xs leading-5 text-[#dbc997]" role="status">
                Password reset delivery is unavailable because this app is configured to write emails to logs. Ask an administrator to set a new password or configure a private email transport.
            </p>
        @endif
        <p class="mt-5 text-center text-xs"><a href="{{ route('merchant.login') }}" class="text-brand hover:text-[#80ebbd]">Back to merchant sign in</a></p>
    </section>
@endsection
