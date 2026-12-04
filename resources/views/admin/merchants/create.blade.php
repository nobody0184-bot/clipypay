@extends('layouts.app')

@section('title', 'Create merchant')
@section('heading', 'Create merchant')

@section('content')
    <div class="mb-5">
        <a href="{{ route('admin.merchants.index') }}" class="text-xs text-brand hover:text-[#80ebbd]">← Merchants</a>
        <h2 class="mt-3 text-xl font-semibold tracking-[-.03em] text-primary">Create merchant account</h2>
        <p class="mt-1.5 text-xs leading-5 text-muted">Create the business record and its separate merchant login.</p>
    </div>
    @include('admin.merchants._form')
@endsection
