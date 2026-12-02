@extends('layouts.admin')

@section('title', 'Payments')

@section('content')
@php
    $peso = fn (int $cents) => '₱'.number_format($cents / 100, 2);
    $keep = array_filter(['q' => $q, 'method' => $method?->value]);

    $cards = [
        ['GCash waiting for review', $counts['review'], 'bi-phone', 'On orders still open'],
        ['COD to collect', $counts['cod'], 'bi-cash-coin', 'On orders still open'],
        ['Refunds to return', $counts['refunds'], 'bi-arrow-counterclockwise', $peso($refundCents).' in total'],
    ];
@endphp

<div class="mb-4">
    <h1 class="h3 mb-1">Payments</h1>
    <p class="text-muted mb-0">Monitor GCash and cash payments, and refunds for cancelled orders.</p>
</div>

<div class="row g-3 mb-4">
    @foreach ($cards as [$label, $value, $icon, $hint])
        <div class="col-12 col-md-4">
            <div class="be-card be-stat h-100">
                <div class="d-flex align-items-start justify-content-between gap-2">
                    <div>
                        <p class="text-muted small text-uppercase mb-1">{{ $label }}</p>
                        <p class="be-stat-value mb-1">{{ number_format($value) }}</p>
                        <p class="small text-muted mb-0">{{ $hint }}</p>
                    </div>
                    <span class="be-stat-icon"><i class="bi {{ $icon }}"></i></span>
                </div>
            </div>
        </div>
    @endforeach
</div>

<form method="GET" action="{{ route('admin.payments.index') }}" role="search" class="be-card p-3 mb-3">
    <input type="hidden" name="view" value="{{ $view }}">

    <div class="row g-2 align-items-end">
        <div class="{{ $view === 'refunds' ? 'col-lg-9' : 'col-lg-6' }}">
            <label for="q" class="form-label small fw-semibold mb-1">Search</label>
            <div class="input-group">
                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                <input type="search" id="q" name="q" value="{{ $q }}" maxlength="100" class="form-control"
                       placeholder="{{ $view === 'refunds' ? 'Order number or customer…' : 'Order number, GCash reference or customer…' }}">
            </div>
        </div>

        @if ($view !== 'refunds')
            <div class="col-sm-6 col-lg-3">
                <label for="method" class="form-label small fw-semibold mb-1">Method</label>
                <select id="method" name="method" class="form-select">
                    <option value="">All methods</option>
                    <option value="gcash" @selected($method === \App\Enums\PaymentMethod::Gcash)>GCash</option>
                    <option value="cod" @selected($method === \App\Enums\PaymentMethod::Cod)>Cash on Delivery</option>
                </select>
            </div>
        @endif

        <div class="col-lg-3 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1">Search</button>
            @if ($q || $method)
                <a href="{{ route('admin.payments.index', ['view' => $view]) }}" class="btn btn-outline-secondary">Clear</a>
            @endif
        </div>
    </div>
</form>

<div class="be-chip-row mb-4">
    @foreach ($views as $key => $label)
        <a href="{{ route('admin.payments.index', $keep + ($key === 'all' ? [] : ['view' => $key])) }}"
           class="be-cat-chip {{ $view === $key ? 'active' : '' }}">
            {{ $label }}
            @if (isset($counts[$key])) <span class="opacity-75">({{ $counts[$key] }})</span> @endif
        </a>
    @endforeach
</div>

