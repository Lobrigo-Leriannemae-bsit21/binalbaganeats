@extends('layouts.vendor')

@section('title', 'Order '.$order->order_number)

@section('content')
@php
    $status = $order->order_status;
    $payment = $order->payment;
    $isGcash = $payment?->payment_method === \App\Enums\PaymentMethod::Gcash;
    $paymentStatus = $payment?->payment_status;
    $active = ! $status->isFinal();

    $needsReview = $isGcash && $active && $paymentStatus === \App\Enums\PaymentStatus::Submitted;
    $canPrepare = ! $isGcash || $paymentStatus === \App\Enums\PaymentStatus::Verified;
    $gcashMoneyIn = $isGcash && in_array($paymentStatus, [\App\Enums\PaymentStatus::Submitted, \App\Enums\PaymentStatus::Verified], true);
    $refundNote = $gcashMoneyIn && in_array($status, [\App\Enums\OrderStatus::Declined, \App\Enums\OrderStatus::Cancelled], true);

    $rider = $order->delivery?->rider;
    $customer = $order->customer;
    $peso = fn ($amount) => '₱'.number_format((float) $amount, 2);
@endphp

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('vendor.orders.index') }}">Orders</a></li>
        <li class="breadcrumb-item active" aria-current="page">{{ $order->order_number }}</li>
    </ol>
</nav>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
    <div>
        <h1 class="h3 mb-1">Order {{ $order->order_number }}</h1>
        <p class="text-muted mb-0">
            {{ $customer?->name ?? 'Customer' }} &middot; placed {{ $order->created_at->format('M j, Y g:i A') }}
        </p>
    </div>
    <span class="be-badge {{ $status->badgeClass() }} fs-6">{{ $status->label() }}</span>
</div>

{{-- Progress --}}
<div class="be-card p-4 mb-4">
    <x-order-progress :status="$status" />
</div>

{{-- Next step --}}
<div class="be-card p-4 mb-4">
    <h2 class="h6 text-uppercase text-muted mb-3">What to do next</h2>

    @if ($status === \App\Enums\OrderStatus::Pending)
        <p class="mb-3">A customer is waiting for you to respond to this order.</p>
        <div class="d-flex flex-wrap gap-2">
            <form method="POST" action="{{ route('vendor.orders.advance', [$order->id, 'accept']) }}">
                @csrf
                <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i> Accept order</button>
            </form>
            <form method="POST" action="{{ route('vendor.orders.advance', [$order->id, 'decline']) }}"
                  data-confirm="Decline this order? The customer will be notified.{{ $gcashMoneyIn ? ' If you already received their GCash payment, you must return it.' : '' }}">
                @csrf
                <button type="submit" class="btn btn-outline-danger">Decline</button>
            </form>
        </div>
        @if ($isGcash)
            <p class="small text-muted mt-3 mb-0">GCash order: you can start preparing only after you verify the payment.</p>
        @endif

    @elseif ($status === \App\Enums\OrderStatus::Accepted)
        <p class="mb-3">You accepted this order. Start preparing when you are ready.</p>
        @if ($canPrepare)
            <form method="POST" action="{{ route('vendor.orders.advance', [$order->id, 'prepare']) }}">
                @csrf
                <button type="submit" class="btn btn-primary"><i class="bi bi-fire me-1"></i> Start preparing</button>
            </form>
        @else
            <button type="button" class="btn btn-primary" disabled><i class="bi bi-fire me-1"></i> Start preparing</button>
            <p class="small text-muted mt-2 mb-0">
                @if ($paymentStatus === \App\Enums\PaymentStatus::Rejected)
                    You rejected the payment. Waiting for the customer to send their GCash details again.
                @else
                    Verify the customer’s GCash payment first (see Payment below).
                @endif
            </p>
        @endif

    @elseif ($status === \App\Enums\OrderStatus::Preparing)
        <p class="mb-3">Your kitchen is working on this order. Mark it ready once it is packed.</p>
        <form method="POST" action="{{ route('vendor.orders.advance', [$order->id, 'ready']) }}">
            @csrf
            <button type="submit" class="btn btn-primary"><i class="bi bi-bag-check me-1"></i> Mark ready for pickup</button>
        </form>

    @elseif ($status === \App\Enums\OrderStatus::ReadyForPickup)
        <p class="mb-1"><i class="bi bi-hourglass-split me-1"></i> Packed and waiting for a rider to pick it up.</p>
        @if ($rider)
            <p class="small text-muted mb-0">Rider: <strong>{{ $rider->name }}</strong>@if ($rider->phone) &middot; <a href="tel:{{ $rider->phone }}">{{ $rider->phone }}</a>@endif</p>
        @else
            <p class="small text-muted mb-0">Riders can see this delivery and will accept it soon.</p>
        @endif

    @elseif ($status === \App\Enums\OrderStatus::OnTheWay)
        <p class="mb-1"><i class="bi bi-bicycle me-1"></i> This order is on its way to the customer.</p>
        @if ($rider)
            <p class="small text-muted mb-0">Rider: <strong>{{ $rider->name }}</strong></p>
        @endif

    @elseif ($status === \App\Enums\OrderStatus::Delivered)
        <p class="mb-0 text-success"><i class="bi bi-check-circle-fill me-1"></i> Delivered. This order is complete.</p>

    @else
        <p class="mb-0 text-muted">This order was {{ strtolower($status->label()) }}. No further action is needed.</p>
    @endif
