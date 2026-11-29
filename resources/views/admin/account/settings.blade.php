@extends('layouts.admin')

@section('title', 'Settings')

@section('content')
<h1 class="h3 mb-1">Settings</h1>
<p class="text-muted mb-4">Your administrator account.</p>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="be-card p-4 h-100">
            <h2 class="h5 mb-3">Account overview</h2>
            <ul class="list-unstyled mb-0">
                <li class="d-flex justify-content-between py-2 border-bottom"><span>Name</span><strong>{{ $user->name }}</strong></li>
                <li class="d-flex justify-content-between py-2 border-bottom"><span>Email</span><strong class="text-break text-end">{{ $user->email }}</strong></li>
                <li class="d-flex justify-content-between py-2 border-bottom"><span>Mobile</span><strong>{{ $user->phone ?? 'Not set' }}</strong></li>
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
            <h2 class="h5 mb-3">Manage your account</h2>
            <div class="d-grid gap-2">
                <a href="{{ route('admin.profile') }}" class="btn btn-outline-primary text-start"><i class="bi bi-person me-2"></i> Edit profile</a>
                <a href="{{ route('admin.password') }}" class="btn btn-outline-primary text-start"><i class="bi bi-shield-lock me-2"></i> Change password</a>
            </div>
        </div>
    </div>
</div>
@endsection