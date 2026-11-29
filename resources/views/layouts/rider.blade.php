<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@hasSection('title')@yield('title') | @endif{{ config('app.name') }} Rider Portal</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo.png') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@1,500&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

    @vite(['resources/js/app.js'])
    @stack('styles')
</head>
<body class="role-rider">

@php
    $user = auth()->user();
    $riderCode = sprintf('RID-%03d', $user->id);
    $zoneCount = $user->serviceZones()->count();

    $pool = app(\App\Services\DeliveryPool::class);
    $waiting = $pool->count($user);
    $waitingRequests = $pool->requestCount($user);
    $unread = $user->notifications()->whereNull('read_at')->count();
    $needsAttention = app(\App\Services\RiderVerificationService::class)->summary($user)['needs_attention'];

    // [route, icon, label, active pattern, badge]
    $mainLinks = [
        ['rider.dashboard', 'bi-speedometer2', 'Dashboard', 'rider.dashboard', 0],
        ['rider.deliveries.index', 'bi-bicycle', 'Deliveries', 'rider.deliveries.*', $waiting],
        ['rider.buyforme.index', 'bi-bag-heart', 'Buy-for-Me', 'rider.buyforme.*', $waitingRequests],
        ['rider.history', 'bi-clock-history', 'History', 'rider.history', 0],
        ['rider.notifications.index', 'bi-bell', 'Notifications', 'rider.notifications.*', $unread],
    ];

    $accountLinks = [
        ['rider.verification.show', 'bi-patch-check', 'Verification', 'rider.verification.*', $needsAttention ? '!' : 0],
        ['rider.profile', 'bi-person', 'Profile', 'rider.profile*', 0],
        ['rider.password', 'bi-shield-lock', 'Change password', 'rider.password*', 0],
        ['rider.settings', 'bi-gear', 'Settings', 'rider.settings*', 0],
    ];
@endphp

<div class="be-shell">

    {{-- Sidebar (a slide-in menu on phones and tablets) --}}
    <div class="be-sidebar-col">
        <div class="offcanvas-lg offcanvas-start be-sidebar" tabindex="-1" id="riderSidebar" aria-labelledby="riderSidebarLabel">
            <div class="offcanvas-header d-lg-none">
                <span class="fw-semibold" id="riderSidebarLabel">Rider menu</span>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"
                        data-bs-target="#riderSidebar" aria-label="Close"></button>
            </div>

            <div class="offcanvas-body p-0">
                <div class="be-side-inner">
                    <div class="be-side-brand">
                        <x-logo :size="34" :tagline="false" :href="route('rider.dashboard')" />
                        <div class="be-side-role">Rider Portal</div>
                    </div>

                    <div class="be-side-store">
                        <div class="fw-semibold text-truncate w-100">{{ $user->name }}</div>
                        <span class="small text-white-50">{{ $riderCode }} &middot; {{ $zoneCount }} {{ \Illuminate\Support\Str::plural('barangay', $zoneCount) }}</span>
                    </div>

                    <nav class="be-side-nav" aria-label="Rider navigation">
                        @foreach ($mainLinks as [$routeName, $icon, $label, $pattern, $badge])
                            <a href="{{ route($routeName) }}"
                               class="be-side-link {{ request()->routeIs($pattern) ? 'active' : '' }}"
                               @if (request()->routeIs($pattern)) aria-current="page" @endif>
                                <i class="bi {{ $icon }}"></i> {{ $label }}
                                @if ($badge)
                                    <span class="be-side-badge">{{ is_int($badge) && $badge > 99 ? '99+' : $badge }}</span>
                                @endif
                            </a>
                        @endforeach

                        <div class="be-side-heading">Account</div>

                        @foreach ($accountLinks as [$routeName, $icon, $label, $pattern, $badge])
                            <a href="{{ route($routeName) }}"
                               class="be-side-link {{ request()->routeIs($pattern) ? 'active' : '' }}"
                               @if (request()->routeIs($pattern)) aria-current="page" @endif>
                                <i class="bi {{ $icon }}"></i> {{ $label }}
                                @if ($badge)
                                    <span class="be-side-badge">{{ $badge }}</span>
                                @endif
                            </a>
                        @endforeach

                        <form method="POST" action="{{ route('rider.logout') }}" class="mt-2">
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
                    data-bs-toggle="offcanvas" data-bs-target="#riderSidebar"
                    aria-controls="riderSidebar" aria-label="Open menu">
                <i class="bi bi-list fs-5"></i>
            </button>

            <div class="fw-semibold text-truncate me-auto">Rider Portal</div>

            <a href="{{ route('rider.notifications.index') }}" class="position-relative text-dark fs-5"
               aria-label="Notifications ({{ $unread }} unread)">
                <i class="bi bi-bell"></i>
                @if ($unread > 0)
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill be-cart-badge">
                        {{ $unread > 9 ? '9+' : $unread }}
                    </span>
                @endif
            </a>

            <div class="dropdown">
                <button class="btn btn-link text-decoration-none text-dark d-flex align-items-center gap-2 p-0"
                        type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <x-rider-avatar :user="$user" />
                    <span class="fw-semibold d-none d-sm-inline">{{ $user->name }}</span>
                    <i class="bi bi-chevron-down small"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="{{ route('rider.profile') }}">My profile</a></li>
                    <li><a class="dropdown-item" href="{{ route('rider.verification.show') }}">Verification</a></li>
                    <li><a class="dropdown-item" href="{{ route('rider.settings') }}">Settings</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <form method="POST" action="{{ route('rider.logout') }}">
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