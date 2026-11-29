@extends('layouts.vendor')

@section('title', 'Analytics')

@section('content')
@php
    $peso = fn (int $cents) => '₱'.number_format($cents / 100, 2);
    $pct = fn (float $value) => rtrim(rtrim(number_format($value, 1), '0'), '.').'%';
    $customers = $data['customers'];

    $cards = [
        ['Units sold', number_format($data['units']), 'bi-basket', 'From delivered orders'],
        ['Food sales', $peso($data['sales']), 'bi-cash-stack', 'From delivered orders'],
        ['New customers', number_format($customers['new']), 'bi-person-plus', 'First order with you in this period'],
        ['Returning customers', number_format($customers['returning']), 'bi-arrow-repeat', 'Ordered with you before'],
    ];
@endphp

<div class="mb-4">
    <h1 class="h3 mb-1">Analytics</h1>
    <p class="text-muted mb-0">What sells best and who your customers are.</p>
</div>

<x-report-filter :range="$range" action="vendor.reports.analytics" />

<div class="row g-3 mb-4">
    @foreach ($cards as [$label, $value, $icon, $hint])
        <div class="col-6 col-xl-3">
            <div class="be-card be-stat h-100">
                <div class="d-flex align-items-start justify-content-between gap-2">
                    <div>
                        <p class="text-muted small text-uppercase mb-1">{{ $label }}</p>
                        <p class="be-stat-value mb-1">{{ $value }}</p>
                        <p class="small text-muted mb-0">{{ $hint }}</p>
                    </div>
                    <span class="be-stat-icon"><i class="bi {{ $icon }}"></i></span>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="row g-4 mb-4">
    {{-- Best sellers --}}
    <div class="col-xl-7">
        <div class="be-card h-100">
            <div class="p-4 pb-2">
                <h2 class="h5 mb-1">Best-selling items</h2>
                <p class="small text-muted mb-0">Top 10 by units sold in delivered orders</p>
            </div>

            @if (count($data['top_items']) === 0)
                <div class="p-4">
                    <x-empty-state icon="bi-trophy" title="No sales in this period"
                                   text="Once orders are delivered, your best sellers appear here." />
                </div>
            @else
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">#</th>
                                <th scope="col">Item</th>
                                <th scope="col" class="text-end">Units</th>
                                <th scope="col" class="text-end">Sales</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($data['top_items'] as $index => $item)
                                <tr>
                                    <td class="text-muted">{{ $index + 1 }}</td>
                                    <td>
                                        <div class="fw-semibold">{{ $item['name'] }}</div>
                                        <div class="small text-muted">{{ $item['category'] }}</div>
                                        <div class="be-hbar-track mt-1" style="max-width: 220px;">
                                            <div class="be-hbar-fill" style="width: {{ (int) $item['percent'] }}%"></div>
                                        </div>
                                    </td>
                                    <td class="text-end fw-semibold">{{ number_format($item['units']) }}</td>
                                    <td class="text-end">{{ $peso($item['cents']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <div class="col-xl-5">
        {{-- Categories --}}
        <div class="be-card p-4 mb-4">
            <h2 class="h5 mb-1">Sales by category</h2>
            <p class="small text-muted mb-3">Categories are as they are on your menu today.</p>

            @forelse ($data['categories'] as $category)
                <x-hbar :label="$category['name']" :percent="$category['percent']"
                        :value="$peso($category['cents']).' · '.$pct($category['percent'])" />
            @empty
                <p class="text-muted mb-0">No sales in this period.</p>
            @endforelse
        </div>

        {{-- Customers --}}
        <div class="be-card p-4">
            <h2 class="h5 mb-1">New and returning customers</h2>
            <p class="small text-muted mb-3">Customers who ordered in this period (cancelled and declined orders are not counted).</p>

            @if ($customers['total'] === 0)
                <p class="text-muted mb-0">No customers ordered in this period.</p>
            @else
                <div class="be-split mb-3" role="img"
                     aria-label="{{ $customers['new'] }} new and {{ $customers['returning'] }} returning customers">
                    <span class="a" style="width: {{ $customers['new_percent'] }}%"></span>
                    <span class="b" style="width: {{ $customers['returning_percent'] }}%"></span>
                </div>

                <div class="be-legend">
                    <span><i class="a"></i>New: <strong>{{ number_format($customers['new']) }}</strong> ({{ $pct($customers['new_percent']) }})</span>
                    <span><i class="b"></i>Returning: <strong>{{ number_format($customers['returning']) }}</strong> ({{ $pct($customers['returning_percent']) }})</span>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection