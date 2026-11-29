@extends('layouts.vendor')

@section('title', 'Sales report')

@section('content')
@php
    $peso = fn (int $cents) => '₱'.number_format($cents / 100, 2);
    $chartTotal = array_sum(array_column($chart, 'cents'));
    $dense = count($chart) > 14;

    $cards = [
        ['Food sales', $peso($summary['food']), 'bi-cash-stack', 'From delivered orders'],
        ['Delivered orders', number_format($summary['orders']), 'bi-bag-check', $summary['gcash_orders'].' GCash · '.$summary['cod_orders'].' cash on delivery'],
        ['Average order', $peso($summary['average']), 'bi-graph-up', 'Food value per delivered order'],
        ['Cancelled or declined', number_format($summary['cancelled']), 'bi-x-circle', 'Closed in this period'],
    ];
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">Sales report</h1>
        <p class="text-muted mb-0">Food sales from delivered orders, by the day they were delivered.</p>
    </div>

    @if ($summary['orders'] > 0)
        <a href="{{ route('vendor.reports.sales.export', ['range' => 'custom', 'from' => $range->start->toDateString(), 'to' => $range->end->toDateString()]) }}"
           class="btn btn-outline-primary">
            <i class="bi bi-download me-1"></i> Download CSV
        </a>
    @endif
</div>

<x-report-filter :range="$range" action="vendor.reports.sales" />

{{-- Summary cards --}}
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
    {{-- Chart --}}
    <div class="col-xl-7">
        <div class="be-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-start mb-3">
                <div>
                    <h2 class="h5 mb-0">Sales over time</h2>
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

    {{-- Money to settle --}}
    <div class="col-xl-5">
        <div class="be-card h-100">
            <div class="p-4 pb-2">
                <h2 class="h5 mb-1">Money to settle</h2>
                <p class="small text-muted mb-0">For your information. How the money moves between you, the riders and BinalbaganEats.</p>
            </div>

            <table class="table be-money mb-0">
                <tbody>
                    <tr>
                        <td>GCash you received<br><small>{{ $summary['gcash_orders'] }} {{ \Illuminate\Support\Str::plural('order', $summary['gcash_orders']) }}, the customer’s full total</small></td>
                        <td class="text-end">{{ $peso($summary['gcash_received']) }}</td>
                    </tr>
                    <tr>
                        <td>− Delivery fees to pass on to riders<br><small>Included in the GCash amounts above</small></td>
                        <td class="text-end text-danger">−{{ $peso($summary['gcash_fees']) }}</td>
                    </tr>
                    <tr>
                        <td>+ Riders owe you (cash on delivery)<br><small>Cash collected {{ $peso($summary['cod_collected']) }}, minus the delivery fees riders keep</small></td>
                        <td class="text-end">{{ $peso($summary['cod_owed']) }}</td>
                    </tr>
                    <tr>
                        <td>+ BinalbaganEats owes you<br><small>Suki Points discounts customers used</small></td>
                        <td class="text-end">{{ $peso($summary['discounts']) }}</td>
                    </tr>
                    <tr class="total">
                        <td>= Your food sales</td>
                        <td class="text-end">{{ $peso($summary['food']) }}</td>
                    </tr>
                </tbody>
            </table>

            <p class="small text-muted p-4 pt-3 mb-0">Payments are settled outside the app. Delivery fees collected: {{ $peso($summary['delivery_fees']) }}.</p>
        </div>
    </div>
</div>

{{-- Delivered orders --}}
<div class="be-card">
    <div class="p-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h2 class="h5 mb-0">Delivered orders</h2>
        <span class="small text-muted">{{ number_format($orders->total()) }} {{ \Illuminate\Support\Str::plural('order', $orders->total()) }}</span>
    </div>

    @if ($orders->isEmpty())
        <div class="p-4">
            <x-empty-state icon="bi-bag" title="No delivered orders"
                           text="There are no delivered orders in these dates. Try another range." />
        </div>
    @else
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Order</th>
                        <th scope="col">Delivered</th>
                        <th scope="col">Customer</th>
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
                            <td class="fw-semibold">
                                <a href="{{ route('vendor.orders.show', $row->id) }}" class="text-dark">{{ $row->order_number }}</a>
                            </td>
                            <td class="text-nowrap text-muted small">{{ \Carbon\Carbon::parse($row->delivered_at)->format('M j, g:i A') }}</td>
                            <td>{{ \Illuminate\Support\Str::before($row->customer_name, ' ') }}</td>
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

        <div class="p-3 d-flex justify-content-center">
            {{ $orders->links() }}
        </div>
    @endif
</div>
@endsection