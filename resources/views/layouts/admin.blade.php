<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">

    <title>@hasSection('title')@yield('title') | @endif{{ config('app.name') }} Administrator</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo.png') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@1,500&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

    @vite(['resources/js/app.js'])
    @stack('styles')
</head>
<body class="role-admin">

@php
    $user = auth()->user();

    $pending = fn (string $role) => \App\Models\User::query()
        ->where('role', $role)
        ->where('status', \App\Enums\UserStatus::Pending->value)
        ->count();

    $pendingVendors = $pending('vendor');
    $pendingRiders = $pending('rider');

    // Deliveries waiting too long for a rider, and refunds and advances that still have to be settled
    $stuckMinutes = max(1, (int) config('admin.stuck_after_minutes', 30));
    $stuckDeliveries = \App\Models\Delivery::query()
        ->where('delivery_status', \App\Enums\DeliveryStatus::ReadyForPickup->value)
        ->where('created_at', '<=', now()->subMinutes($stuckMinutes))
        ->count();
    $refundsDue = app(\App\Services\AdminOrderService::class)->refundsDue()->count();
    $advancesDue = app(\App\Services\AdminBuyForMeService::class)->refundsDue()->count();

    // A details page names the list it belongs to (customers, vendors or riders).
    $showNav = trim($__env->yieldContent('nav'));

    // [route, icon, label, active pattern, key, badge, badge hint]
    $groups = [
        [null, [
            ['admin.dashboard', 'bi-speedometer2', 'Dashboard', 'admin.dashboard', 'dashboard', 0, ''],
        ]],
        ['People', [
            ['admin.users.index', 'bi-people', 'All users', 'admin.users.index', 'users', 0, ''],
            ['admin.customers.index', 'bi-person-heart', 'Customers', 'admin.customers.index', 'customers', 0, ''],
            ['admin.vendors.index', 'bi-shop', 'Vendors', 'admin.vendors.index', 'vendors', $pendingVendors, 'awaiting approval'],
            ['admin.riders.index', 'bi-bicycle', 'Riders', 'admin.riders.index', 'riders', $pendingRiders, 'awaiting approval'],
        ]],
        ['Operations', [
            ['admin.orders.index', 'bi-receipt', 'Orders', 'admin.orders.*', 'orders', 0, ''],
            ['admin.deliveries.index', 'bi-truck', 'Deliveries', 'admin.deliveries.*', 'deliveries', $stuckDeliveries, 'waiting too long for a rider'],
            ['admin.buyforme.index', 'bi-bag-heart', 'Buy-for-Me', 'admin.buyforme.*', 'buyforme', $advancesDue, 'advances to settle'],
            ['admin.payments.index', 'bi-wallet2', 'Payments', 'admin.payments.*', 'payments', $refundsDue, 'refunds to return'],
        ]],
        ['Reports', [
            ['admin.reports.sales', 'bi-graph-up-arrow', 'Sales report', 'admin.reports.sales', 'reports-sales', 0, ''],
            ['admin.reports.orders', 'bi-clipboard-data', 'Order report', 'admin.reports.orders', 'reports-orders', 0, ''],
            ['admin.reports.users', 'bi-person-lines-fill', 'User report', 'admin.reports.users', 'reports-users', 0, ''],
            ['admin.reports.vendors', 'bi-shop-window', 'Vendor report', 'admin.reports.vendors', 'reports-vendors', 0, ''],
        ]],
        ['Configuration', [
            ['admin.zones.index', 'bi-geo-alt', 'Delivery zones', 'admin.zones.*', 'zones', 0, ''],
            ['admin.rules.edit', 'bi-sliders', 'Rules & limits', 'admin.rules.*', 'rules', 0, ''],
            ['admin.notifications.index', 'bi-megaphone', 'Notifications', 'admin.notifications.*', 'notifications', 0, ''],
            ['admin.system.edit', 'bi-toggles', 'System settings', 'admin.system.*', 'system', 0, ''],
        ]],
        ['Account', [
            ['admin.profile', 'bi-person', 'Profile', 'admin.profile*', 'profile', 0, ''],
            ['admin.password', 'bi-shield-lock', 'Change password', 'admin.password*', 'password', 0, ''],
            ['admin.settings', 'bi-gear', 'Settings', 'admin.settings*', 'settings', 0, ''],
        ]],
    ];
