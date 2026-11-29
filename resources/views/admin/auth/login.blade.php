@extends('layouts.portal-auth')

@section('title', 'Administrator login')
@section('body_class', 'role-admin')

@section('content')
    <div class="text-center mb-4">
        <div class="d-flex justify-content-center mb-2">
            <x-logo :size="52" :tagline="false" :href="route('home')" />
        </div>
        <div class="be-portal-label">Administrator Portal</div>
        <p class="text-muted mb-0">Sign in to continue</p>
    </div>

    <form method="POST" action="{{ route('admin.login.store') }}" novalidate>
        @csrf

        <x-form.input name="email" label="Email address" type="email"
                      :required="true" autocomplete="email" autofocus />

        <x-form.input name="password" label="Password" type="password"
                      :required="true" autocomplete="current-password" />

        <div class="form-check mb-4">
            <input class="form-check-input" type="checkbox" name="remember" id="remember" value="1" @checked(old('remember'))>
            <label class="form-check-label" for="remember">Remember me</label>
        </div>

        <button type="submit" class="btn btn-primary w-100">Log in</button>
    </form>

    <p class="text-center small text-muted mt-4 mb-0">
        <a href="{{ route('home') }}"><i class="bi bi-arrow-left"></i> Back to BinalbaganEats</a>
    </p>
@endsection