{{-- Refunds --}}
@if ($view === 'refunds')
    @if ($refunds->isEmpty())
        <x-empty-state icon="bi-check2-circle" title="No refunds waiting"
                       :text="$q ? 'Nothing matches your search.' : 'Cancelled or declined GCash orders appear here until their refund is marked as returned.'" />
    @else
        <div class="alert alert-info">
            The vendor received these customers’ GCash payments and must return them. The app cannot move money,
            so mark a refund as returned only after you have confirmed it.
        </div>

        <div class="be-card">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Order</th>
                            <th scope="col">Customer</th>
                            <th scope="col">Vendor to return it</th>
                            <th scope="col" class="text-end">Amount</th>
                            <th scope="col">Order</th>
                            <th scope="col">Payment</th>
                            <th scope="col"><span class="visually-hidden">Action</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($refunds as $order)
                            <tr>
                                <td class="fw-semibold text-nowrap"><a href="{{ route('admin.orders.show', $order->id) }}" class="text-dark">{{ $order->order_number }}</a></td>
                                <td>
                                    <div>{{ $order->customer?->name ?? '—' }}</div>
                                    <div class="small text-muted">{{ $order->customer?->phone }}</div>
                                </td>
                                <td>{{ $order->vendorProfile?->business_name ?? '—' }}</td>
                                <td class="text-end fw-semibold text-nowrap">₱{{ number_format((float) $order->total_amount, 2) }}</td>
                                <td><span class="be-badge {{ $order->order_status->badgeClass() }}">{{ $order->order_status->label() }}</span></td>
                                <td>
                                    @if ($order->payment?->payment_status === \App\Enums\PaymentStatus::Verified)
                                        <span class="be-badge be-badge-success">Verified</span>
                                    @else
                                        <span class="be-badge be-badge-warning" title="The vendor never confirmed it. Check with them whether the money arrived.">Not confirmed</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <form method="POST" action="{{ route('admin.payments.refund', $order->id) }}"
                                          data-confirm="Confirm that ₱{{ number_format((float) $order->total_amount, 2) }} was returned to {{ $order->customer?->name }}?">
                                        @csrf
                                        <button type="submit" class="btn btn-primary btn-sm">Mark returned</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="p-3 d-flex justify-content-center">
                {{ $refunds->links() }}
            </div>
        </div>
    @endif

{{-- Payments --}}
@else
    @if ($payments->isEmpty())
        <x-empty-state icon="bi-wallet2" title="No payments found"
                       :text="($q || $method || $view !== 'all') ? 'Try a different search or tab.' : 'Payments appear here as customers place orders.'" />
    @else
        <div class="be-card">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Order</th>
                            <th scope="col">Customer</th>
                            <th scope="col">Vendor</th>
                            <th scope="col">Method</th>
                            <th scope="col">GCash reference</th>
                            <th scope="col" class="text-end">Amount</th>
                            <th scope="col">Payment</th>
                            <th scope="col">Order status</th>
                            <th scope="col">Date</th>
                            <th scope="col"><span class="visually-hidden">Open</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($payments as $payment)
                            @php $order = $payment->order; @endphp
                            <tr>
                                <td class="fw-semibold text-nowrap"><a href="{{ route('admin.orders.show', $order->id) }}" class="text-dark">{{ $order->order_number }}</a></td>
                                <td>{{ $order->customer?->name ?? '—' }}</td>
                                <td>{{ $order->vendorProfile?->business_name ?? '—' }}</td>
                                <td class="text-nowrap">{{ $payment->payment_method->label() }}</td>
                                <td class="small text-break">{{ $payment->transaction_reference ?? '—' }}</td>
                                <td class="text-end text-nowrap">₱{{ number_format((float) $order->total_amount, 2) }}</td>
                                <td><span class="be-badge {{ $payment->payment_status->badgeClass() }}">{{ $payment->payment_status->label() }}</span></td>
                                <td><span class="be-badge {{ $order->order_status->badgeClass() }}">{{ $order->order_status->label() }}</span></td>
                                <td class="text-nowrap text-muted small">{{ $payment->created_at->format('M j, g:i A') }}</td>
                                <td class="text-end">
                                    <a href="{{ route('admin.orders.show', $order->id) }}"
                                       class="btn btn-sm {{ $payment->payment_status === \App\Enums\PaymentStatus::Submitted && ! $order->order_status->isFinal() ? 'btn-primary' : 'btn-outline-primary' }}">
                                        {{ $payment->payment_status === \App\Enums\PaymentStatus::Submitted && ! $order->order_status->isFinal() ? 'Review' : 'View' }}
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="p-3 d-flex justify-content-center">
                {{ $payments->links() }}
            </div>
        </div>
    @endif
@endif
@endsection