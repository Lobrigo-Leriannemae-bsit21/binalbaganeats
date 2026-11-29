@extends('layouts.admin')

@section('title', 'Profile')

@section('content')
<h1 class="h3 mb-1">Administrator profile</h1>
<p class="text-muted mb-4">Your personal details.</p>

<div class="row">
    <div class="col-lg-8 col-xl-6">
        <div class="be-card p-4 mb-4 d-flex align-items-center gap-3">
            <span class="be-avatar be-avatar-lg">{{ $user->initials }}</span>
            <div>
                <div class="h5 mb-0">{{ $user->name }}</div>
                <div class="text-muted small">{{ $user->email }}</div>
                <span class="be-badge be-badge-info mt-1">{{ $user->role->label() }}</span>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.profile.update') }}" class="be-card p-4 mb-4" novalidate>
            @csrf
            @method('PUT')

            <h2 class="h5 mb-3">Personal information</h2>

            <x-form.input name="name" label="Full name" :value="$user->name" :required="true" autocomplete="name" />

            <div class="mb-3">
                <label for="email_display" class="form-label fw-semibold">Email address</label>
                <input type="email" id="email_display" class="form-control" value="{{ $user->email }}" readonly>
                <div class="form-text">Your email is your login and cannot be changed here.</div>
            </div>

            <x-form.input name="phone" label="Mobile number" type="tel" :value="$user->phone" :required="true"
                          autocomplete="tel" placeholder="09171234567" />

            <button type="submit" class="btn btn-primary">Save changes</button>
        </form>

        <div class="be-card p-4">
            <h2 class="h5 mb-3">Shortcuts</h2>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('admin.password') }}" class="btn btn-outline-primary"><i class="bi bi-shield-lock me-1"></i> Change password</a>
                <a href="{{ route('admin.settings') }}" class="btn btn-outline-primary"><i class="bi bi-gear me-1"></i> Account settings</a>
            </div>
        </div>
    </div>
</div>
@endsection