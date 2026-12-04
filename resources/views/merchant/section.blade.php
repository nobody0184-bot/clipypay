@extends('layouts.merchant')

@section('title', $section[0])
@section('heading', $section[0])

@section('content')
    <section class="panel-card grid min-h-[330px] place-items-center px-6 py-12 text-center">
        <div class="max-w-md">
            <span class="mx-auto grid h-12 w-12 place-items-center rounded-xl border border-line bg-[#131b22] text-secondary"><x-icon name="lock" class="h-5 w-5" /></span>
            <h2 class="mt-4 text-sm font-semibold text-primary">{{ $section[0] }} unavailable</h2>
            <p class="mt-2 text-xs leading-5 text-muted">{{ $section[1] }} No keys, endpoints, or payment requests are fabricated.</p>
            <a href="{{ route('merchant.dashboard') }}" class="button-secondary mx-auto mt-5">Back to dashboard</a>
        </div>
    </section>
@endsection
