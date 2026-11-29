@extends('layouts.rider')

@section('title', 'Delivery '.$delivery->order->order_number)

@section('content')
@php
    $order = $delivery->order;
    $status = $delivery->delivery_status;
    $payment = $order->payment;
    $isCod = $payment?->payment_method === \App\Enums\PaymentMethod::Cod;
    $active = $status !== \App\Enums\DeliveryStatus::Delivered;
    $profile = $order->vendorProfile;
    $vendor = $order->vendor;
    $customer = $order->customer;
    $zone = $order->deliveryZone;

    $peso = fn ($amount) => '₱'.number_format((float) $amount, 2);
    $mapUrl = fn (string $text) => 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($text);
    $pickupMap = $mapUrl(trim((string) $profile?->business_address));
    $dropoffMap = $mapUrl(trim($order->delivery_address.', '.($zone?->zone_name ?? '').', Binalbagan, Negros Occidental'));
    $itemCount = (int) $order->items->sum('quantity');
@endphp

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('rider.deliveries.index', ['tab' => 'mine']) }}">Deliveries</a></li>
        <li class="breadcrumb-item active" aria-current="page">{{ $order->order_number }}</li>
    </ol>
</nav>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
    <div>
        <h1 class="h3 mb-1">Order {{ $order->order_number }}</h1>
        <p class="text-muted mb-0">
            {{ $profile?->business_name }} &rarr; {{ $zone?->zone_name }}
            @if ($delivery->assigned_at) &middot; accepted {{ $delivery->assigned_at->format('M j, g:i A') }} @endif
        </p>
    </div>
    <span class="be-badge {{ $status->badgeClass() }} fs-6">{{ $status->label() }}</span>
</div>

{{-- Progress --}}
<div class="be-card p-4 mb-4">
    <x-delivery-progress :status="$status" />
</div>

{{-- Next step --}}
<div class="be-card p-4 mb-4">
    <h2 class="h6 text-uppercase text-muted mb-3">What to do next</h2>

    @if ($status === \App\Enums\DeliveryStatus::Accepted)
        <p class="mb-3">
            Go to <strong>{{ $profile?->business_name }}</strong> and pick up the order.
            Check the items against the list below before you leave.
        </p>
        <div class="d-flex flex-wrap gap-2">
            <form method="POST" action="{{ route('rider.deliveries.act', [$delivery->id, 'pickup']) }}">
                @csrf
                <button type="submit" class="btn btn-primary"><i class="bi bi-bag-check me-1"></i> Mark as picked up</button>
            </form>
            <form method="POST" action="{{ route('rider.deliveries.act', [$delivery->id, 'release']) }}"
                  data-confirm="Release this delivery? It goes back to the available list for other riders.">
                @csrf
                <button type="submit" class="btn btn-outline-danger">Release delivery</button>
            </form>
        </div>
        <p class="small text-muted mt-3 mb-0">You can release this delivery until you pick it up.</p>

    @elseif ($status === \App\Enums\DeliveryStatus::PickedUp)
        <p class="mb-3">You have the order. Head to the customer when you are ready. They will be told you are on the way.</p>
        <form method="POST" action="{{ route('rider.deliveries.act', [$delivery->id, 'start']) }}">
            @csrf
            <button type="submit" class="btn btn-primary"><i class="bi bi-bicycle me-1"></i> Start delivery</button>
        </form>

    @elseif ($status === \App\Enums\DeliveryStatus::OnTheWay)
        @if ($isCod)
            <form method="POST" action="{{ route('rider.deliveries.act', [$delivery->id, 'complete']) }}">
                @csrf
                <div class="be-inset p-3 mb-3">
                    Collect <strong class="be-price fs-5">{{ $peso($order->total_amount) }}</strong> in cash from the customer.
                </div>
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="cash_collected" name="cash_collected" value="1" required>
                    <label class="form-check-label" for="cash_collected">
                        I collected {{ $peso($order->total_amount) }} in cash from the customer
                    </label>
                </div>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2-circle me-1"></i> Mark as delivered</button>
            </form>
        @else
            <form method="POST" action="{{ route('rider.deliveries.act', [$delivery->id, 'complete']) }}"
                  data-confirm="Confirm that you handed the order to the customer?">
                @csrf
                <p class="mb-3">This order was <strong>paid by GCash</strong>. Do not collect any money from the customer.</p>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2-circle me-1"></i> Mark as delivered</button>
            </form>
        @endif

    @else
        <p class="mb-2 text-success"><i class="bi bi-check-circle-fill me-1"></i> Delivered{{ $delivery->delivered_at ? ' on '.$delivery->delivered_at->format('M j, Y g:i A') : '' }}.</p>
        <a href="{{ route('rider.history') }}" class="btn btn-outline-primary btn-sm">Back to history</a>
    @endif
