@extends('layouts.admin')

@section('title', 'Dashboard')

@section('content')
@php
    $s = $summary;
    $peso = fn (int $cents) => '₱'.number_format($cents / 100, 2);
    $n = fn (int $value) => number_format($value);
    $first = \Illuminate\Support\Str::before(auth()->user()->name, ' ');

    $cards = [
        ['Total orders', $n($s['orders_total']), 'bi-receipt', $n($s['orders_in_progress']).' in progress'],
        ['Total users', $n($s['users_total']), 'bi-people', 'Customers, vendors and riders'],
        ['Total sales', $peso($s['sales_cents']), 'bi-cash-stack', '+ '.$peso($s['fees_cents']).' delivery fees'],
        ['Pending orders', $n($s['orders_pending']), 'bi-hourglass-split', 'Waiting for a vendor'],
        ['Customers', $n($s['customers']), 'bi-person-heart', 'Registered customers'],
        ['Vendors', $n($s['vendors']), 'bi-shop', $n($s['vendors_pending']).' awaiting approval'],
        ['Riders', $n($s['riders']), 'bi-bicycle', $n($s['riders_pending']).' awaiting approval'],
        ['Completed orders', $n($s['orders_completed']), 'bi-bag-check', $n($s['orders_closed']).' cancelled or declined'],
    ];

    $attention = [
        ['Vendor applications', $s['vendors_pending'], 'bi-shop', route('admin.vendors.index', ['status' => 'pending'])],
        ['Rider applications', $s['riders_pending'], 'bi-bicycle', route('admin.riders.index', ['status' => 'pending'])],
        ['Rider documents under review', $s['documents_pending'], 'bi-file-earmark-check', route('admin.riders.index', ['docs' => 'pending'])],
        ['Refunds to return', $extra['refunds'], 'bi-cash-coin', route('admin.payments.index', ['view' => 'refunds'])],
        ['Buy-for-Me advances to settle', $extra['advances'], 'bi-arrow-counterclockwise', route('admin.buyforme.index', ['tab' => 'refunds'])],
        ['Deliveries waiting over '.$extra['stuckMinutes'].' min', $extra['stuck'], 'bi-truck', route('admin.deliveries.index', ['tab' => 'waiting'])],
    ];
@endphp

<div class="mb-4">
    <h1 class="h3 mb-1">Welcome, {{ $first }}!</h1>
    <p class="text-muted mb-0">Here’s how the platform is doing.</p>
</div>

