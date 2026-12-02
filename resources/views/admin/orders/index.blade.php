@extends('layouts.admin')

@section('title', 'Orders')

@section('content')
@php
    $keep = array_filter(['q' => $q, 'from' => $from?->toDateString(), 'to' => $to?->toDateString()]);
@endphp

<div class="mb-4">
    <h1 class="h3 mb-1">Orders</h1>
    <p class="text-muted mb-0">Every order on the platform.</p>
</div>

<form method="GET" action="{{ route('admin.orders.index') }}" role="search" class="be-card p-3 mb-3">
    <input type="hidden" name="tab" value="{{ $tab }}">

    @if ($dateError)
        <div class="alert alert-warning py-2" role="alert">{{ $dateError }}</div>
    @endif

    <div class="row g-2 align-items-end">
        <div class="col-lg-5">
            <label for="q" class="form-label small fw-semibold mb-1">Search</label>
            <div class="input-group">
                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                <input type="search" id="q" name="q" value="{{ $q }}" maxlength="100" class="form-control"
                       placeholder="Order number, customer or store…">
            </div>
        </div>
        <div class="col-6 col-lg-2">
            <label for="from" class="form-label small fw-semibold mb-1">Placed from</label>
            <input type="date" id="from" name="from" value="{{ $from?->toDateString() }}" class="form-control">
        </div>
        <div class="col-6 col-lg-2">
            <label for="to" class="form-label small fw-semibold mb-1">Placed to</label>
            <input type="date" id="to" name="to" value="{{ $to?->toDateString() }}" class="form-control">
        </div>
        <div class="col-lg-3 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1">Search</button>
            @if ($q || $from || $to || $tab !== 'all')
                <a href="{{ route('admin.orders.index') }}" class="btn btn-outline-secondary">Clear</a>
            @endif
        </div>
    </div>
</form>

<div class="be-chip-row mb-4">
    @foreach ($tabs as $key => $item)
        <a href="{{ route('admin.orders.index', $keep + ($key === 'all' ? [] : ['tab' => $key])) }}"
           class="be-cat-chip {{ $tab === $key ? 'active' : '' }}">{{ $item['label'] }} <span class="opacity-75">({{ $item['count'] }})</span></a>
    @endforeach
</div>

@if ($orders->isEmpty())
    @if ($q || $from || $to || $tab !== 'all')
        <x-empty-state icon="bi-search" title="No orders found" text="Try a different search, dates or tab.">
            <a href="{{ route('admin.orders.index') }}" class="btn btn-primary">Show all orders</a>
        </x-empty-state>
    @else
        <x-empty-state icon="bi-bag" title="No orders yet" text="Orders placed on the platform will appear here." />
    @endif
@else
    <div class="be-card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Order</th>
                        <th scope="col">Customer</th>
                        <th scope="col">Vendor</th>
                        <th scope="col">Barangay</th>
                        <th scope="col" class="text-end">Total</th>
                        <th scope="col">Payment</th>
                        <th scope="col">Status</th>
                        <th scope="col">Placed</th>
                        <th scope="col"><span class="visually-hidden">Open</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($orders as $order)
                        @php $payment = $order->payment; @endphp
                        <tr>
                            <td class="fw-semibold text-nowrap">
                                <a href="{{ route('admin.orders.show', $order->id) }}" class="text-dark">{{ $order->order_number }}</a>
                                @if ($order->flags_count > 0)
                                    <i class="bi bi-flag-fill text-danger ms-1" title="{{ $order->flags_count }} {{ \Illuminate\Support\Str::plural('note', $order->flags_count) }}"></i>
                                @endif
                            </td>
                            <td>{{ $order->customer?->name ?? '—' }}</td>
                            <td>{{ $order->vendorProfile?->business_name ?? '—' }}</td>
                            <td>{{ $order->deliveryZone?->zone_name ?? '—' }}</td>
                            <td class="text-end text-nowrap">₱{{ number_format((float) $order->total_amount, 2) }}</td>
                            <td class="text-nowrap">
                                @if ($payment)
                                    <div class="small">{{ $payment->payment_method->label() }}</div>
                                    <span class="be-badge {{ $payment->payment_status->badgeClass() }}">{{ $payment->payment_status->label() }}</span>
                                @endif
                            </td>
                            <td><span class="be-badge {{ $order->order_status->badgeClass() }}">{{ $order->order_status->label() }}</span></td>
                            <td class="text-nowrap text-muted small">{{ $order->created_at->format('M j, g:i A') }}</td>
                            <td class="text-end"><a href="{{ route('admin.orders.show', $order->id) }}" class="btn btn-outline-primary btn-sm">View</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="p-3 d-flex justify-content-center">
            {{ $orders->links() }}
        </div>
    </div>
@endif
@endsection