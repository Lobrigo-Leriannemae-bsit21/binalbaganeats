@extends('layouts.rider')

@section('title', 'Dashboard')

@section('content')
@php
    $first = \Illuminate\Support\Str::before($rider->name, ' ');
    $percent = min(100, (int) round($summary['active'] / $summary['limit'] * 100));
    $full = $summary['active'] >= $summary['limit'];

    $stats = [
        ['Assigned', $summary['assigned'], 'bi-clipboard-check', 'Accepted, not on the road yet'],
        ['On going', $summary['ongoing'], 'bi-bicycle', 'Picked up or on the way'],
        ['Completed', $summary['completed'], 'bi-check2-circle', $summary['completed_today'].' completed today'],
    ];
@endphp

<div class="mb-4">
    <h1 class="h3 mb-1">Good day, {{ $first }}!</h1>
    <p class="text-muted mb-0">Here’s your delivery overview.</p>
</div>

@if ($verification['state'] !== 'verified')
    <div class="alert {{ $verification['state'] === 'pending' ? 'alert-info' : ($verification['state'] === 'rejected' ? 'alert-danger' : 'alert-warning') }} d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-patch-check me-1"></i> {{ $verification['message'] }}</span>
        <a href="{{ route('rider.verification.show') }}" class="btn btn-sm btn-primary">
            {{ $verification['needs_attention'] ? 'Complete verification' : 'View status' }}
        </a>
    </div>
@endif

@if (blank($rider->gcash_number))
    <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-phone me-1"></i> Add your <strong>GCash number</strong> so you can accept Buy-for-Me requests.</span>
        <a href="{{ route('rider.profile') }}#gcash" class="btn btn-sm btn-primary">Add GCash details</a>
    </div>
@endif

{{-- Stat cards --}}
<div class="row g-3 mb-4">
    @foreach ($stats as [$label, $value, $icon, $hint])
        <div class="col-12 col-sm-4">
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
    {{-- Capacity --}}
    <div class="col-md-6">
        <div class="be-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h2 class="h5 mb-0">Your workload</h2>
                <span class="be-badge {{ $full ? 'be-badge-warning' : 'be-badge-success' }}">
                    {{ $summary['active'] }} of {{ $summary['limit'] }} active
                </span>
            </div>
            <div class="progress mb-2" role="progressbar" aria-label="Active deliveries"
                 aria-valuenow="{{ $summary['active'] }}" aria-valuemin="0" aria-valuemax="{{ $summary['limit'] }}">
                <div class="progress-bar" style="width: {{ $percent }}%"></div>
            </div>
            <p class="small text-muted mb-0">
                You can work on up to {{ $summary['limit'] }} deliveries and requests at the same time.
                @if ($full) Finish one to take another. @endif
            </p>
        </div>
    </div>

    {{-- Waiting --}}
    <div class="col-md-6">
        <div class="be-card p-4 h-100">
            <h2 class="h5 mb-3">Waiting in your barangays</h2>
            <div class="d-flex justify-content-between py-2 border-bottom">
                <span><i class="bi bi-bag me-2 text-muted"></i>Food orders ready for pickup</span>
                <strong>{{ $summary['open_food'] }}</strong>
            </div>
            <div class="d-flex justify-content-between py-2 border-bottom">
                <span><i class="bi bi-bag-heart me-2 text-muted"></i>Open Buy-for-Me requests</span>
                <strong>{{ $summary['open_requests'] }}</strong>
            </div>
            <p class="small text-muted mt-3 mb-3">
                Based on the {{ $summary['zone_count'] }} {{ \Illuminate\Support\Str::plural('barangay', $summary['zone_count']) }} you serve.
                <a href="{{ route('rider.profile') }}#barangays">Change</a>
            </p>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('rider.deliveries.index') }}" class="btn btn-primary btn-sm">
                    <i class="bi bi-bicycle me-1"></i> Deliveries
                </a>
                <a href="{{ route('rider.buyforme.index') }}" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-bag-heart me-1"></i> Buy-for-Me
                </a>
            </div>
        </div>
    </div>
</div>

{{-- Active jobs --}}
<div class="be-card">
    <div class="p-3 border-bottom">
        <h2 class="h5 mb-0">Your active jobs</h2>
    </div>

    @if ($jobs->isEmpty())
        <div class="p-4">
            <x-empty-state icon="bi-bicycle" title="No active jobs"
                           text="Deliveries and requests you accept will show here." />
        </div>
    @else
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Job</th>
                        <th scope="col">Pick up from</th>
                        <th scope="col">Deliver to</th>
                        <th scope="col">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($jobs as $job)
                        <tr>
                            <td>
                                <div class="fw-semibold"><a href="{{ $job['url'] }}" class="text-dark">{{ $job['code'] }}</a></div>
                                <div class="small text-muted"><i class="bi {{ $job['icon'] }}"></i> {{ $job['type'] }}</div>
                            </td>
                            <td>{{ $job['from'] }}</td>
                            <td>{{ $job['to'] }}</td>
                            <td><span class="be-badge {{ $job['badge'] }}">{{ $job['label'] }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection