@extends('layouts.auth')

@section('title', 'Merchant sign in')
@section('content')
    <section class="panel-card mx-auto w-full max-w-lg p-5 sm:p-7" aria-labelledby="merchant-login-heading">
        <div class="mb-5">
            <p class="text-[10px] font-semibold uppercase tracking-[.14em] text-brand">Merchant portal</p>
            <h1 id="merchant-login-heading" class="mt-2 text-xl font-semibold tracking-[-.03em] text-primary">Sign in to your workspace</h1>
            <p class="mt-2 text-xs leading-5 text-muted">Use the merchant credentials assigned by your ClipyPay administrator.</p>
        </div>

        @if (session('status'))
            <p class="mb-4 rounded-lg border border-brand/30 bg-[#12342b] px-3 py-2.5 text-xs text-[#9ce7c7]" role="status">{{ session('status') }}</p>
        @endif
        <form method="POST" action="{{ route('merchant.login.store') }}" class="space-y-4">
            @csrf
            <div>
                <label for="email" class="mb-1.5 block text-xs font-medium text-secondary">Merchant email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required maxlength="255" autocomplete="username" autofocus
                    class="w-full rounded-lg border border-line bg-[#111820] px-3 py-2.5 text-sm text-primary focus:border-brand focus:outline-none"
                    @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                @error('email')<p id="email-error" class="mt-1.5 text-xs text-[#ff8585]">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="password" class="mb-1.5 block text-xs font-medium text-secondary">Password</label>
                <input id="password" name="password" type="password" required autocomplete="current-password"
                    class="w-full rounded-lg border border-line bg-[#111820] px-3 py-2.5 text-sm text-primary focus:border-brand focus:outline-none"
                    @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                @error('password')<p id="password-error" class="mt-1.5 text-xs text-[#ff8585]">{{ $message }}</p>@enderror
            </div>
            <label for="remember" class="flex items-center gap-2 text-xs text-secondary">
                <input id="remember" name="remember" type="checkbox" value="1" class="rounded border-line bg-[#111820] text-brand focus:ring-brand">
                Remember this merchant session
            </label>
            <button type="submit" class="button-secondary w-full border-brand/40 text-brand hover:border-brand">Sign in</button>
        </form>
        <p class="mt-4 text-center text-xs"><a href="{{ route('merchant.password.request') }}" class="text-brand hover:text-[#80ebbd]">Forgot your password?</a></p>
        <p class="mt-5 border-t border-line pt-4 text-center text-[11px] text-muted">
            Administrator? <a href="{{ route('admin.login') }}" class="text-secondary hover:text-brand">Admin sign in</a>
        </p>
    </section>
@endsection
