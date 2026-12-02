@extends('layouts.admin')

@section('title', 'User report')

@section('content')
@php
    $peso = fn (int $cents) => '₱'.number_format($cents / 100, 2);
    $signupTotal = array_sum(array_column($data['signups'], 'count'));
    $dense = count($data['signups']) > 14;

    $cards = [
        ['New customers', $data['new_customers'], 'bi-person-heart', 'Joined in this period'],
        ['New vendors', $data['new_vendors'], 'bi-shop', 'Applied in this period'],
        ['New riders', $data['new_riders'], 'bi-bicycle', 'Applied in this period'],
        ['Customers who ordered', $data['active_customers'], 'bi-bag-check', 'Placed at least one order'],
    ];
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">User report</h1>
        <p class="text-muted mb-0">Who joined, who is ordering and who is delivering.</p>
    </div>

    @if ($signupTotal > 0)
        <a href="{{ route('admin.reports.export', ['report' => 'users', 'range' => 'custom', 'from' => $range->start->toDateString(), 'to' => $range->end->toDateString()]) }}"
           class="btn btn-outline-primary"><i class="bi bi-download me-1"></i> Download CSV</a>
    @endif
</div>

<x-report-filter :range="$range" action="admin.reports.users" />

<div class="row g-3 mb-4">
    @foreach ($cards as [$label, $value, $icon, $hint])
        <div class="col-6 col-xl-3">
            <div class="be-card be-stat h-100">
                <div class="d-flex align-items-start justify-content-between gap-2">
                    <div>
                        <p class="text-muted small text-uppercase mb-1">{{ $label }}</p>
                        <p class="be-stat-value mb-1">{{ number_format($value) }}</p>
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
                    <h2 class="h5 mb-0">New accounts</h2>
                    <p class="small text-muted mb-0">Customers, vendors and riders, per {{ $range->bucket === 'day' ? 'day' : 'month' }}</p>
                </div>
                <span class="fw-bold be-price">{{ number_format($signupTotal) }}</span>
            </div>

            @if ($signupTotal === 0)
                <x-empty-state icon="bi-person-plus" title="No new accounts" text="Nobody joined in the selected dates." />
            @else
                <div class="be-bars {{ $dense ? 'dense' : '' }}" role="img" aria-label="New accounts for each {{ $range->bucket === 'day' ? 'day' : 'month' }}">
                    @foreach ($data['signups'] as $bar)
                        <div class="be-bar" title="{{ $bar['full'] }}: {{ $bar['count'] }} new {{ \Illuminate\Support\Str::plural('account', $bar['count']) }}">
                            <span class="be-bar-value">{{ $bar['count'] > 0 ? $bar['count'] : '' }}</span>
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
                <h2 class="h5 mb-1">All accounts</h2>
                <p class="small text-muted mb-0">Every account on the platform, whatever the dates.</p>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Role</th>
                            <th scope="col" class="text-end">Active</th>
                            <th scope="col" class="text-end">Pending</th>
                            <th scope="col" class="text-end">Rejected / suspended</th>
                            <th scope="col" class="text-end">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($data['accounts'] as $row)
                            <tr>
                                <td class="fw-semibold">{{ $row['label'] }}</td>
                                <td class="text-end">{{ number_format($row['approved']) }}</td>
                                <td class="text-end">{{ number_format($row['pending']) }}</td>
                                <td class="text-end">{{ number_format($row['rejected']) }}</td>
                                <td class="text-end fw-semibold">{{ number_format($row['total']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-xl-6">
        <div class="be-card h-100">
            <div class="p-4 pb-2">
                <h2 class="h5 mb-1">Top customers</h2>
                <p class="small text-muted mb-0">Most orders placed in this period (and what they spent on delivered ones).</p>
            </div>

            @if ($data['top_customers'] === [])
                <div class="p-4"><p class="text-muted mb-0">No orders in this period.</p></div>
            @else
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr><th scope="col">Customer</th><th scope="col" class="text-end">Orders</th><th scope="col" class="text-end">Spent (delivered)</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($data['top_customers'] as $row)
                                <tr>
                                    <td><a href="{{ route('admin.users.show', $row['id']) }}" class="text-dark fw-semibold">{{ $row['name'] }}</a></td>
                                    <td class="text-end">{{ number_format($row['orders']) }}</td>
                                    <td class="text-end">{{ $peso($row['spent']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <div class="col-xl-6">
        <div class="be-card h-100">
            <div class="p-4 pb-2">
                <h2 class="h5 mb-1">Top riders</h2>
                <p class="small text-muted mb-0">Most jobs completed in this period (food deliveries and Buy-for-Me).</p>
            </div>

            @if ($data['top_riders'] === [])
                <div class="p-4"><p class="text-muted mb-0">No deliveries were completed in this period.</p></div>
            @else
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr><th scope="col">Rider</th><th scope="col" class="text-end">Food</th><th scope="col" class="text-end">Buy-for-Me</th><th scope="col" class="text-end">Total</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($data['top_riders'] as $row)
                                <tr>
                                    <td><a href="{{ route('admin.users.show', $row['id']) }}" class="text-dark fw-semibold">{{ $row['name'] }}</a></td>
                                    <td class="text-end">{{ number_format($row['food']) }}</td>
                                    <td class="text-end">{{ number_format($row['requests']) }}</td>
                                    <td class="text-end fw-semibold">{{ number_format($row['food'] + $row['requests']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection