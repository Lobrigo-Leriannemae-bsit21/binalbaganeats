@extends('layouts.admin')

@section('title', 'System settings')

@section('content')
<div class="mb-4">
    <h1 class="h3 mb-1">System settings</h1>
    <p class="text-muted mb-0">The site name and the switches for whole features.</p>
</div>

<div class="alert alert-info">
    A switch never deletes or changes anyone’s data, and work that has already started carries on.
    Saving needs your password, and every change is written to the log.
</div>

@if ($errors->any())
    <div class="alert alert-danger" role="alert">Please check the highlighted fields and try again.</div>
@endif

<form method="PUT" action="{{ route('admin.system.update') }}" hidden></form>

<form method="POST" action="{{ route('admin.system.update') }}" novalidate>
    @csrf
    @method('PUT')

    <section class="be-card mb-4">
        @foreach ($fields as $field)
            <div class="row g-3 px-4 py-3 {{ $loop->last ? '' : 'border-bottom' }}">
                <div class="col-lg-7">
                    <label for="{{ $field['field'] }}" class="fw-semibold"><i class="bi {{ $field['icon'] }} me-2"></i>{{ $field['label'] }}</label>
                    @if ($field['edited'])
                        <span class="be-badge be-badge-info ms-1">Changed</span>
                    @endif
                    <div class="small text-muted">{{ $field['help'] }}</div>
                    <div class="small text-muted mt-1">
                        Default: {{ $field['type'] === 'switch' ? ($field['default'] ? 'On' : 'Off') : $field['default'] }}
                        @if ($field['updated_at'])
                            &middot; Last changed {{ $field['updated_at']->format('M j, Y g:i A') }}@if ($field['updated_by']) by {{ $field['updated_by'] }}@endif
                        @endif
                    </div>
                </div>

                <div class="col-lg-5">
                    @if ($field['type'] === 'switch')
                        <input type="hidden" name="{{ $field['field'] }}" value="0">
                        <div class="form-check form-switch fs-5">
                            <input class="form-check-input" type="checkbox" role="switch" id="{{ $field['field'] }}"
                                   name="{{ $field['field'] }}" value="1" @checked((bool) old($field['field'], $field['value']))>
                            <label class="form-check-label" for="{{ $field['field'] }}">
                                {{ (bool) old($field['field'], $field['value']) ? 'On' : 'Off' }}
                            </label>
                        </div>
                        @error($field['field'])
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    @else
                        <input type="text" id="{{ $field['field'] }}" name="{{ $field['field'] }}" required maxlength="60"
                               value="{{ old($field['field'], $field['value']) }}"
                               class="form-control @error($field['field']) is-invalid @enderror">
                        @error($field['field'])
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    @endif
                </div>
            </div>
        @endforeach
    </section>

    <section class="be-card p-4">
        <h2 class="h5 mb-1"><i class="bi bi-shield-lock me-2"></i>Confirm with your password</h2>
        <p class="small text-muted mb-3">These switches affect everyone, so your password is needed to save them.</p>

        <div style="max-width: 360px;">
            <x-form.input name="current_password" label="Your password" type="password" :required="true" autocomplete="current-password" />
        </div>

        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i> Save changes</button>
    </section>
</form>
@endsection