@endphp

<div class="be-shell">

    {{-- Sidebar (a slide-in menu on phones and tablets) --}}
    <div class="be-sidebar-col">
        <div class="offcanvas-lg offcanvas-start be-sidebar" tabindex="-1" id="adminSidebar" aria-labelledby="adminSidebarLabel">
            <div class="offcanvas-header d-lg-none">
                <span class="fw-semibold" id="adminSidebarLabel">Administrator menu</span>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"
                        data-bs-target="#adminSidebar" aria-label="Close"></button>
            </div>

            <div class="offcanvas-body p-0">
                <div class="be-side-inner">
                    <div class="be-side-brand">
                        <x-logo :size="34" :tagline="false" :href="route('admin.dashboard')" />
                        <div class="be-side-role">Administrator</div>
                    </div>

                    <div class="be-side-store">
                        <div class="fw-semibold text-truncate w-100">{{ $user->name }}</div>
                        <span class="small text-white-50 text-truncate w-100">{{ $user->email }}</span>
                    </div>

                    <nav class="be-side-nav" aria-label="Administrator navigation">
                        @foreach ($groups as [$heading, $links])
                            @if ($heading)
                                <div class="be-side-heading">{{ $heading }}</div>
                            @endif

                            @foreach ($links as [$routeName, $icon, $label, $pattern, $key, $badge, $hint])
                                @php $active = request()->routeIs($pattern) || ($showNav !== '' && $showNav === $key); @endphp
                                <a href="{{ route($routeName) }}"
                                   class="be-side-link {{ $active ? 'active' : '' }}"
                                   @if ($active) aria-current="page" @endif>
                                    <i class="bi {{ $icon }}"></i> {{ $label }}
                                    @if ($badge > 0)
                                        <span class="be-side-badge" title="{{ $badge }} {{ $hint }}">{{ $badge > 99 ? '99+' : $badge }}</span>
                                    @endif
                                </a>
                            @endforeach
                        @endforeach

                        <form method="POST" action="{{ route('admin.logout') }}" class="mt-2">
                            @csrf
                            <button type="submit" class="be-side-link">
                                <i class="bi bi-box-arrow-right"></i> Log out
                            </button>
                        </form>
                    </nav>
                </div>
            </div>
        </div>
    </div>

    {{-- Main area --}}
    <div class="be-main">
        <header class="be-topbar">
            <button class="btn btn-outline-secondary d-lg-none" type="button"
                    data-bs-toggle="offcanvas" data-bs-target="#adminSidebar"
                    aria-controls="adminSidebar" aria-label="Open menu">
                <i class="bi bi-list fs-5"></i>
            </button>

            <div class="fw-semibold text-truncate me-auto">Administrator Portal</div>

            <div class="dropdown">
                <button class="btn btn-link text-decoration-none text-dark d-flex align-items-center gap-2 p-0"
                        type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <span class="be-avatar">{{ $user->initials }}</span>
                    <span class="fw-semibold d-none d-sm-inline">{{ $user->name }}</span>
                    <i class="bi bi-chevron-down small"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="{{ route('admin.profile') }}">My profile</a></li>
                    <li><a class="dropdown-item" href="{{ route('admin.settings') }}">Settings</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <form method="POST" action="{{ route('admin.logout') }}">
                            @csrf
                            <button type="submit" class="dropdown-item text-danger">
                                <i class="bi bi-box-arrow-right me-1"></i> Log out
                            </button>
                        </form>
                    </li>
                </ul>
            </div>
        </header>

        <div class="be-content">
            <div class="be-content-inner">
                @foreach (['success' => 'success', 'error' => 'danger', 'status' => 'info'] as $key => $type)
                    @if (session($key))
                        <div class="alert alert-{{ $type }} alert-dismissible fade show" role="alert">
                            {{ session($key) }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    @endif
                @endforeach

                @yield('content')
            </div>
        </div>
    </div>
</div>

@stack('scripts')
</body>
</html>