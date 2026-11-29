@extends('layouts.rider')

@section('title', 'Delivery completed')

@section('content')
@php
    $order = $delivery->order;
    $isCod = $order->payment?->payment_method === \App\Enums\PaymentMethod::Cod;
@endphp

<div class="row justify-content-center">
    <div class="col-lg-6">
        <div class="be-card p-4 p-md-5 text-center">
            <div class="be-success-check mx-auto mb-3"><i class="bi bi-check-lg"></i></div>
            <h1 class="h3 mb-2">Delivery Completed!</h1>
            <p class="text-muted mb-1">Great job! You have successfully delivered order <strong>{{ $order->order_number }}</strong>.</p>

            @if ($isCod)
                <p class="small mb-0">Cash collected: <strong class="be-price">₱{{ number_format((float) $order->total_amount, 2) }}</strong></p>
            @endif

            <div class="d-flex flex-wrap justify-content-center gap-2 mt-4">
                <a href="{{ route('rider.dashboard') }}" class="btn btn-primary">Back to Dashboard</a>
                <a href="{{ route('rider.deliveries.index') }}" class="btn btn-outline-primary">Find more deliveries</a>
            </div>
        </div>
    </div>
</div>
@endsection