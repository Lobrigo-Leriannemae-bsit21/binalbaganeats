@extends('layouts.admin')

@section('title', 'Rules & limits')

@section('content')
@php
    $fmt = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    $resetBag = $errors->getBag('reset');
@endphp

<div class="mb-4">
    <h1 class="h3 mb-1">Rules &amp; limits</h1>
    <p class="text-muted mb-0">The numbers that decide how points, Buy-for-Me and riders work.</p>
</div>

<div class="alert alert-info">
    Changes do <strong>not</strong> rewrite history: orders and requests that already exist keep the points, discounts and advances they were created with.
    Saving needs your password, and every change is written to the log.
</div>

@if ($errors->any() && ! $resetBag->any())
    <div class="alert alert-danger" role="alert">Please check the highlighted fields and try again.</div>
@endif

<form method="POST" action="{{ route('admin.rules.update') }}" novalidate>
    @csrf
    @method('PUT')

    @foreach ($groups as $group)
        <section class="be-card mb-4">
            <div class="p-4 pb-2">
                <h2 class="h5 mb-1"><i class="bi {{ $group['icon'] }} me-2"></i>{{ $group['title'] }}</h2>
                <p class="small text-muted mb-0">{{ $group['note'] }}</p>
            </div>

            @foreach ($group['fields'] as $field)
                <div class="row g-3 px-4 py-3 {{ $loop->last ? '' : 'border-bottom' }}">
                    <div class="col-lg-7">
                        <label for="{{ $field['field'] }}" class="fw-semibold">{{ $field['label'] }}</label>
                        @if ($field['edited'])
                            <span class="be-badge be-badge-info ms-1">Edited</span>
                        @endif
                        <div class="small text-muted">{{ $field['help'] }}</div>
                        <div class="small text-muted mt-1">
                            Default: {{ $field['prefix'] }}{{ $fmt($field['default']) }}{{ $field['suffix'] ? ' '.$field['suffix'] : '' }}
                            &middot; Allowed: {{ $fmt($field['min']) }} to {{ $fmt($field['max']) }}
                            @if ($field['updated_at'])
                                &middot; Last changed {{ $field['updated_at']->format('M j, Y g:i A') }}@if ($field['updated_by']) by {{ $field['updated_by'] }}@endif
                            @endif
                        </div>
                    </div>

                    <div class="col-lg-5">
                        <div class="input-group">
                            @if ($field['prefix'])<span class="input-group-text">{{ $field['prefix'] }}</span>@endif
                            <input type="number" id="{{ $field['field'] }}" name="{{ $field['field'] }}" required
                                   value="{{ old($field['field'], $fmt($field['value'])) }}"
                                   min="{{ $field['min'] }}" max="{{ $field['max'] }}"
                                   step="{{ $field['type'] === 'int' ? 1 : 0.01 }}"
                                   inputmode="{{ $field['type'] === 'int' ? 'numeric' : 'decimal' }}"
                                   class="form-control @error($field['field']) is-invalid @enderror">
                            @if ($field['suffix'])<span class="input-group-text">{{ $field['suffix'] }}</span>@endif
                        </div>
                        @error($field['field'])
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
            @endforeach
        </section>
    @endforeach

    <section class="be-card p-4 mb-4">
        <h2 class="h5 mb-1"><i class="bi bi-shield-lock me-2"></i>Confirm with your password</h2>
        <p class="small text-muted mb-3">These rules affect money, so your password is needed to save them.</p>

        <div style="max-width: 360px;">
            <x-form.input name="current_password" label="Your password" type="password" :required="true" autocomplete="current-password" />
        </div>

        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i> Save changes</button>
    </section>
</form>

<form method="POST" action="{{ route('admin.rules.reset') }}" class="be-card p-4" novalidate
      data-confirm="Put every rule back to its default value?">
    @csrf
    <h2 class="h5 mb-1">Reset to defaults</h2>
    <p class="small text-muted mb-3">Removes every change you made, so each rule uses the number it started with. Existing orders and requests are not affected.</p>

    <div class="row g-2 align-items-end">
        <div class="col-sm-6 col-lg-4">
            <label for="reset_password" class="form-label fw-semibold">Your password</label>
            <input type="password" id="reset_password" name="current_password" required autocomplete="current-password"
                   class="form-control {{ $resetBag->has('current_password') ? 'is-invalid' : '' }}">
            @if ($resetBag->has('current_password'))
                <div class="invalid-feedback">{{ $resetBag->first('current_password') }}</div>
            @endif
        </div>
        <div class="col-auto">
            <button type="submit" class="btn btn-outline-danger"><i class="bi bi-arrow-counterclockwise me-1"></i> Reset all rules</button>
        </div>
    </div>
</form>
@endsection