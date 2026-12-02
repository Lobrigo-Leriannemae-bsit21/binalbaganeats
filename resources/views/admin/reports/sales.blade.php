@extends('layouts.admin')

@section('title', 'Sales report')

@section('content')
@php
    $peso = fn (int $cents) => '₱'.number_format($cents / 100, 2);
    $n = fn (int $value) => number_format($value);
    $chartTotal = array_sum(array_column($chart, 'cents'));
    $dense = count($chart) > 14;
    $topFood = $vendors === [] ? 0 : $vendors[0]['food'];

    $cards = [
        ['Food sales', $peso($summary['food']), 'bi-cash-stack', 'Vendors’ earnings from delivered orders'],
        ['Delivery fees', $peso($summary['fees']), 'bi-bicycle', 'Paid out to riders'],
        ['Suki Points discounts', $peso($summary['discounts']), 'bi-gift', 'Paid by BinalbaganEats'],
        ['Customers paid', $peso($summary['paid']), 'bi-wallet2', 'Food + delivery − discounts'],
        ['Delivered orders', $n($summary['orders']), 'bi-bag-check', $n($summary['gcash_orders']).' GCash · '.$n($summary['cod_orders']).' cash on delivery'],
        ['Average order', $peso($summary['average']), 'bi-graph-up', $n($summary['closed']).' cancelled or declined in this period'],
    ];
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">Sales report</h1>
        <p class="text-muted mb-0">Delivered orders, counted on the day they were delivered.</p>
    </div>

    @if ($summary['orders'] > 0)
        <a href="{{ route('admin.reports.export', ['report' => 'sales', 'range' => 'custom', 'from' => $range->start->toDateString(), 'to' => $range->end->toDateString()]) }}"
           class="btn btn-outline-primary"><i class="bi bi-download me-1"></i> Download CSV</a>
    @endif
</div>

<x-report-filter :range="$range" action="admin.reports.sales" />

<div class="alert alert-info">
    There is no platform fee in the system, so these figures are the vendors’ food sales, the delivery fees (paid out to riders)
    and the Suki Points discounts that BinalbaganEats pays.
</div>

<div class="row g-3 mb-4">
    @foreach ($cards as [$label, $value, $icon, $hint])
        <div class="col-6 col-xl-4">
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
    <div class="col-xl-7">
        <div class="be-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-start mb-3">
                <div>
                    <h2 class="h5 mb-0">Food sales over time</h2>
                    <p class="small text-muted mb-0">Per {{ $range->bucket === 'day' ? 'day' : 'month' }}</p>
                </div>
                <span class="fw-bold be-price">{{ $peso($chartTotal) }}</span>
            </div>

            @if ($chartTotal === 0)
                <x-empty-state icon="bi-bar-chart" title="No sales in this period"
                               text="Delivered orders in the selected dates will show here." />
            @else
                <div class="be-bars {{ $dense ? 'dense' : '' }}" role="img"
                     aria-label="Food sales for each {{ $range->bucket === 'day' ? 'day' : 'month' }} of the selected period">
                    @foreach ($chart as $bar)
                        <div class="be-bar" title="{{ $bar['full'] }}: {{ $peso($bar['cents']) }} from {{ $bar['orders'] }} {{ \Illuminate\Support\Str::plural('order', $bar['orders']) }}">
                            <span class="be-bar-value">{{ $bar['cents'] > 0 ? '₱'.number_format($bar['cents'] / 100) : '' }}</span>
                            <div class="be-bar-track"><div class="be-bar-fill" style="height: {{ $bar['percent'] }}%"></div></div>
                            <span class="be-bar-label">{{ $bar['label'] }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <div class="col-xl-5">
        <div class="be-card h-100">
            <div class="p-4 pb-2">
                <h2 class="h5 mb-1">How the money adds up</h2>
                <p class="small text-muted mb-0">Every delivered order in this period.</p>
            </div>

            <table class="table be-money mb-0">
                <tbody>
                    <tr><td>Food sales <small>(vendors)</small></td><td class="text-end">{{ $peso($summary['food']) }}</td></tr>
                    <tr><td>+ Delivery fees <small>(riders)</small></td><td class="text-end">{{ $peso($summary['fees']) }}</td></tr>
                    <tr><td>− Suki Points discounts <small>(paid by BinalbaganEats)</small></td><td class="text-end text-danger">−{{ $peso($summary['discounts']) }}</td></tr>
                    <tr class="total"><td>= Customers paid</td><td class="text-end">{{ $peso($summary['paid']) }}</td></tr>
                    <tr><td>Paid by GCash <small>({{ $n($summary['gcash_orders']) }} {{ \Illuminate\Support\Str::plural('order', $summary['gcash_orders']) }})</small></td><td class="text-end">{{ $peso($summary['gcash_paid']) }}</td></tr>
                    <tr><td>Paid in cash on delivery <small>({{ $n($summary['cod_orders']) }} {{ \Illuminate\Support\Str::plural('order', $summary['cod_orders']) }})</small></td><td class="text-end">{{ $peso($summary['cod_paid']) }}</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- Top vendors --}}
