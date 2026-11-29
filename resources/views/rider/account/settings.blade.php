@extends('layouts.rider')

@section('title', 'Settings')

@section('content')
<h1 class="h3 mb-1">Settings</h1>
<p class="text-muted mb-4">Your account and delivery settings.</p>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="be-card p-4 h-100">
            <h2 class="h5 mb-3">Account overview</h2>
            <ul class="list-unstyled mb-0">
                <li class="d-flex justify-content-between py-2 border-bottom"><span>Name</span><strong>{{ $rider->name }}</strong></li>
                <li class="d-flex justify-content-between py-2 border-bottom"><span>Rider ID</span><strong>{{ sprintf('RID-%03d', $rider->id) }}</strong></li>
                <li class="d-flex justify-content-between py-2 border-bottom"><span>Email</span><strong class="text-break text-end">{{ $rider->email }}</strong></li>
                <li class="d-flex justify-content-between py-2 border-bottom"><span>Account type</span><strong>{{ $rider->role->label() }}</strong></li>
                <li class="d-flex justify-content-between py-2 border-bottom">
                    <span>Status</span>
                    <span class="be-badge {{ $rider->status->badgeClass() }}">{{ $rider->status->label() }}</span>
                </li>
                <li class="d-flex justify-content-between py-2"><span>Member since</span><strong>{{ $rider->created_at->format('F j, Y') }}</strong></li>
            </ul>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="be-card p-4 h-100">
            <h2 class="h5 mb-3">Delivery settings</h2>
            <ul class="list-unstyled mb-3">
                <li class="d-flex justify-content-between py-2 border-bottom">
                    <span>Work at the same time</span><strong>Up to {{ $limit }}</strong>
                </li>
                <li class="d-flex justify-content-between py-2 border-bottom">
                    <span>GCash account</span>
                    <strong>{{ $rider->gcash_number ? 'Set' : 'Not set' }}</strong>
                </li>
                <li class="py-2">
                    <span class="d-block mb-2">Barangays I serve ({{ $zoneNames->count() }})</span>
                    @forelse ($zoneNames as $name)
                        <span class="be-badge be-badge-neutral me-1 mb-1">{{ $name }}</span>
                    @empty
                        <span class="text-muted small">None selected</span>
                    @endforelse
                </li>
            </ul>
            <a href="{{ route('rider.profile') }}" class="btn btn-outline-primary">Edit in my profile</a>
        </div>
    </div>
</div>
@endsection