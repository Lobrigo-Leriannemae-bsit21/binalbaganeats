@extends('layouts.admin')

@section('title', 'Vendor report')

@section('content')
@php
    $peso = fn (int $cents) => '₱'.number_format($cents / 100, 2);
    $pct = fn (?float $value) => $value === null ? '—' : rtrim(rtrim(number_format($value, 1), '0'), '.').'%';

    $cards = [
        ['Approved vendors', number_format($summary['vendors']), 'bi-shop', number_format($summary['active']).' had orders in this period'],
        ['Food sales', $peso($summary['food']), 'bi-cash-stack', 'From orders delivered in this period'],
        ['Average per active vendor', $peso($summary['average_per_active']), 'bi-graph-up', 'Food sales ÷ vendors with orders'],
        ['Top vendor', $summary['top_name'] ?? '—', 'bi-trophy', $summary['top_name'] ? $peso($summary['top_food']).' in food sales' : 'No sales yet'],
    ];
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">Vendor report</h1>
        <p class="text-muted mb-0">How each approved vendor is doing. “Received” and cancelled figures use orders <strong>placed</strong> in the dates; delivered orders and money use orders <strong>delivered</strong> in the dates.</p>
    </div>

    @if ($summary['vendors'] > 0)
        <a href="{{ route('admin.reports.export', ['report' => 'vendors', 'range' => 'custom', 'from' => $range->start->toDateString(), 'to' => $range->end->toDateString()]) }}"
           class="btn btn-outline-primary"><i class="bi bi-download me-1"></i> Download CSV</a>
    @endif
</div>

<x-report-filter :range="$range" action="admin.reports.vendors" />

<div class="row g-3 mb-4">
    @foreach ($cards as [$label, $value, $icon, $hint])
        <div class="col-6 col-xl-3">
            <div class="be-card be-stat h-100">
                <div class="d-flex align-items-start justify-content-between gap-2">
                    <div class="min-w-0">
                        <p class="text-muted small text-uppercase mb-1">{{ $label }}</p>
                        <p class="be-stat-value mb-1 text-break" style="font-size: 1.35rem;">{{ $value }}</p>
                        <p class="small text-muted mb-0">{{ $hint }}</p>
                    </div>
                    <span class="be-stat-icon"><i class="bi {{ $icon }}"></i></span>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="be-card">
    @if ($vendors->isEmpty())
        <div class="p-4">
            <x-empty-state icon="bi-shop" title="No approved vendors" text="Approved vendors appear here with their numbers." />
        </div>
    @else
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Vendor</th>
                        <th scope="col">Store</th>
                        <th scope="col" class="text-end">Menu</th>
                        <th scope="col" class="text-end">Received</th>
                        <th scope="col" class="text-end">Cancelled / declined</th>
                        <th scope="col" class="text-end">Delivered</th>
                        <th scope="col" class="text-end">Food sales</th>
                        <th scope="col" class="text-end">Suki discounts</th>
                        <th scope="col" class="text-end">Average order</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($vendors as $row)
                        <tr>
                            <td>
                                <a href="{{ route('admin.users.show', $row['id']) }}" class="fw-semibold text-dark">{{ $row['name'] }}</a>
                                <div class="small text-muted">{{ $row['owner'] }}</div>
                            </td>
                            <td><span class="be-badge {{ $row['open'] ? 'be-badge-success' : 'be-badge-danger' }}">{{ $row['open'] ? 'Open' : 'Closed' }}</span></td>
                            <td class="text-end text-nowrap">{{ $row['menu_available'] }} / {{ $row['menu_total'] }}</td>
                            <td class="text-end">{{ number_format($row['received']) }}</td>
                            <td class="text-end text-nowrap">{{ number_format($row['closed']) }} <span class="small text-muted">({{ $pct($row['cancel_rate']) }})</span></td>
                            <td class="text-end">{{ number_format($row['delivered']) }}</td>
                            <td class="text-end fw-semibold text-nowrap">{{ $peso($row['food']) }}</td>
                            <td class="text-end text-nowrap">{{ $row['discounts'] > 0 ? $peso($row['discounts']) : '—' }}</td>
                            <td class="text-end text-nowrap">{{ $row['delivered'] > 0 ? $peso($row['average']) : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="p-3 d-flex justify-content-center">{{ $vendors->links() }}</div>
    @endif
</div>
@endsection