@extends('layouts.admin')

@section('title', 'Delivery zones')

@section('content')
@php
    $chips = [
        'all' => ['All', $counts['all']],
        'active' => ['Active', $counts['active']],
        'inactive' => ['Switched off', $counts['inactive']],
    ];
    $keep = array_filter(['q' => $q]);
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">Delivery zones</h1>
        <p class="text-muted mb-0">One zone per barangay. The fee is shown to customers at checkout.</p>
    </div>
    <a href="{{ route('admin.zones.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i> Add zone</a>
</div>

<div class="alert alert-info">
    A new fee applies to <strong>new</strong> orders and requests only. Existing ones keep the fee they were created with.
    Zones are never deleted. Switch a zone off to stop customers choosing it.
</div>

<form method="GET" action="{{ route('admin.zones.index') }}" role="search" class="be-card p-3 mb-3">
    @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif

    <div class="row g-2 align-items-end">
        <div class="col-lg-9">
            <label for="q" class="form-label small fw-semibold mb-1">Search</label>
            <div class="input-group">
                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                <input type="search" id="q" name="q" value="{{ $q }}" maxlength="100" class="form-control" placeholder="Barangay or distance…">
            </div>
        </div>
        <div class="col-lg-3 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1">Search</button>
            @if ($q || $status)
                <a href="{{ route('admin.zones.index') }}" class="btn btn-outline-secondary">Clear</a>
            @endif
        </div>
    </div>
</form>

<div class="be-chip-row mb-4">
    @foreach ($chips as $key => [$label, $count])
        <a href="{{ route('admin.zones.index', $key === 'all' ? $keep : $keep + ['status' => $key]) }}"
           class="be-cat-chip {{ ($key === 'all' && ! $status) || $status === $key ? 'active' : '' }}">{{ $label }} <span class="opacity-75">({{ $count }})</span></a>
    @endforeach
</div>

@if ($zones->isEmpty())
    <x-empty-state icon="bi-geo-alt" title="No zones found"
                   :text="($q || $status) ? 'Try a different search or clear the filters.' : 'Add the first delivery zone.'">
        <a href="{{ route('admin.zones.index') }}" class="btn btn-primary">Show all zones</a>
    </x-empty-state>
@else
    <div class="be-card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Barangay / zone</th>
                        <th scope="col">Distance</th>
                        <th scope="col" class="text-end">Fee</th>
                        <th scope="col" class="text-end">Travel</th>
                        <th scope="col">Used by</th>
                        <th scope="col">Status</th>
                        <th scope="col"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($zones as $zone)
                        <tr class="{{ $zone->is_active ? '' : 'table-secondary' }}">
                            <td class="fw-semibold">{{ $zone->zone_name }}</td>
                            <td>{{ $zone->distance_range ?? '—' }}</td>
                            <td class="text-end text-nowrap">₱{{ number_format((float) $zone->delivery_fee, 2) }}</td>
                            <td class="text-end text-nowrap">{{ $zone->estimated_travel_time }} min</td>
                            <td class="small text-muted">
                                {{ $zone->orders_count }} {{ \Illuminate\Support\Str::plural('order', $zone->orders_count) }},
                                {{ $zone->buy_for_me_requests_count }} {{ \Illuminate\Support\Str::plural('request', $zone->buy_for_me_requests_count) }},
                                {{ $zone->riders_count }} {{ \Illuminate\Support\Str::plural('rider', $zone->riders_count) }}
                            </td>
                            <td><span class="be-badge {{ $zone->is_active ? 'be-badge-success' : 'be-badge-neutral' }}">{{ $zone->is_active ? 'Active' : 'Switched off' }}</span></td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('admin.zones.edit', $zone->id) }}" class="btn btn-outline-primary btn-sm">Edit</a>

                                @if ($zone->is_active)
                                    <form method="POST" action="{{ route('admin.zones.status', [$zone->id, 'deactivate']) }}" class="d-inline"
                                          data-confirm="Switch off {{ $zone->zone_name }}? Customers can no longer choose it. Existing orders carry on.">
                                        @csrf
                                        <button type="submit" class="btn btn-outline-danger btn-sm">Switch off</button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('admin.zones.status', [$zone->id, 'activate']) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-primary btn-sm">Activate</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="p-3 d-flex justify-content-center">
            {{ $zones->links() }}
        </div>
    </div>
@endif
@endsection