{{-- Stat cards --}}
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
    {{-- Orders overview --}}
    <div class="col-lg-8">
        <div class="be-card p-4 h-100">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                <div>
                    <h2 class="h5 mb-0">Orders overview</h2>
                    <p class="small text-muted mb-0">Orders placed &middot; {{ $series['title'] }}</p>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="fw-bold be-price me-2">{{ $n($series['total']) }} {{ \Illuminate\Support\Str::plural('order', $series['total']) }}</span>
                    <a href="{{ route('admin.dashboard', ['period' => 'week']) }}"
                       class="be-cat-chip {{ $period === 'week' ? 'active' : '' }}">Last 7 days</a>
                    <a href="{{ route('admin.dashboard', ['period' => 'month']) }}"
                       class="be-cat-chip {{ $period === 'month' ? 'active' : '' }}">This month</a>
                </div>
            </div>

            @if ($series['total'] === 0)
                <x-empty-state icon="bi-bar-chart" title="No orders in this period"
                               text="Orders customers place will show here." />
            @else
                <div class="be-bars" role="img" aria-label="Orders placed during {{ strtolower($series['title']) }}">
                    @foreach ($series['bars'] as $bar)
                        <div class="be-bar" title="{{ $bar['full'] }}: {{ $bar['count'] }} {{ \Illuminate\Support\Str::plural('order', $bar['count']) }}">
                            <span class="be-bar-value">{{ $bar['count'] > 0 ? $bar['count'] : '' }}</span>
                            <div class="be-bar-track"><div class="be-bar-fill" style="height: {{ $bar['percent'] }}%"></div></div>
                            <span class="be-bar-label">{{ $bar['label'] }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    {{-- Needs attention --}}
    <div class="col-lg-4">
        <div class="be-card p-4 h-100">
            <h2 class="h5 mb-3">Needs attention</h2>

            @foreach ($attention as [$label, $count, $icon, $url])
                <a href="{{ $url }}" class="d-flex justify-content-between align-items-center gap-2 py-2 text-decoration-none text-dark {{ $loop->last ? '' : 'border-bottom' }}">
                    <span><i class="bi {{ $icon }} me-2 text-muted"></i>{{ $label }}</span>
                    <span class="be-badge {{ $count > 0 ? 'be-badge-warning' : 'be-badge-neutral' }}">{{ $n($count) }}</span>
                </a>
            @endforeach

            <p class="small text-muted mt-3 mb-0">Select a row to see what is waiting.</p>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    {{-- Delivery statistics --}}
    <div class="col-md-6">
        <div class="be-card p-4 h-100">
            <h2 class="h5 mb-3">Delivery statistics</h2>
            <div class="d-flex justify-content-between py-2 border-bottom">
                <span><i class="bi bi-hourglass-split me-2 text-muted"></i>Waiting for a rider</span><strong>{{ $n($s['deliveries_waiting']) }}</strong>
            </div>
            <div class="d-flex justify-content-between py-2 border-bottom">
                <span><i class="bi bi-bicycle me-2 text-muted"></i>On the road</span><strong>{{ $n($s['deliveries_active']) }}</strong>
            </div>
            <div class="d-flex justify-content-between py-2 border-bottom">
                <span><i class="bi bi-check2-circle me-2 text-muted"></i>Delivered</span><strong>{{ $n($s['deliveries_done']) }}</strong>
            </div>
            <div class="d-flex justify-content-between py-2">
                <span><i class="bi bi-person-badge me-2 text-muted"></i>Approved riders</span><strong>{{ $n($s['riders']) }}</strong>
            </div>
        </div>
    </div>

    {{-- Buy-for-Me --}}
    <div class="col-md-6">
        <div class="be-card p-4 h-100">
            <h2 class="h5 mb-3">Buy-for-Me requests</h2>
            <div class="d-flex justify-content-between py-2 border-bottom">
                <span><i class="bi bi-bag-heart me-2 text-muted"></i>Total requests</span><strong>{{ $n($s['requests_total']) }}</strong>
            </div>
            <div class="d-flex justify-content-between py-2 border-bottom">
                <span><i class="bi bi-hourglass-split me-2 text-muted"></i>Open (waiting for a rider)</span><strong>{{ $n($s['requests_open']) }}</strong>
            </div>
            <div class="d-flex justify-content-between py-2 border-bottom">
                <span><i class="bi bi-bicycle me-2 text-muted"></i>In progress</span><strong>{{ $n($s['requests_active']) }}</strong>
            </div>
            <div class="d-flex justify-content-between py-2">
                <span><i class="bi bi-check2-circle me-2 text-muted"></i>Delivered</span><strong>{{ $n($s['requests_done']) }}</strong>
            </div>
        </div>
    </div>
</div>

{{-- Recent orders --}}
<div class="be-card mb-4">
    <div class="p-3 border-bottom"><h2 class="h5 mb-0">Recent orders</h2></div>

    @if ($recentOrders->isEmpty())
        <div class="p-4">
            <x-empty-state icon="bi-bag" title="No orders yet" text="Orders placed on the platform will appear here." />
        </div>
    @else
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Order</th>
                        <th scope="col">Customer</th>
                        <th scope="col">Vendor</th>
                        <th scope="col" class="text-end">Items</th>
                        <th scope="col" class="text-end">Total</th>
                        <th scope="col">Status</th>
                        <th scope="col">Placed</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($recentOrders as $order)
                        <tr>
                            <td class="fw-semibold"><a href="{{ route('admin.orders.show', $order->id) }}" class="text-dark">{{ $order->order_number }}</a></td>
                            <td>{{ $order->customer?->name ?? '—' }}</td>
                            <td>{{ $order->vendorProfile?->business_name ?? '—' }}</td>
                            <td class="text-end">{{ (int) $order->items_sum_quantity }}</td>
                            <td class="text-end">₱{{ number_format((float) $order->total_amount, 2) }}</td>
                            <td><span class="be-badge {{ $order->order_status->badgeClass() }}">{{ $order->order_status->label() }}</span></td>
                            <td class="text-nowrap text-muted small">{{ $order->created_at->format('M j, g:i A') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

{{-- Recent applications --}}
<div class="be-card">
    <div class="p-3 border-bottom"><h2 class="h5 mb-0">Recent applications</h2></div>

    @if ($applications->isEmpty())
        <div class="p-4">
            <x-empty-state icon="bi-person-check" title="No applications waiting"
                           text="New vendor and rider applications will appear here." />
        </div>
    @else
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Applicant</th>
                        <th scope="col">Type</th>
                        <th scope="col">Details</th>
                        <th scope="col">Applied</th>
                        <th scope="col"><span class="visually-hidden">Review</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($applications as $applicant)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $applicant->name }}</div>
                                <div class="small text-muted">{{ $applicant->email }}</div>
                            </td>
                            <td><span class="be-badge be-badge-info">{{ $applicant->role->label() }}</span></td>
                            <td>
                                @if ($applicant->isVendor())
                                    {{ $applicant->vendorProfile?->business_name ?? '—' }}
                                @else
                                    {{ $applicant->rider_documents_count }} {{ \Illuminate\Support\Str::plural('document', $applicant->rider_documents_count) }} uploaded
                                @endif
                            </td>
                            <td class="text-nowrap text-muted small">{{ $applicant->created_at->format('M j, Y') }}</td>
                            <td class="text-end"><a href="{{ route('admin.users.show', $applicant->id) }}" class="btn btn-primary btn-sm">Review</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection