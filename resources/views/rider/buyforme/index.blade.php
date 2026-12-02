@extends('layouts.rider')

@section('title', 'Buy-for-Me')

@section('content')
@php
    $full = $activeCount >= $limit;
    $peso = fn ($amount) => '₱'.number_format((float) $amount, 2);
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">Buy-for-Me</h1>
        <p class="text-muted mb-0">Buy items for customers in your barangays and deliver them.</p>
    </div>
    <a href="{{ route('rider.buyforme.index', ['tab' => $tab]) }}" class="btn btn-outline-primary">
        <i class="bi bi-arrow-clockwise me-1"></i> Refresh
    </a>
</div>

<div class="be-card p-3 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span><i class="bi bi-speedometer2 me-1"></i> Active jobs: <strong>{{ $activeCount }} of {{ $limit }}</strong> (deliveries and requests together)</span>
    @if ($full)
        <span class="be-badge be-badge-warning">Full. Finish a job to accept another</span>
    @else
        <span class="be-badge be-badge-success">You can accept {{ $limit - $activeCount }} more</span>
    @endif
</div>

@unless ($hasGcash)
    <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-phone me-1"></i> Add your GCash number to accept GCash requests. Cash on Delivery requests do not need GCash.</span>
        <a href="{{ route('rider.profile') }}#gcash" class="btn btn-sm btn-primary">Add GCash details</a>
    </div>
@endunless

<div class="be-chip-row mb-4">
    <a href="{{ route('rider.buyforme.index', ['tab' => 'available']) }}"
       class="be-cat-chip {{ $tab === 'available' ? 'active' : '' }}">Available <span class="opacity-75">({{ $availableCount }})</span></a>
    <a href="{{ route('rider.buyforme.index', ['tab' => 'mine']) }}"
       class="be-cat-chip {{ $tab === 'mine' ? 'active' : '' }}">My requests <span class="opacity-75">({{ $mineCount }})</span></a>
</div>

@if ($tab === 'available')
    @if ($available->isEmpty())
        @if ($zoneCount === 0)
            <x-empty-state icon="bi-geo-alt" title="You haven’t chosen your barangays"
                           text="Choose the barangays you serve, and requests there will show up here.">
                <a href="{{ route('rider.profile') }}#barangays" class="btn btn-primary">Choose barangays</a>
            </x-empty-state>
        @else
            <x-empty-state icon="bi-bag-heart" title="No open requests"
                           text="New Buy-for-Me requests in your barangays appear here. This page refreshes by itself." />
        @endif
    @else
        @foreach ($available as $item)
            <div class="be-card be-job-card is-ready mb-3">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                    <div>
                        <div class="fw-bold">{{ $item->establishment_name }}</div>
                        <div class="small text-muted">{{ $item->request_code }} &middot; requested {{ $item->created_at->diffForHumans() }}</div>
                    </div>
                    <span class="be-badge be-badge-info">
                        {{ $item->isCod() ? 'Cash on Delivery' : $advancePercent.'% advance by GCash' }}
                    </span>
                </div>

                <dl class="be-job-route mb-3">
                    <dt>Items</dt>
                    <dd>{{ \Illuminate\Support\Str::limit($item->items_summary, 140) }}</dd>
                    <dt>Deliver to</dt>
                    <dd>{{ $item->deliveryZone?->zone_name }} &middot; about {{ $item->deliveryZone?->estimated_travel_time }} min</dd>
                    <dt>Delivery fee</dt>
                    <dd>{{ $peso($item->delivery_fee) }}</dd>
                </dl>

                <form method="POST" action="{{ route('rider.buyforme.act', [$item->id, 'accept']) }}">
                    @csrf
                    <button type="submit" class="btn btn-primary" @disabled($full || (! $hasGcash && ! $item->isCod()))>
                        <i class="bi bi-check-lg me-1"></i> Accept request
                    </button>
                </form>
            </div>
        @endforeach

        <div class="mt-4 d-flex justify-content-center">{{ $available->links() }}</div>
    @endif
@else
    @if ($mine->isEmpty())
        <x-empty-state icon="bi-clipboard-check" title="No active requests"
                       text="Requests you accept will show here until you complete them.">
            <a href="{{ route('rider.buyforme.index') }}" class="btn btn-primary">See available requests</a>
        </x-empty-state>
    @else
        @foreach ($mine as $item)
            <div class="be-card be-job-card mb-3">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                    <div>
                        <div class="fw-bold">{{ $item->request_code }}</div>
                        <div class="small text-muted">{{ $item->establishment_name }}</div>
                    </div>
                    <span class="be-badge {{ $item->request_status->badgeClass() }}">{{ $item->request_status->label() }}</span>
                </div>

                <dl class="be-job-route mb-3">
                    <dt>Customer</dt>
                    <dd>{{ \Illuminate\Support\Str::before($item->customer?->name ?? 'Customer', ' ') }}</dd>
                    <dt>Deliver to</dt>
                    <dd>{{ $item->deliveryZone?->zone_name }}</dd>
                </dl>

                <a href="{{ route('rider.buyforme.show', $item->id) }}" class="btn btn-primary">
                    Open request <i class="bi bi-arrow-right ms-1"></i>
                </a>
            </div>
        @endforeach
    @endif
@endif
@endsection

@if ($tab === 'available')
    @push('scripts')
        <script>
            // Refresh every 30 seconds so new requests show up, but only while the tab is visible.
            setTimeout(function reload() {
                if (document.hidden) { setTimeout(reload, 5000); return; }
                window.location.reload();
            }, 30000);
        </script>
    @endpush
@endif