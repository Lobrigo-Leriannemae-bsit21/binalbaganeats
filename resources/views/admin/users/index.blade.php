@extends('layouts.admin')

@section('title', $title)

@section('content')
@php
    $chips = [
        'all' => ['All', $counts['all']],
        'approved' => ['Active', $counts['approved']],
        'pending' => ['Pending approval', $counts['pending']],
        'rejected' => ['Rejected / suspended', $counts['rejected']],
    ];

    $keep = array_filter(['q' => $search, 'role' => $roleFilter]);
@endphp

<div class="mb-4">
    <h1 class="h3 mb-1">{{ $title }}</h1>
    <p class="text-muted mb-0">{{ $subtitle }}</p>
</div>

{{-- Search and filters --}}
<form method="GET" action="{{ route($listRoute) }}" role="search" class="be-card p-3 mb-3">
    @if ($status)<input type="hidden" name="status" value="{{ $status->value }}">@endif
    @if ($docs)<input type="hidden" name="docs" value="pending">@endif

    <div class="row g-2 align-items-end">
        <div class="{{ $kind === 'all' ? 'col-lg-6' : 'col-lg-9' }}">
            <label for="q" class="form-label small fw-semibold mb-1">Search</label>
            <div class="input-group">
                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                <input type="search" id="q" name="q" value="{{ $search }}" maxlength="100" class="form-control"
                       placeholder="Name, email, phone{{ in_array($kind, ['all', 'vendor'], true) ? ', store' : '' }}…">
            </div>
        </div>

        @if ($kind === 'all')
            <div class="col-sm-6 col-lg-3">
                <label for="role" class="form-label small fw-semibold mb-1">Role</label>
                <select id="role" name="role" class="form-select">
                    <option value="">All roles</option>
                    <option value="customer" @selected($roleFilter === 'customer')>Customers</option>
                    <option value="vendor" @selected($roleFilter === 'vendor')>Vendors</option>
                    <option value="rider" @selected($roleFilter === 'rider')>Riders</option>
                </select>
            </div>
        @endif

        <div class="col-lg-3 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1">Search</button>
            @if ($search || $roleFilter || $status || $docs)
                <a href="{{ route($listRoute) }}" class="btn btn-outline-secondary">Clear</a>
            @endif
        </div>
    </div>
</form>

<div class="be-chip-row mb-4">
    @foreach ($chips as $key => [$label, $count])
        @php $isActive = ! $docs && (($key === 'all' && ! $status) || $status?->value === $key); @endphp
        <a href="{{ route($listRoute, $key === 'all' ? $keep : $keep + ['status' => $key]) }}"
           class="be-cat-chip {{ $isActive ? 'active' : '' }}">{{ $label }} <span class="opacity-75">({{ $count }})</span></a>
    @endforeach

    @if ($kind === 'rider')
        <a href="{{ route($listRoute, $keep + ['docs' => 'pending']) }}"
           class="be-cat-chip {{ $docs ? 'active' : '' }}">Documents to review <span class="opacity-75">({{ $docsCount }})</span></a>
    @endif
</div>

@if ($users->isEmpty())
    @if ($search || $status || $roleFilter || $docs)
        <x-empty-state icon="bi-search" title="No accounts found" text="Try a different search or clear the filters.">
            <a href="{{ route($listRoute) }}" class="btn btn-primary">Show everyone</a>
        </x-empty-state>
    @else
        <x-empty-state icon="bi-people" title="No accounts yet" text="People will appear here as they join the platform." />
    @endif
@else
    <div class="be-card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Name</th>
                        <th scope="col">Contact</th>
                        @if ($kind === 'all')<th scope="col">Role</th>@endif
                        <th scope="col">{{ $kind === 'vendor' ? 'Store' : 'Activity' }}</th>
                        <th scope="col">Status</th>
                        <th scope="col">Joined</th>
                        <th scope="col"><span class="visually-hidden">Open</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $person)
                        @php
                            $activity = match ($person->role) {
                                \App\Enums\UserRole::Customer => $person->customer_orders_count.' '.\Illuminate\Support\Str::plural('order', $person->customer_orders_count),
                                \App\Enums\UserRole::Vendor => $person->vendor_orders_count.' '.\Illuminate\Support\Str::plural('order', $person->vendor_orders_count),
                                default => $person->deliveries_count.' '.\Illuminate\Support\Str::plural('delivery', $person->deliveries_count),
                            };
                        @endphp
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="be-avatar">{{ $person->initials }}</span>
                                    <div>
                                        <a href="{{ route('admin.users.show', $person->id) }}" class="fw-semibold text-dark text-decoration-none">{{ $person->name }}</a>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="small">{{ $person->email }}</div>
                                <div class="small text-muted">{{ $person->phone ?? '—' }}</div>
                            </td>
                            @if ($kind === 'all')
                                <td><span class="be-badge be-badge-info">{{ $person->role->label() }}</span></td>
                            @endif
                            <td>
                                @if ($kind === 'vendor')
                                    <div class="fw-semibold">{{ $person->vendorProfile?->business_name ?? '—' }}</div>
                                    <div class="small text-muted">{{ $activity }}</div>
                                @else
                                    {{ $activity }}
                                @endif
                            </td>
                            <td><span class="be-badge {{ $person->status->badgeClass() }}">{{ $person->status->adminLabel() }}</span></td>
                            <td class="text-nowrap text-muted small">{{ $person->created_at->format('M j, Y') }}</td>
                            <td class="text-end">
                                <a href="{{ route('admin.users.show', $person->id) }}"
                                   class="btn btn-sm {{ $person->status === \App\Enums\UserStatus::Pending ? 'btn-primary' : 'btn-outline-primary' }}">
                                    {{ $person->status === \App\Enums\UserStatus::Pending ? 'Review' : 'View' }}
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="p-3 d-flex justify-content-center">
            {{ $users->links() }}
        </div>
    </div>
@endif
@endsection