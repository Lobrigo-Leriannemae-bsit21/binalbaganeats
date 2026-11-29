@extends('layouts.vendor')

@section('title', 'Settings')

@section('content')
<h1 class="h3 mb-1">Settings</h1>
<p class="text-muted mb-4">Your account and store settings.</p>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="be-card p-4 h-100">
            <h2 class="h5 mb-3">Account overview</h2>
            <ul class="list-unstyled mb-0">
                <li class="d-flex justify-content-between py-2 border-bottom"><span>Owner</span><strong>{{ $user->name }}</strong></li>
                <li class="d-flex justify-content-between py-2 border-bottom"><span>Email</span><strong class="text-break text-end">{{ $user->email }}</strong></li>
                <li class="d-flex justify-content-between py-2 border-bottom"><span>Account type</span><strong>{{ $user->role->label() }}</strong></li>
                <li class="d-flex justify-content-between py-2 border-bottom">
                    <span>Status</span>
                    <span class="be-badge {{ $user->status->badgeClass() }}">{{ $user->status->label() }}</span>
                </li>
                <li class="d-flex justify-content-between py-2"><span>Member since</span><strong>{{ $user->created_at->format('F j, Y') }}</strong></li>
            </ul>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="be-card p-4 h-100">
            <h2 class="h5 mb-3">Store settings</h2>
            <ul class="list-unstyled mb-3">
                <li class="d-flex justify-content-between py-2 border-bottom">
                    <span>Store</span>
                    <span class="be-badge {{ $store->is_available ? 'be-badge-success' : 'be-badge-danger' }}">{{ $store->is_available ? 'Open' : 'Closed' }}</span>
                </li>
                <li class="d-flex justify-content-between py-2">
                    <span>GCash payments</span>
                    <strong>{{ $store->gcash_number ? 'On' : 'Off (Cash on Delivery only)' }}</strong>
                </li>
            </ul>
            <a href="{{ route('vendor.store.edit') }}" class="btn btn-outline-primary">Manage store settings</a>
        </div>
    </div>
</div>
@endsection