</div>

<div class="row g-4">
    <div class="col-lg-7">

        {{-- Items --}}
        <div class="be-card mb-4">
            <div class="p-3 border-bottom"><h2 class="h6 text-uppercase text-muted mb-0">Items</h2></div>
            @foreach ($order->items as $item)
                <div class="d-flex justify-content-between align-items-center gap-3 p-3 {{ $loop->last ? '' : 'border-bottom' }}">
                    <div class="d-flex align-items-center gap-3">
                        <img src="{{ $item->menuItem->image_url }}" alt="" class="be-cart-img">
                        <div>
                            <div class="fw-semibold">{{ $item->menuItem->item_name }}</div>
                            <div class="small text-muted">{{ $item->quantity }} &times; {{ $peso($item->unit_price) }}</div>
                        </div>
                    </div>
                    <strong>{{ $peso($item->line_total) }}</strong>
                </div>
            @endforeach
        </div>

        {{-- Totals --}}
        <div class="be-card p-4 mb-4">
            <h2 class="h6 text-uppercase text-muted mb-3">Order totals</h2>
            <div class="d-flex justify-content-between mb-2">
                <span>Food subtotal <small class="text-muted">(yours)</small></span>
                <strong>{{ $peso($order->subtotal) }}</strong>
            </div>
            <div class="d-flex justify-content-between mb-2">
                <span>Delivery fee <small class="text-muted">(goes to the rider)</small></span>
                <span>{{ $peso($order->delivery_fee) }}</span>
            </div>
            @if ((float) $order->discount_amount > 0)
                <div class="d-flex justify-content-between mb-2 text-success">
                    <span>Suki Points discount <small>(covered by BinalbaganEats)</small></span>
                    <span>−{{ $peso($order->discount_amount) }}</span>
                </div>
            @endif
            <div class="d-flex justify-content-between fs-5 pt-2 border-top">
                <strong>Customer pays</strong><strong class="be-price">{{ $peso($order->total_amount) }}</strong>
            </div>
            <p class="small text-muted mt-3 mb-0">You receive the full food subtotal. Settlement of the delivery fee and the Suki discount happens outside the app.</p>
        </div>

        {{-- History --}}
        @if ($order->statusHistories->isNotEmpty())
            <div class="be-card p-4">
                <h2 class="h6 text-uppercase text-muted mb-3">History</h2>
                <ul class="list-unstyled mb-0">
                    @foreach ($order->statusHistories as $history)
                        <li class="d-flex justify-content-between gap-3 py-2 {{ $loop->last ? '' : 'border-bottom' }}">
                            <span class="fw-semibold">{{ $history->status }}</span>
                            <span class="text-muted small">{{ $history->created_at->format('M j, g:i A') }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>

    <div class="col-lg-5">

        {{-- Customer --}}
        <div class="be-card p-4 mb-4">
            <h2 class="h6 text-uppercase text-muted mb-3">Customer</h2>
            <div class="d-flex align-items-center gap-3">
                <span class="be-avatar">{{ $customer?->initials }}</span>
                <div>
                    <div class="fw-semibold">{{ $customer?->name ?? 'Customer' }}</div>
                    @if ($active && $customer?->phone)
                        <a href="tel:{{ $customer->phone }}" class="small"><i class="bi bi-telephone"></i> {{ $customer->phone }}</a>
                    @endif
                </div>
            </div>
            <hr>
            <p class="small mb-1"><i class="bi bi-geo-alt"></i> Delivery area: <strong>{{ $order->deliveryZone?->zone_name }}</strong></p>
            <p class="small text-muted mb-0">The full delivery address is shared with the rider only.</p>
        </div>

        {{-- Payment --}}
        @if ($payment)
            <div class="be-card p-4 mb-4">
                <h2 class="h6 text-uppercase text-muted mb-3">Payment</h2>

                <div class="d-flex justify-content-between mb-2">
                    <span>Method</span><strong>{{ $payment->payment_method->label() }}</strong>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <span>Status</span>
                    @if ($isGcash)
                        <span class="be-badge {{ $paymentStatus->badgeClass() }}">{{ $paymentStatus->label() }}</span>
                    @else
                        <span class="be-badge be-badge-neutral">{{ $paymentStatus === \App\Enums\PaymentStatus::Paid ? 'Paid' : 'Pay on delivery' }}</span>
                    @endif
                </div>

                @if ($isGcash)
                    @if ($payment->transaction_reference)
                        <div class="d-flex justify-content-between mb-2 gap-2">
                            <span>Reference</span><strong class="text-break text-end">{{ $payment->transaction_reference }}</strong>
                        </div>
                    @endif

                    @if ($payment->proof_of_payment)
                        <a href="{{ route('vendor.orders.payment.proof', $order->id) }}" target="_blank" rel="noopener"
                           class="btn btn-outline-primary btn-sm w-100 mt-1">
                            <i class="bi bi-image"></i> View payment screenshot
                        </a>
                    @endif

                    @if ($needsReview)
                        <div class="be-inset p-3 mt-3">
                            <p class="mb-2">
                                Open <strong>your own GCash account</strong> and check that
                                <strong>{{ $peso($order->total_amount) }}</strong> arrived from this customer
                                with reference <strong class="text-break">{{ $payment->transaction_reference }}</strong>.
                            </p>
                            <p class="small text-muted">Don’t rely on the screenshot alone. Only verify after you see the money in your account.</p>

                            <div class="d-flex flex-wrap gap-2">
                                <form method="POST" action="{{ route('vendor.orders.payment.verify', $order->id) }}"
                                      data-confirm="Confirm that {{ $peso($order->total_amount) }} arrived in your GCash account?">
                                    @csrf
                                    <button type="submit" class="btn btn-primary"><i class="bi bi-patch-check me-1"></i> Verify payment</button>
                                </form>
                                <form method="POST" action="{{ route('vendor.orders.payment.reject', $order->id) }}"
                                      data-confirm="Reject this payment? The customer will be asked to send their GCash details again.">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-danger">Reject</button>
                                </form>
                            </div>
                        </div>
                    @elseif ($paymentStatus === \App\Enums\PaymentStatus::Rejected && $active)
                        <p class="small text-muted mt-3 mb-0">You rejected this payment. Waiting for the customer to submit their GCash details again.</p>
                    @elseif ($paymentStatus === \App\Enums\PaymentStatus::Verified)
                        <p class="small text-success mt-3 mb-0">
                            <i class="bi bi-check-circle-fill"></i> Verified{{ $payment->verified_at ? ' on '.$payment->verified_at->format('M j, g:i A') : '' }}.
                        </p>
                    @endif
                @else
                    <p class="small text-muted mt-2 mb-0">The rider collects <strong>{{ $peso($order->total_amount) }}</strong> in cash when delivering.</p>
                @endif

                @if ($refundNote)
                    <div class="alert alert-warning small mt-3 mb-0">
                        This order was {{ strtolower($status->label()) }}. If you received the customer’s GCash payment, please return it to them.
                    </div>
                @endif
            </div>
        @endif
    </div>
</div>
@endsection