</div>

<div class="row g-4">
    <div class="col-lg-7">

        {{-- Items --}}
        <div class="be-card mb-4">
            <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
                <h2 class="h6 text-uppercase text-muted mb-0">Items to pick up</h2>
                <span class="small text-muted">{{ $itemCount }} {{ \Illuminate\Support\Str::plural('item', $itemCount) }}</span>
            </div>
            @foreach ($order->items as $item)
                <div class="d-flex align-items-center gap-3 p-3 {{ $loop->last ? '' : 'border-bottom' }}">
                    <img src="{{ $item->menuItem->image_url }}" alt="" class="be-cart-img">
                    <div class="fw-semibold">{{ $item->quantity }} &times; {{ $item->menuItem->item_name }}</div>
                </div>
            @endforeach
        </div>

        {{-- Money --}}
        <div class="be-card p-4">
            <h2 class="h6 text-uppercase text-muted mb-3">Payment</h2>

            @if ($isCod)
                <div class="d-flex justify-content-between mb-2"><span>Food</span><span>{{ $peso($order->subtotal) }}</span></div>
                <div class="d-flex justify-content-between mb-2"><span>Delivery fee</span><span>{{ $peso($order->delivery_fee) }}</span></div>
                @if ((float) $order->discount_amount > 0)
                    <div class="d-flex justify-content-between mb-2 text-success">
                        <span>Suki Points discount</span><span>−{{ $peso($order->discount_amount) }}</span>
                    </div>
                @endif
                <div class="d-flex justify-content-between fs-5 pt-2 border-top">
                    <strong>{{ $active ? 'Collect from customer' : 'Cash collected' }}</strong>
                    <strong class="be-price">{{ $peso($order->total_amount) }}</strong>
                </div>
            @else
                <p class="mb-1"><span class="be-badge be-badge-success">Paid by GCash</span></p>
                <p class="small text-muted mb-0">The customer already paid the vendor. Do not collect any money.</p>
            @endif
        </div>
    </div>

    <div class="col-lg-5">

        {{-- Pickup --}}
        <div class="be-card p-4 mb-4">
            <h2 class="h6 text-uppercase text-muted mb-3"><i class="bi bi-shop"></i> Pickup</h2>
            <div class="fw-semibold">{{ $profile?->business_name }}</div>
            <p class="mb-2">{{ $profile?->business_address }}</p>
            @if ($vendor?->phone)
                <p class="mb-2"><a href="tel:{{ $vendor->phone }}"><i class="bi bi-telephone"></i> {{ $vendor->phone }}</a></p>
            @endif
            @if ($active)
                <a href="{{ $pickupMap }}" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-geo-alt"></i> Open in Google Maps
                </a>
            @endif
        </div>

        {{-- Customer: shown only while the delivery is active --}}
        @if ($active)
            <div class="be-card p-4">
                <h2 class="h6 text-uppercase text-muted mb-3"><i class="bi bi-person"></i> Deliver to</h2>
                <div class="d-flex align-items-center gap-3 mb-3">
                    <span class="be-avatar">{{ $customer?->initials }}</span>
                    <div>
                        <div class="fw-semibold">{{ $customer?->name ?? 'Customer' }}</div>
                        @if ($customer?->phone)
                            <a href="tel:{{ $customer->phone }}"><i class="bi bi-telephone"></i> {{ $customer->phone }}</a>
                        @endif
                    </div>
                </div>
                <p class="mb-1"><i class="bi bi-geo-alt"></i> {{ $order->delivery_address }}</p>
                <p class="small text-muted mb-3">{{ $zone?->zone_name }} &middot; about {{ $zone?->estimated_travel_time }} min</p>
                <a href="{{ $dropoffMap }}" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-geo-alt"></i> Open in Google Maps
                </a>
            </div>
        @else
            <div class="be-card p-4">
                <h2 class="h6 text-uppercase text-muted mb-2"><i class="bi bi-person"></i> Customer</h2>
                <p class="small text-muted mb-0">The customer’s details are hidden once a delivery is completed.</p>
            </div>
        @endif
    </div>
</div>
@endsection