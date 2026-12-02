@extends('layouts.admin')

@php
    $editing = $zone->exists;
@endphp

@section('title', $editing ? 'Edit zone' : 'Add zone')
@section('nav', 'zones')

@section('content')
<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('admin.zones.index') }}">Delivery zones</a></li>
        <li class="breadcrumb-item active" aria-current="page">{{ $editing ? $zone->zone_name : 'Add zone' }}</li>
    </ol>
</nav>

<h1 class="h3 mb-4">{{ $editing ? 'Edit “'.$zone->zone_name.'”' : 'Add a delivery zone' }}</h1>

@if ($errors->any())
    <div class="alert alert-danger" role="alert">Please check the highlighted fields and try again.</div>
@endif

<div class="row g-4">
    <div class="col-lg-7">
        <form method="POST" action="{{ $editing ? route('admin.zones.update', $zone->id) : route('admin.zones.store') }}" class="be-card p-4" novalidate>
            @csrf
            @if ($editing)
                @method('PUT')
            @endif

            <x-form.input name="zone_name" label="Barangay or zone name" :value="$zone->zone_name" :required="true"
                          maxlength="255" placeholder="e.g. Brgy. San Pedro" />

            <x-form.input name="distance_range" label="Distance" :value="$zone->distance_range" maxlength="50"
                          placeholder="e.g. 1.2 km" help="Shown to customers. Optional." />

            <div class="row">
                <div class="col-sm-6">
                    <x-form.input name="delivery_fee" label="Delivery fee (₱)" type="number" :value="$zone->delivery_fee"
                                  :required="true" step="0.01" min="0" max="1000" inputmode="decimal"
                                  help="Up to two decimals, like 30 or 30.50." />
                </div>
                <div class="col-sm-6">
                    <x-form.input name="estimated_travel_time" label="Travel time (minutes)" type="number"
                                  :value="$zone->estimated_travel_time" :required="true" min="1" max="240" inputmode="numeric" />
                </div>
            </div>

            <input type="hidden" name="is_active" value="0">
            <div class="form-check form-switch mb-4">
                <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1"
                       @checked((bool) old('is_active', $zone->is_active))>
                <label class="form-check-label" for="is_active">Active (customers can choose this zone)</label>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary">{{ $editing ? 'Save changes' : 'Add zone' }}</button>
                <a href="{{ route('admin.zones.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>

    <div class="col-lg-5">
        <div class="be-card p-4 mb-4">
            <h2 class="h6 text-uppercase text-muted mb-3">Good to know</h2>
            <ul class="small mb-0 ps-3">
                <li class="mb-2">A new fee applies to <strong>new</strong> orders and requests only.</li>
                <li class="mb-2">Switching a zone off hides it from checkout, new Buy-for-Me requests and the riders’ barangay list. Existing work carries on.</li>
                <li class="mb-2">At least one zone must stay active.</li>
                <li>Zones are never deleted, because orders and requests point to them.</li>
            </ul>
        </div>

        @if ($editing)
            <div class="be-card p-4">
                <h2 class="h6 text-uppercase text-muted mb-3">Used by</h2>
                <div class="d-flex justify-content-between py-2 border-bottom"><span>Orders</span><strong>{{ number_format($zone->orders_count) }}</strong></div>
                <div class="d-flex justify-content-between py-2 border-bottom"><span>Buy-for-Me requests</span><strong>{{ number_format($zone->buy_for_me_requests_count) }}</strong></div>
                <div class="d-flex justify-content-between py-2 border-bottom"><span>Riders serving it</span><strong>{{ number_format($zone->riders_count) }}</strong></div>
                <div class="d-flex justify-content-between py-2"><span>Customers who prefer it</span><strong>{{ number_format($customers) }}</strong></div>
                <p class="small text-muted mt-3 mb-0">If you rename the zone, those customers’ preferred barangay is updated to the new name.</p>
            </div>
        @endif
    </div>
</div>
@endsection