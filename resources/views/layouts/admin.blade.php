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

    // [route, icon, label, active pattern]
    $mainLinks = [
        ['admin.dashboard', 'bi-speedometer2', 'Dashboard', 'admin.dashboard'],
    ];

    $accountLinks = [
        ['admin.profile', 'bi-person', 'Profile', 'admin.profile*'],
        ['admin.password', 'bi-shield-lock', 'Change password', 'admin.password*'],
        ['admin.settings', 'bi-gear', 'Settings', 'admin.settings*'],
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
                        @foreach ($mainLinks as [$routeName, $icon, $label, $pattern])
                            <a href="{{ route($routeName) }}"
                               class="be-side-link {{ request()->routeIs($pattern) ? 'active' : '' }}"
                               @if (request()->routeIs($pattern)) aria-current="page" @endif>
                                <i class="bi {{ $icon }}"></i> {{ $label }}
                            </a>
                        @endforeach

                        <div class="be-side-heading">Account</div>

                        @foreach ($accountLinks as [$routeName, $icon, $label, $pattern])
                            <a href="{{ route($routeName) }}"
                               class="be-side-link {{ request()->routeIs($pattern) ? 'active' : '' }}"
                               @if (request()->routeIs($pattern)) aria-current="page" @endif>
                                <i class="bi {{ $icon }}"></i> {{ $label }}
                            </a>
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