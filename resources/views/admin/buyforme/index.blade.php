@extends('layouts.admin')

@section('title', 'Buy-for-Me')

@section('content')
@php
    $peso = fn ($amount) => '₱'.number_format((float) $amount, 2);
@endphp

<div class="mb-4">
    <h1 class="h3 mb-1">Buy-for-Me requests</h1>
    <p class="text-muted mb-0">Every request customers have made, from open to delivered.</p>
</div>

<form method="GET" action="{{ route('admin.buyforme.index') }}" role="search" class="be-card p-3 mb-3">
    <input type="hidden" name="tab" value="{{ $tab }}">

    <div class="row g-2 align-items-end">
        <div class="col-lg-9">
            <label for="q" class="form-label small fw-semibold mb-1">Search</label>
            <div class="input-group">
                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                <input type="search" id="q" name="q" value="{{ $q }}" maxlength="100" class="form-control"
                       placeholder="Request code, shop, customer or rider…">
            </div>
        </div>
        <div class="col-lg-3 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1">Search</button>
            @if ($q)
                <a href="{{ route('admin.buyforme.index', ['tab' => $tab]) }}" class="btn btn-outline-secondary">Clear</a>
            @endif
        </div>
    </div>
</form>

<div class="be-chip-row mb-4">
    @foreach ($tabs as $key => $item)
        <a href="{{ route('admin.buyforme.index', array_filter(['tab' => $key === 'all' ? null : $key, 'q' => $q])) }}"
           class="be-cat-chip {{ $tab === $key ? 'active' : '' }}">{{ $item['label'] }} <span class="opacity-75">({{ $item['count'] }})</span></a>
    @endforeach
</div>

@if ($tab === 'refunds' && $requests->isNotEmpty())
    <div class="alert alert-info">
        Customers sent these advances to the rider before the request was cancelled. The app cannot move money, so settle each one
        outside the app and mark it returned only after you have confirmed it.
    </div>
@endif

@if ($requests->isEmpty())
    <x-empty-state icon="bi-bag-heart" title="No requests found"
                   :text="$q ? 'Nothing matches your search.' : ($tab === 'refunds' ? 'Cancelled requests with a paid advance appear here until they are settled.' : 'Requests appear here as customers make them.')" />
@else
    <div class="be-card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Request</th>
                        <th scope="col">Shop</th>
                        <th scope="col">Customer</th>
                        <th scope="col">Rider</th>
                        <th scope="col">Barangay</th>
                        <th scope="col">Status</th>
                        <th scope="col">{{ $tab === 'refunds' ? 'Advance' : 'Payment' }}</th>
                        <th scope="col">Created</th>
                        <th scope="col"><span class="visually-hidden">Open</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($requests as $item)
                        <tr>
                            <td class="fw-semibold text-nowrap"><a href="{{ route('admin.buyforme.show', $item->id) }}" class="text-dark">{{ $item->request_code }}</a></td>
                            <td>{{ $item->establishment_name }}</td>
                            <td>{{ $item->customer?->name ?? '—' }}</td>
                            <td>{{ $item->rider?->name ?? '—' }}</td>
                            <td>{{ $item->deliveryZone?->zone_name ?? '—' }}</td>
                            <td><span class="be-badge {{ $item->request_status->badgeClass() }}">{{ $item->request_status->label() }}</span></td>
                            <td class="text-nowrap">
                                <div class="small">{{ $item->payment_method?->label() ?? 'GCash' }}</div>
                                @if ($tab === 'refunds')
                                    <div class="fw-semibold">{{ $peso($item->advance_amount) }}</div>
                                    <span class="be-badge {{ $item->settlement_status === \App\Enums\BuyForMeSettlement::PartiallyPaid ? 'be-badge-success' : 'be-badge-warning' }}"
                                          title="{{ $item->settlement_status === \App\Enums\BuyForMeSettlement::PartiallyPaid ? 'The rider confirmed receiving it.' : 'The rider never confirmed it. Check whether the money arrived.' }}">
                                        {{ $item->settlement_status === \App\Enums\BuyForMeSettlement::PartiallyPaid ? 'Confirmed' : 'Not confirmed' }}
                                    </span>
                                @else
                                    <span class="be-badge {{ $item->settlement_status->badgeClass() }}">{{ $item->settlement_status->label() }}</span>
                                @endif
                            </td>
                            <td class="text-nowrap text-muted small">{{ $item->created_at->format('M j, g:i A') }}</td>
                            <td class="text-end text-nowrap">
                                @if ($tab === 'refunds')
                                    <form method="POST" action="{{ route('admin.buyforme.refund', $item->id) }}" class="d-inline"
                                          data-confirm="Confirm that the advance of {{ $peso($item->advance_amount) }} was settled with {{ $item->customer?->name }}?">
                                        @csrf
                                        <button type="submit" class="btn btn-primary btn-sm">Mark returned</button>
                                    </form>
                                @endif
                                <a href="{{ route('admin.buyforme.show', $item->id) }}" class="btn btn-outline-primary btn-sm">View</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="p-3 d-flex justify-content-center">
            {{ $requests->links() }}
        </div>
    </div>
@endif
@endsection