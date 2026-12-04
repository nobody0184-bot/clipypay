@extends('layouts.merchant')

@section('title', 'Security')
@section('heading', 'Security')

@section('content')
    <div class="mb-5">
        <h2 class="text-xl font-semibold tracking-[-.03em] text-primary">Security settings</h2>
        <p class="mt-1.5 text-xs leading-5 text-muted">Manage the security controls currently available to this merchant account.</p>
    </div>
    <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
        <section class="panel-card p-5">
            <span class="grid h-9 w-9 place-items-center rounded-lg border border-line bg-[#131b22] text-brand"><x-icon name="lock" class="h-4 w-4" /></span>
            <h3 class="mt-4 text-sm font-semibold text-primary">Password</h3>
            <p class="mt-1.5 text-xs leading-5 text-muted">Reset links are time-limited and sent to your merchant login email.</p>
            @if (! in_array(config('mail.default'), ['log', 'array'], true))
                <a href="{{ route('merchant.password.request') }}" class="button-secondary mt-4">Request password reset</a>
            @else
                <p class="mt-4 text-[10px] leading-4 text-[#dbc997]">Reset email delivery is disabled until a private email transport is configured. Contact your administrator.</p>
            @endif
        </section>
        <section class="panel-card p-5">
            <span class="grid h-9 w-9 place-items-center rounded-lg border border-line bg-[#131b22] text-secondary"><x-icon name="shield" class="h-4 w-4" /></span>
            <h3 class="mt-4 text-sm font-semibold text-primary">Additional security</h3>
            <p class="mt-1.5 text-xs leading-5 text-muted">Two-factor authentication and session history are not configured. Do not use this test workspace for real funds.</p>
            <span class="mt-4 inline-flex rounded-md border border-[#665127]/60 bg-[#292316]/60 px-2.5 py-1.5 text-[10px] text-[#dbc997]">Not configured</span>
        </section>
    </div>
@endsection
