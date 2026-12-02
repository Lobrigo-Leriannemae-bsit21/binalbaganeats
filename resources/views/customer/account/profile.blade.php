@extends('layouts.app')

@section('title', 'My profile')

@section('content')
<div class="container py-4 py-lg-5">
    <h1 class="h3 mb-4">My account</h1>

    <div class="row g-4">
        <div class="col-lg-3"><x-account-nav /></div>

        <div class="col-lg-9">
            @if (blank($user->facebook_url))
                <div class="alert alert-warning alert-dismissible fade show" role="alert">
                    Add your Facebook name to your account before you make a Buy-for-Me request.
                    It helps riders and the BinalbaganEats team trust each other.
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            <div class="be-card p-4 mb-4 d-flex align-items-center gap-3">
                <span class="be-avatar be-avatar-lg">{{ $user->initials }}</span>
                <div>
                    <div class="h5 mb-0">{{ $user->name }}</div>
                    <div class="text-muted small">{{ $user->email }}</div>
                    <div class="small text-muted">Member since {{ $user->created_at->format('F Y') }}</div>
                </div>
            </div>

            <form method="POST" action="{{ route('account.profile.update') }}" class="be-card p-4" novalidate>
                @csrf
                @method('PUT')

                <h2 class="h5 mb-3">Personal information</h2>

                <x-form.input name="name" label="Full name" :value="$user->name" :required="true" autocomplete="name" />

                <div class="mb-3">
                    <label for="email_display" class="form-label fw-semibold">Email address</label>
                    <input type="email" id="email_display" class="form-control" value="{{ $user->email }}" readonly>
                    <div class="form-text">Your email is your login. To change it, please contact support.</div>
                </div>

                <x-form.input name="phone" label="Mobile number" type="tel" :value="$user->phone" :required="true"
                              autocomplete="tel" placeholder="09171234567"
                              help="Riders use this number to contact you about your delivery." />

                <x-form.input name="facebook_url" label="Facebook name"
                              :value="$user->facebook_url" :required="true"
                              autocomplete="name"
                              help="Enter the name shown on your Facebook profile." />

                <button type="submit" class="btn btn-primary">Save changes</button>
            </form>
        </div>
    </div>
</div>
@endsection