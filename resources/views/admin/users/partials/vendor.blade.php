@php
    $cards = [
        ['Orders received', number_format($stats['orders']), 'bi-receipt'],
        ['Open orders', number_format($stats['open']), 'bi-hourglass-split'],
        ['Delivered', number_format($stats['delivered']), 'bi-bag-check'],
        ['Food sales', $peso($stats['sales_cents']), 'bi-cash-stack'],
        ['Menu items', $stats['menu_available'].' of '.$stats['menu_total'].' available', 'bi-egg-fried'],
    ];
@endphp

<div class="row g-3 mb-4">
    @foreach ($cards as [$label, $value, $icon])
        <div class="col-6 col-md-4 col-xl">
            <div class="be-card be-stat h-100">
                <div class="d-flex align-items-start justify-content-between gap-2">
                    <div>
                        <p class="text-muted small text-uppercase mb-1">{{ $label }}</p>
                        <p class="be-stat-value mb-0" style="font-size: 1.3rem;">{{ $value }}</p>
                    </div>
                    <span class="be-stat-icon"><i class="bi {{ $icon }}"></i></span>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-7">
        <div class="be-card overflow-hidden h-100">
            @if ($profile)
                <div class="be-banner"><img src="{{ $profile->image_url }}" alt="{{ $profile->business_name }}"></div>
                <div class="p-4">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                        <h2 class="h5 mb-0">{{ $profile->business_name }}</h2>
                        <span class="be-badge {{ $profile->is_available ? 'be-badge-success' : 'be-badge-danger' }}">{{ $profile->is_available ? 'Open' : 'Closed' }}</span>
                    </div>
                    <p class="text-muted mb-3">{{ $profile->description ?: 'No description.' }}</p>
                    <ul class="list-unstyled small mb-0">
                        <li class="py-1"><i class="bi bi-geo-alt me-2"></i>{{ $profile->business_address }}</li>
                        <li class="py-1"><i class="bi bi-clock me-2"></i>About {{ $profile->estimated_prep_time }} minutes to prepare an order</li>
                        <li class="py-1"><i class="bi bi-phone me-2"></i>GCash: {{ $profile->gcash_number ? 'On ('.$profile->gcash_name.', '.$profile->gcash_number.')' : 'Off (Cash on Delivery only)' }}</li>
                        <li class="py-1"><i class="bi bi-patch-check me-2"></i>Approved by: {{ $profile->approver?->name ?? '—' }}</li>
                    </ul>
                </div>
            @else
                <div class="p-4"><x-empty-state icon="bi-shop" title="No store profile" text="This vendor has no store profile, so it cannot be approved." /></div>
            @endif
        </div>
    </div>

    <div class="col-lg-5">
        <div class="be-card p-4 h-100">
            <h2 class="h6 text-uppercase text-muted mb-3">Owner</h2>
            <ul class="list-unstyled mb-0">
                <li class="py-2 border-bottom"><div class="small text-muted">Name</div><div>{{ $target->name }}</div></li>
                <li class="py-2 border-bottom"><div class="small text-muted">Email</div><div class="text-break">{{ $target->email }}</div></li>
                <li class="py-2"><div class="small text-muted">Mobile</div><div>{{ $target->phone ?? '—' }}</div></li>
            </ul>
        </div>
    </div>
</div>

<div class="be-card">
    <div class="p-3 border-bottom"><h2 class="h6 text-uppercase text-muted mb-0">Recent orders</h2></div>

    @if ($recentOrders->isEmpty())
        <div class="p-4"><x-empty-state icon="bi-bag" title="No orders yet" text="This store has not received an order." /></div>
    @else
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Order</th>
                        <th scope="col">Customer</th>
                        <th scope="col" class="text-end">Food</th>
                        <th scope="col">Status</th>
                        <th scope="col">Placed</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($recentOrders as $order)
                        <tr>
                            <td class="fw-semibold">{{ $order->order_number }}</td>
                            <td>{{ $order->customer?->name ?? '—' }}</td>
                            <td class="text-end">₱{{ number_format((float) $order->subtotal, 2) }}</td>
                            <td><span class="be-badge {{ $order->order_status->badgeClass() }}">{{ $order->order_status->label() }}</span></td>
                            <td class="text-nowrap text-muted small">{{ $order->created_at->format('M j, g:i A') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>