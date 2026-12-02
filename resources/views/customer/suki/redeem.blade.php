@extends('layouts.app')

@section('title', 'Redeem Suki Points')

@section('content')
<div class="container py-4 py-lg-5">
    <div class="row justify-content-center">
        <div class="col-lg-7">

            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('suki.index') }}">Suki Points</a></li>
                    <li class="breadcrumb-item active" aria-current="page">Redeem</li>
                </ol>
            </nav>

            <h1 class="h3 mb-4">Redeem your points</h1>

            <div class="be-card p-4 mb-4 text-center">
                <p class="text-muted small text-uppercase mb-1">Available balance</p>
                <p class="display-5 fw-bold mb-0">{{ number_format($balance) }} <span class="fs-5 text-muted">points</span></p>
                <p class="text-muted mb-0">≈ ₱{{ number_format($balance * $rules['value_pesos'], 2) }}</p>
            </div>

            <div class="be-card p-4 mb-4">
                <h2 class="h5 mb-3">Using points on your store orders</h2>

                @if (! $features['suki'])
                    <p class="mb-2">Suki Points are paused right now, so they can’t be used on new orders.</p>
                    <p class="text-muted small mb-3">Your balance is safe and will be here when points are back.</p>
                    <a href="{{ route('cart.index') }}" class="btn btn-primary">Back to my cart</a>

                @elseif ($groups->isEmpty())
                    <p class="text-muted">Your cart is empty. Add food from a vendor first, and you’ll see how many points you can use.</p>
                    <a href="{{ route('vendors.index') }}" class="btn btn-primary">Browse vendors</a>

                @else
                    <p class="text-muted small">Each store is checked out as a separate order.</p>
                    @foreach ($groups as $vendorId => $group)
                        @php($vendor = $group['vendorProfile'])
                        <div class="be-inset p-3 mb-3">
                            <h3 class="h6 mb-2">{{ $vendor?->business_name ?? 'Store unavailable' }}</h3>
                            <p class="mb-2">Food subtotal: <strong>₱{{ number_format($group['subtotal'], 2) }}</strong></p>

                            @if ($group['canRedeem'])
                                <p class="small mb-3">
                                    You can use up to <strong>{{ number_format($group['maxPoints']) }} points</strong>
                                    (₱{{ number_format($group['maxPoints'] * $rules['value_pesos'], 2) }} off) on this order.
                                </p>
                            @elseif ($balance < $rules['min_redeem'])
                                <p class="small text-muted mb-3">
                                    You need at least {{ number_format($rules['min_redeem']) }} points to redeem.
                                </p>
                            @else
                                <p class="small text-muted mb-3">
                                    This store's order is too small to use points. Points can cover up to {{ $rules['max_discount_percent'] }}% of its food subtotal.
                                </p>
                            @endif

                            @if ($group['canCheckout'])
                                <a href="{{ route('checkout.show', $vendorId) }}" class="btn btn-primary">
                                    Checkout {{ $vendor?->business_name }}
                                    <i class="bi bi-arrow-right ms-1"></i>
                                </a>
                            @else
                                <p class="small text-warning mb-0">
                                    This store has unavailable items or is closed. Review your cart before checking out.
                                </p>
                            @endif
                        </div>
                    @endforeach
                @endif
            </div>

            <div class="be-inset p-3 small">
                <strong>Remember:</strong> use at least {{ $rules['min_redeem'] }} points, up to {{ $rules['max_discount_percent'] }}% of the food subtotal.
                Delivery fees can’t be discounted, and points you use are held until the order is delivered.
                If the order is cancelled or declined, the points are returned.
            </div>
        </div>
    </div>
</div>
@endsection