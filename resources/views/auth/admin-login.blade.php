@extends('layouts.auth')

@section('title', 'Admin sign in')
@section('heading', 'Admin sign in')

@section('content')
    <section class="panel-card mx-auto w-full max-w-lg p-5 sm:p-7" aria-labelledby="admin-login-heading">
        <div class="mb-5">
            <h2 id="admin-login-heading" class="text-xl font-semibold tracking-[-.03em] text-primary">Sign in to testnet tools</h2>
            <p class="mt-2 text-xs leading-5 text-muted">Admin access is required to register or manage public BSC Testnet addresses and inspect deposits.</p>
        </div>

        <form method="POST" action="{{ route('admin.login.store') }}" class="space-y-4">
            @csrf
            <div>
                <label for="email" class="mb-1.5 block text-xs font-medium text-secondary">Admin email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required maxlength="255" autocomplete="username" autofocus
                    class="w-full rounded-lg border border-line bg-[#111820] px-3 py-2.5 text-sm text-primary placeholder:text-muted focus:border-brand focus:outline-none"
                    @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                @error('email')
                    <p id="email-error" class="mt-1.5 text-xs text-[#ff8585]">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password" class="mb-1.5 block text-xs font-medium text-secondary">Password</label>
                <input id="password" name="password" type="password" required autocomplete="current-password"
                    class="w-full rounded-lg border border-line bg-[#111820] px-3 py-2.5 text-sm text-primary placeholder:text-muted focus:border-brand focus:outline-none"
                    @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                @error('password')
                    <p id="password-error" class="mt-1.5 text-xs text-[#ff8585]">{{ $message }}</p>
                @enderror
            </div>

            <label for="remember" class="flex items-center gap-2 text-xs text-secondary">
                <input id="remember" name="remember" type="checkbox" value="1" class="rounded border-line bg-[#111820] text-brand focus:ring-brand">
                Remember this admin session
            </label>

            <button type="submit" class="button-secondary w-full border-brand/40 text-brand hover:border-brand">
                Sign in
            </button>
        </form>

        <p class="mt-5 border-t border-line pt-4 text-[11px] leading-5 text-muted">
            No public sign-up is available. Create an admin account from the local terminal with
            <code class="font-mono text-secondary">php artisan clipypay:admin:create</code>.
        </p>
    </section>
@endsection
