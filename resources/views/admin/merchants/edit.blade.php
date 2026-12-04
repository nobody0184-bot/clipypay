@extends('layouts.app')

@section('title', 'Edit merchant')
@section('heading', 'Edit merchant')

@section('content')
    <div class="mb-5">
        <a href="{{ route('admin.merchants.show', $merchant) }}" class="text-xs text-brand hover:text-[#80ebbd]">← Merchant details</a>
        <h2 class="mt-3 text-xl font-semibold tracking-[-.03em] text-primary">Edit {{ $merchant->name }}</h2>
    </div>
    @include('admin.merchants._form', ['merchant' => $merchant])
@endsection
