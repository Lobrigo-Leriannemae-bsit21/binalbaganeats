@extends('layouts.admin')

@section('title', 'Order report')

@section('content')
@php
    $peso = fn (int $cents) => '₱'.number_format($cents / 100, 2);
    $pct = fn (?float $value) => $value === null ? '—' : rtrim(rtrim(number_format($value, 1), '0'), '.').'%';
    $plural = fn (int $n) => \Illuminate\Support\Str::plural('order', $n);
    $methodTotal = $report['cash_orders'] + $report['gcash_orders'];

    $cards = [
        ['Orders placed', number_format($report['placed']), 'bi-receipt', number_format($report['in_progress']).' still in progress'],
        ['Delivered', number_format($report['delivered']), 'bi-bag-check', 'Reached the customer'],
        ['Completion rate', $pct($report['completion']), 'bi-check2-circle', 'of '.number_format($report['closed']).' closed '.$plural($report['closed'])],
        ['Cancelled or declined', $pct($report['cancel_rate']), 'bi-x-circle', number_format($report['cancelled'] + $report['declined']).' '.$plural($report['cancelled'] + $report['declined'])],
    ];
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">Order report</h1>
        <p class="text-muted mb-0">Every order customers <strong>placed</strong> in the selected dates, and what happened to it.</p>
    </div>

    @if ($report['placed'] > 0)
        <a href="{{ route('admin.reports.export', ['report' => 'orders', 'range' => 'custom', 'from' => $range->start->toDateString(), 'to' => $range->end->toDateString()]) }}"
           class="btn btn-outline-primary"><i class="bi bi-download me-1"></i> Download CSV</a>
    @endif
</div>

<x-report-filter :range="$range" action="admin.reports.orders" />

@if ($report['placed'] === 0)
    <x-empty-state icon="bi-clipboard-data" title="No orders in this period"
                   text="No customer placed an order in the selected dates. Try another range." />
@else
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
        <div class="col-lg-7">
            <div class="be-card p-4 h-100">
                <h2 class="h5 mb-3">Orders by status</h2>

                @foreach ($report['statuses'] as $row)
                    @php
                        $tone = match (true) {
                            $row['status'] === \App\Enums\OrderStatus::Delivered => 'success',
                            in_array($row['status'], [\App\Enums\OrderStatus::Declined, \App\Enums\OrderStatus::Cancelled], true) => 'danger',
                            default => 'accent',
                        };
                    @endphp
                    <x-hbar :label="$row['status']->label()" :percent="$row['percent']" :tone="$tone"
                            :value="number_format($row['count']).' · '.$pct($row['percent'])" />
                @endforeach

                <p class="small text-muted mt-3 mb-0">
                    Completion and cancellation rates count only <em>closed</em> orders (delivered, declined or cancelled), so orders still in progress don’t lower them.
                </p>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="be-card p-4 h-100">
                <h2 class="h5 mb-3">How customers pay</h2>

                @if ($methodTotal === 0)
                    <p class="text-muted mb-0">No payment information for these orders.</p>
                @else
                    <x-hbar label="Cash on Delivery" :percent="$report['cash_orders'] / $methodTotal * 100"
                            :value="number_format($report['cash_orders']).' · '.$pct(round($report['cash_orders'] / $methodTotal * 100, 1))" />
                    <x-hbar label="GCash" :percent="$report['gcash_orders'] / $methodTotal * 100"
                            :value="number_format($report['gcash_orders']).' · '.$pct(round($report['gcash_orders'] / $methodTotal * 100, 1))" />
                @endif

                <h2 class="h5 mt-4 mb-3">Busiest hours</h2>

                @forelse ($report['busiest_hours'] as $hour)
                    <x-hbar :label="$hour['label']" :percent="$hour['percent']" :value="number_format($hour['count']).' '.$plural($hour['count'])" />
                @empty
                    <p class="text-muted mb-0">Not enough orders yet.</p>
                @endforelse
            </div>
        </div>
    </div>

    <div class="be-card p-4 mb-4">
        <h2 class="h5 mb-1">Busiest days of the week</h2>
        <p class="small text-muted mb-3">Orders placed on each day of the week in this period</p>

        <div class="be-bars" role="img" aria-label="Orders placed on each day of the week">
            @foreach ($report['weekdays'] as $day)
                <div class="be-bar" title="{{ $day['label'] }}: {{ $day['count'] }} {{ $plural($day['count']) }}">
                    <span class="be-bar-value">{{ $day['count'] > 0 ? $day['count'] : '' }}</span>
                    <div class="be-bar-track"><div class="be-bar-fill" style="height: {{ $day['percent'] }}%"></div></div>
                    <span class="be-bar-label">{{ $day['label'] }}</span>
                </div>
            @endforeach
        </div>
    </div>
@endif

{{-- Buy-for-Me --}}
<div class="be-card p-4">
    <h2 class="h5 mb-1"><i class="bi bi-bag-heart me-2"></i>Buy-for-Me requests</h2>
    <p class="small text-muted mb-3">Requests <strong>made</strong> in the selected dates.</p>

    @if ($bfm['total'] === 0)
        <p class="text-muted mb-0">No Buy-for-Me requests were made in this period.</p>
    @else
        <div class="row g-3">
            @foreach ([
                ['Requests made', number_format($bfm['total']), $bfm['open'].' still open'],
                ['In progress', number_format($bfm['in_progress']), 'Accepted, paid or on the way'],
                ['Delivered', number_format($bfm['delivered']), $bfm['completion'] >= 0 ? $bfm['completion'].'% of finished requests' : ''],
                ['Cancelled', number_format($bfm['cancelled']), ''],
                ['Delivery fees (delivered)', $peso($bfm['fees']), 'Paid out to riders'],
                ['Items bought (delivered)', $peso($bfm['items']), 'Actual cost of the items'],
            ] as [$label, $value, $hint])
                <div class="col-6 col-lg-4 col-xl-2">
                    <p class="text-muted small text-uppercase mb-1">{{ $label }}</p>
                    <p class="h4 fw-bold mb-0">{{ $value }}</p>
                    <p class="small text-muted mb-0">{{ $hint }}</p>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection