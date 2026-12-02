@extends('layouts.admin')

@section('title', 'Deliveries')

@section('content')
<div class="mb-4">
    <h1 class="h3 mb-1">Deliveries</h1>
    <p class="text-muted mb-0">Food deliveries from ready-for-pickup to delivered. Deliveries waiting more than {{ $stuckMinutes }} minutes are marked <span class="be-badge be-badge-warning">Stuck</span>.</p>
</div>

<form method="GET" action="{{ route('admin.deliveries.index') }}" role="search" class="be-card p-3 mb-3">
    <input type="hidden" name="tab" value="{{ $tab }}">
    <div class="row g-2 align-items-end">
        <div class="col-lg-9">
            <label for="q" class="form-label small fw-semibold mb-1">Search</label>
            <div class="input-group">
                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                <input type="search" id="q" name="q" value="{{ $q }}" maxlength="100" class="form-control"
                       placeholder="Order number, store or rider…">
            </div>
        </div>
        <div class="col-lg-3 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1">Search</button>
            @if ($q)
                <a href="{{ route('admin.deliveries.index', ['tab' => $tab]) }}" class="btn btn-outline-secondary">Clear</a>
            @endif
        </div>
    </div>
</form>

<div class="be-chip-row mb-4">
    @foreach ($tabs as $key => $item)
        <a href="{{ route('admin.deliveries.index', array_filter(['tab' => $key, 'q' => $q])) }}"
           class="be-cat-chip {{ $tab === $key ? 'active' : '' }}">{{ $item['label'] }} <span class="opacity-75">({{ $item['count'] }})</span></a>
    @endforeach
</div>

@if ($deliveries->isEmpty())
    <x-empty-state icon="bi-truck" title="No deliveries here"
                   :text="$q ? 'Nothing matches your search.' : 'Deliveries appear here once vendors mark orders ready for pickup.'" />
@else
    <div class="be-card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Order</th>
                        <th scope="col">Pick up from</th>
                        <th scope="col">Deliver to</th>
                        <th scope="col">Rider</th>
                        <th scope="col">Status</th>
                        <th scope="col">Since</th>
                        <th scope="col"><span class="visually-hidden">Manage</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($deliveries as $delivery)
                        @php
                            $order = $delivery->order;
                            $state = $delivery->delivery_status;
                            $since = match ($state) {
                                \App\Enums\DeliveryStatus::ReadyForPickup => $delivery->created_at,
                                \App\Enums\DeliveryStatus::Accepted => $delivery->assigned_at ?? $delivery->updated_at,
                                \App\Enums\DeliveryStatus::Delivered => $delivery->delivered_at ?? $delivery->updated_at,
                                default => $delivery->updated_at,
                            };
                            $stuck = in_array($state, [\App\Enums\DeliveryStatus::ReadyForPickup, \App\Enums\DeliveryStatus::Accepted], true)
                                && $since && $since->lte(now()->subMinutes($stuckMinutes));
                        @endphp
                        <tr class="{{ $stuck ? 'table-warning' : '' }}">
                            <td class="fw-semibold text-nowrap">
                                <a href="{{ route('admin.orders.show', $order->id) }}" class="text-dark">{{ $order->order_number }}</a>
                            </td>
                            <td>{{ $order->vendorProfile?->business_name ?? '—' }}</td>
                            <td>{{ $order->deliveryZone?->zone_name ?? '—' }}</td>
                            <td>{{ $delivery->rider?->name ?? '—' }}</td>
                            <td>
                                <span class="be-badge {{ $state->badgeClass() }}">{{ $state->label() }}</span>
                                @if ($stuck) <span class="be-badge be-badge-warning ms-1">Stuck</span> @endif
                            </td>
                            <td class="text-nowrap small text-muted">{{ $since?->diffForHumans() }}</td>
                            <td class="text-end">
                                <a href="{{ route('admin.deliveries.show', $delivery->id) }}"
                                   class="btn btn-sm {{ $stuck ? 'btn-primary' : 'btn-outline-primary' }}">Manage</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="p-3 d-flex justify-content-center">
            {{ $deliveries->links() }}
        </div>
    </div>
@endif
@endsection