<div class="be-card p-4 mb-4">
    <h2 class="h5 mb-1">Sales by vendor</h2>
    <p class="small text-muted mb-3">The vendors with the most food sales in this period (top 10).</p>

    @forelse ($vendors as $row)
        @php $share = $summary['food'] > 0 ? round($row['food'] / $summary['food'] * 100, 1) : 0; @endphp
        <x-hbar :label="$row['name']" :percent="$topFood > 0 ? $row['food'] / $topFood * 100 : 0"
                :value="$peso($row['food']).' · '.$share.'% · '.$row['orders'].' '.\Illuminate\Support\Str::plural('order', $row['orders'])" />
    @empty
        <p class="text-muted mb-0">No vendor sales in this period.</p>
    @endforelse
</div>

{{-- Delivered orders --}}
<div class="be-card">
    <div class="p-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h2 class="h5 mb-0">Delivered orders</h2>
        <span class="small text-muted">{{ number_format($orders->total()) }} {{ \Illuminate\Support\Str::plural('order', $orders->total()) }}</span>
    </div>

    @if ($orders->isEmpty())
        <div class="p-4">
            <x-empty-state icon="bi-bag" title="No delivered orders" text="There are no delivered orders in these dates. Try another range." />
        </div>
    @else
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Order</th>
                        <th scope="col">Delivered</th>
                        <th scope="col">Customer</th>
                        <th scope="col">Vendor</th>
                        <th scope="col" class="text-end">Items</th>
                        <th scope="col" class="text-end">Food</th>
                        <th scope="col" class="text-end">Delivery fee</th>
                        <th scope="col" class="text-end">Suki discount</th>
                        <th scope="col" class="text-end">Customer paid</th>
                        <th scope="col">Payment</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($orders as $row)
                        <tr>
                            <td class="fw-semibold"><a href="{{ route('admin.orders.show', $row->id) }}" class="text-dark">{{ $row->order_number }}</a></td>
                            <td class="text-nowrap text-muted small">{{ \Carbon\Carbon::parse($row->delivered_at)->format('M j, g:i A') }}</td>
                            <td>{{ $row->customer_name }}</td>
                            <td>{{ $row->vendor_name ?? '—' }}</td>
                            <td class="text-end">{{ (int) $row->items_count }}</td>
                            <td class="text-end fw-semibold">₱{{ number_format((float) $row->subtotal, 2) }}</td>
                            <td class="text-end">₱{{ number_format((float) $row->delivery_fee, 2) }}</td>
                            <td class="text-end">{{ (float) $row->discount_amount > 0 ? '−₱'.number_format((float) $row->discount_amount, 2) : '—' }}</td>
                            <td class="text-end">₱{{ number_format((float) $row->total_amount, 2) }}</td>
                            <td class="text-nowrap">{{ \App\Enums\PaymentMethod::from($row->payment_method)->label() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="p-3 d-flex justify-content-center">{{ $orders->links() }}</div>
    @endif
</div>
@endsection