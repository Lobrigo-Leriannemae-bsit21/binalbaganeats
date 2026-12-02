@php
    $cards = [
        ['Orders placed', number_format($stats['orders']), 'bi-receipt'],
        ['Delivered', number_format($stats['delivered']), 'bi-bag-check'],
        ['Total spent', $peso($stats['spent_cents']), 'bi-cash-stack'],
        ['Suki Points', number_format($stats['points']), 'bi-gift'],
        ['Buy-for-Me requests', number_format($stats['requests']), 'bi-bag-heart'],
    ];
@endphp

<div class="row g-3 mb-4">
    @foreach ($cards as [$label, $value, $icon])
        <div class="col-6 col-md-4 col-xl">
            <div class="be-card be-stat h-100">
                <div class="d-flex align-items-start justify-content-between gap-2">
                    <div>
                        <p class="text-muted small text-uppercase mb-1">{{ $label }}</p>
                        <p class="be-stat-value mb-0">{{ $value }}</p>
                    </div>
                    <span class="be-stat-icon"><i class="bi {{ $icon }}"></i></span>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="be-card p-4 h-100">
            <h2 class="h6 text-uppercase text-muted mb-3">Contact</h2>
            <ul class="list-unstyled mb-0">
                <li class="py-2 border-bottom"><div class="small text-muted">Email</div><div class="text-break">{{ $target->email }}</div></li>
                <li class="py-2 border-bottom"><div class="small text-muted">Mobile</div><div>{{ $target->phone ?? '—' }}</div></li>
                <li class="py-2 border-bottom"><div class="small text-muted">Address</div><div>{{ $target->address ?? '—' }}</div></li>
                <li class="py-2"><div class="small text-muted">Preferred barangay</div><div>{{ $target->preferred_delivery_area ?? '—' }}</div></li>
            </ul>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="be-card h-100">
            <div class="p-3 border-bottom"><h2 class="h6 text-uppercase text-muted mb-0">Recent orders</h2></div>

            @if ($recentOrders->isEmpty())
                <div class="p-4"><x-empty-state icon="bi-bag" title="No orders yet" text="This customer has not placed an order." /></div>
            @else
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Order</th>
                                <th scope="col">Vendor</th>
                                <th scope="col" class="text-end">Total</th>
                                <th scope="col">Status</th>
                                <th scope="col">Placed</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($recentOrders as $order)
                                <tr>
                                    <td class="fw-semibold">{{ $order->order_number }}</td>
                                    <td>{{ $order->vendorProfile?->business_name ?? '—' }}</td>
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
    </div>
</div>