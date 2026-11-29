@extends('layouts.vendor')

@section('title', 'Orders')

@section('content')
@php
    $emptyText = [
        'new' => 'No new orders right now. New orders appear here the moment customers place them.',
        'preparing' => 'Nothing is being prepared right now.',
        'ready' => 'No orders are waiting for a rider.',
        'delivery' => 'No orders are on their way.',
        'completed' => 'No completed orders yet.',
        'cancelled' => 'No cancelled or declined orders.',
        'all' => 'You have no orders yet.',
    ];
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">Orders</h1>
        <p class="text-muted mb-0">Accept new orders and follow them until a rider takes over.</p>
    </div>

    <form method="GET" action="{{ route('vendor.orders.index') }}" role="search" class="be-order-search">
        <input type="hidden" name="tab" value="{{ $active }}">
        <div class="input-group">
            <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
            <input type="search" name="q" value="{{ $q }}" maxlength="100" class="form-control"
                   placeholder="Order number…" aria-label="Search by order number">
            <button class="btn btn-primary" type="submit">Search</button>
        </div>
    </form>
</div>

<div class="be-chip-row mb-4">
    @foreach ($tabs as $key => $tab)
        <a href="{{ route('vendor.orders.index', array_filter(['tab' => $key, 'q' => $q])) }}"
           class="be-cat-chip {{ $active === $key ? 'active' : '' }}">
            {{ $tab['label'] }} <span class="opacity-75">({{ $tab['count'] }})</span>
        </a>
    @endforeach
</div>

@if ($active === 'new' && $orders->isNotEmpty())
    <p class="small text-muted mb-3"><i class="bi bi-sort-down-alt"></i> Oldest first, so the customer who has waited longest is on top.</p>
@endif

@if ($orders->isEmpty())
    @if ($q)
        <x-empty-state icon="bi-search" title="No orders found"
                       text="No order in this list matches “{{ $q }}”.">
            <a href="{{ route('vendor.orders.index', ['tab' => $active]) }}" class="btn btn-primary">Clear search</a>
        </x-empty-state>
    @else
        <x-empty-state icon="bi-bag" title="Nothing here" :text="$emptyText[$active]" />
    @endif
@else
    @foreach ($orders as $order)
        @php
            $payment = $order->payment;
            $isGcash = $payment?->payment_method === \App\Enums\PaymentMethod::Gcash;
            $isNew = $order->order_status === \App\Enums\OrderStatus::Pending;
            $needsReview = $isGcash && ! $order->order_status->isFinal()
                && $payment->payment_status === \App\Enums\PaymentStatus::Submitted;
            $moneyIn = $isGcash && in_array($payment->payment_status, [\App\Enums\PaymentStatus::Submitted, \App\Enums\PaymentStatus::Verified], true);
            $items = (int) $order->items_sum_quantity;
        @endphp

        <div class="be-card be-order-card mb-3 {{ $isNew ? 'is-new' : '' }}">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                <div>
                    <a href="{{ route('vendor.orders.show', $order->id) }}" class="fw-bold text-dark text-decoration-none">{{ $order->order_number }}</a>
                    <div class="small text-muted">
                        {{ \Illuminate\Support\Str::before($order->customer?->name ?? 'Customer', ' ') }}
                        &middot; {{ $items }} {{ \Illuminate\Support\Str::plural('item', $items) }}
                        &middot; {{ $order->created_at->format('M j, g:i A') }}
                    </div>
                </div>
                <div class="text-end">
                    <div class="be-price fs-5">₱{{ number_format($order->subtotal, 2) }}</div>
                    <div class="small text-muted">food total</div>
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="be-badge {{ $order->order_status->badgeClass() }}">{{ $order->order_status->label() }}</span>

                    @if ($payment)
                        <span class="small text-muted">{{ $payment->payment_method->label() }}</span>

                        @if ($isGcash)
                            <span class="be-badge {{ $payment->payment_status->badgeClass() }}">{{ $payment->payment_status->label() }}</span>
                        @else
                            <span class="be-badge be-badge-neutral">
                                {{ $payment->payment_status === \App\Enums\PaymentStatus::Paid ? 'Paid' : 'Pay on delivery' }}
                            </span>
                        @endif
                    @endif

                    @if ($needsReview)
                        <span class="be-badge be-badge-warning"><i class="bi bi-exclamation-circle"></i> Verify payment</span>
                    @endif
                </div>

                <div class="d-flex flex-wrap gap-2">
                    @if ($isNew)
                        <form method="POST" action="{{ route('vendor.orders.advance', [$order->id, 'accept']) }}">
                            @csrf
                            <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check-lg"></i> Accept</button>
                        </form>

                        <form method="POST" action="{{ route('vendor.orders.advance', [$order->id, 'decline']) }}"
                              data-confirm="Decline {{ $order->order_number }}? The customer will be notified.{{ $moneyIn ? ' If you already received their GCash payment, you must return it.' : '' }}">
                            @csrf
                            <button type="submit" class="btn btn-outline-danger btn-sm">Decline</button>
                        </form>
                    @endif

                    <a href="{{ route('vendor.orders.show', $order->id) }}" class="btn btn-outline-primary btn-sm">View</a>
                </div>
            </div>
        </div>
    @endforeach

    <div class="mt-4 d-flex justify-content-center">
        {{ $orders->links() }}
    </div>
@endif
@endsection

@push('scripts')
    <script>
        // Refresh every 30 seconds so new orders show up, but only while the tab is visible and nothing is being typed.
        setTimeout(function reload() {
            var typing = document.activeElement && ['INPUT', 'TEXTAREA', 'SELECT'].indexOf(document.activeElement.tagName) !== -1;
            if (document.hidden || typing) { setTimeout(reload, 5000); return; }
            window.location.reload();
        }, 30000);
    </script>
@endpush