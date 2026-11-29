@extends('layouts.rider')

@section('title', 'Deliveries')

@section('content')
@php
    $peso = fn ($amount) => '₱'.number_format((float) $amount, 2);
    $full = $activeCount >= $limit;
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">Deliveries</h1>
        <p class="text-muted mb-0">Accept orders that are ready for pickup in your barangays.</p>
    </div>
    <a href="{{ route('rider.deliveries.index', ['tab' => $tab]) }}" class="btn btn-outline-primary">
        <i class="bi bi-arrow-clockwise me-1"></i> Refresh
    </a>
</div>

<div class="be-card p-3 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span>
        <i class="bi bi-speedometer2 me-1"></i>
        Active jobs: <strong>{{ $activeCount }} of {{ $limit }}</strong>
    </span>
    @if ($full)
        <span class="be-badge be-badge-warning">Full. Finish a job to accept another</span>
    @else
        <span class="be-badge be-badge-success">You can accept {{ $limit - $activeCount }} more</span>
    @endif
</div>

<div class="be-chip-row mb-4">
    <a href="{{ route('rider.deliveries.index', ['tab' => 'available']) }}"
       class="be-cat-chip {{ $tab === 'available' ? 'active' : '' }}">Available <span class="opacity-75">({{ $availableCount }})</span></a>
    <a href="{{ route('rider.deliveries.index', ['tab' => 'mine']) }}"
       class="be-cat-chip {{ $tab === 'mine' ? 'active' : '' }}">My deliveries <span class="opacity-75">({{ $mineCount }})</span></a>
</div>

{{-- Available --}}
@if ($tab === 'available')
    @if ($available->isEmpty())
        @if ($zoneCount === 0)
            <x-empty-state icon="bi-geo-alt" title="You haven’t chosen your barangays"
                           text="Choose the barangays you can deliver to, and ready orders there will show up here.">
                <a href="{{ route('rider.profile') }}#barangays" class="btn btn-primary">Choose barangays</a>
            </x-empty-state>
        @else
            <x-empty-state icon="bi-bicycle" title="No deliveries waiting"
                           text="New orders appear here as soon as vendors mark them ready for pickup. This page refreshes by itself." />
        @endif
    @else
        @foreach ($available as $delivery)
            @php
                $order = $delivery->order;
                $profile = $order->vendorProfile;
                $isCod = $order->payment?->payment_method === \App\Enums\PaymentMethod::Cod;
                $items = (int) $order->items_sum_quantity;
            @endphp

            <div class="be-card be-job-card is-ready mb-3">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                    <div class="d-flex align-items-center gap-3">
                        <img src="{{ $profile?->image_url ?? asset('images/placeholder-store.svg') }}" alt="" class="be-cart-img">
                        <div>
                            <div class="fw-bold">{{ $profile?->business_name ?? 'Vendor' }}</div>
                            <div class="small text-muted">
                                {{ $order->order_number }} &middot; {{ $items }} {{ \Illuminate\Support\Str::plural('item', $items) }}
                                &middot; ready {{ $delivery->created_at->diffForHumans() }}
                            </div>
                        </div>
                    </div>
                    <span class="be-badge {{ $isCod ? 'be-badge-warning' : 'be-badge-success' }}">
                        {{ $isCod ? 'Collect '.$peso($order->total_amount) : 'Paid by GCash' }}
                    </span>
                </div>

                <dl class="be-job-route mb-3">
                    <dt>Pick up</dt>
                    <dd>{{ $profile?->business_address }}</dd>
                    <dt>Deliver to</dt>
                    <dd>{{ $order->deliveryZone?->zone_name }} &middot; about {{ $order->deliveryZone?->estimated_travel_time }} min</dd>
                    <dt>Delivery fee</dt>
                    <dd>{{ $peso($order->delivery_fee) }}</dd>
                </dl>

                <form method="POST" action="{{ route('rider.deliveries.act', [$delivery->id, 'accept']) }}">
                    @csrf
                    <button type="submit" class="btn btn-primary" @disabled($full)>
                        <i class="bi bi-check-lg me-1"></i> Accept delivery
                    </button>
                </form>
            </div>
        @endforeach

        <div class="mt-4 d-flex justify-content-center">
            {{ $available->links() }}
        </div>
    @endif

{{-- Mine --}}
@else
    @if ($mine->isEmpty())
        <x-empty-state icon="bi-clipboard-check" title="No active deliveries"
                       text="Deliveries you accept will show here until you complete them.">
            <a href="{{ route('rider.deliveries.index') }}" class="btn btn-primary">See available deliveries</a>
        </x-empty-state>
    @else
        @foreach ($mine as $delivery)
            @php
                $order = $delivery->order;
                $profile = $order->vendorProfile;
                $isCod = $order->payment?->payment_method === \App\Enums\PaymentMethod::Cod;
                $items = (int) $order->items_sum_quantity;
            @endphp

            <div class="be-card be-job-card mb-3">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                    <div>
                        <div class="fw-bold">{{ $order->order_number }}</div>
                        <div class="small text-muted">
                            {{ $profile?->business_name ?? 'Vendor' }} &middot; {{ $items }} {{ \Illuminate\Support\Str::plural('item', $items) }}
                        </div>
                    </div>
                    <span class="be-badge {{ $delivery->delivery_status->badgeClass() }}">{{ $delivery->delivery_status->label() }}</span>
                </div>

                <dl class="be-job-route mb-3">
                    <dt>Customer</dt>
                    <dd>{{ \Illuminate\Support\Str::before($order->customer?->name ?? 'Customer', ' ') }}</dd>
                    <dt>Deliver to</dt>
                    <dd>{{ $order->deliveryZone?->zone_name }}</dd>
                    <dt>Payment</dt>
                    <dd>{{ $isCod ? 'Collect '.$peso($order->total_amount).' in cash' : 'Paid by GCash' }}</dd>
                </dl>

                <a href="{{ route('rider.deliveries.show', $delivery->id) }}" class="btn btn-primary">
                    Open delivery <i class="bi bi-arrow-right ms-1"></i>
                </a>
            </div>
        @endforeach
    @endif
@endif
@endsection

@if ($tab === 'available')
    @push('scripts')
        <script>
            // Refresh every 30 seconds so new orders show up, but only while the tab is visible.
            setTimeout(function reload() {
                if (document.hidden) { setTimeout(reload, 5000); return; }
                window.location.reload();
            }, 30000);
        </script>
    @endpush
@endif