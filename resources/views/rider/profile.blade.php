@extends('layouts.rider')

@section('title', 'Profile')

@section('content')
@php
    $selected = collect(old('zones', $currentZoneIds))->map(fn ($id) => (int) $id)->all();
@endphp

<h1 class="h3 mb-1">Profile</h1>
<p class="text-muted mb-4">Your details, the barangays you serve and your GCash account.</p>

<div class="row g-4">
    <div class="col-xl-6">
        <div class="be-card p-4 mb-4">
            <div class="d-flex align-items-center gap-3 mb-3">
                <x-rider-avatar :user="$rider" size="be-avatar-lg" />
                <div>
                    <div class="h5 mb-0">{{ $rider->name }}</div>
                    <div class="text-muted small">Rider ID: {{ sprintf('RID-%03d', $rider->id) }}</div>
                    <div class="small text-muted">{{ $rider->email }} &middot; Member since {{ $rider->created_at->format('F Y') }}</div>
                </div>
            </div>

            @if ($profile)
                <form method="POST" action="{{ route('rider.profile.photo') }}" enctype="multipart/form-data" novalidate>
                    @csrf
                    <label for="photo" class="form-label fw-semibold">{{ $profile->profile_photo ? 'Change profile photo' : 'Add a profile photo' }}</label>
                    <div class="input-group">
                        <input type="file" id="photo" name="photo" required accept="image/jpeg,image/png,image/webp"
                               class="form-control @error('photo') is-invalid @enderror">
                        <button type="submit" class="btn btn-primary">Upload</button>
                    </div>
                    <div class="form-text">A clear photo of your face. JPG, PNG or WEBP, up to 3 MB. Only you and the BinalbaganEats team can see it.</div>
                    @error('photo')
                        <div class="text-danger small mt-1">{{ $message }}</div>
                    @enderror
                </form>
            @else
                <p class="small text-muted mb-0">
                    To add a profile photo, first complete your details on the
                    <a href="{{ route('rider.verification.show') }}">Verification</a> page.
                </p>
            @endif
        </div>

        <form method="POST" action="{{ route('rider.profile.update') }}" class="be-card p-4" novalidate>
            @csrf
            @method('PUT')

            <h2 class="h5 mb-3">My information</h2>

            <x-form.input name="name" label="Full name" :value="$rider->name" :required="true" autocomplete="name" />

            @if ($profile)
                <div class="mb-3">
                    <label class="form-label fw-semibold">Date of birth</label>
                    <input type="text" class="form-control" value="{{ $profile->date_of_birth->format('F j, Y') }}" readonly>
                    <div class="form-text">To correct it, please contact the BinalbaganEats team.</div>
                </div>
            @endif

            <div class="mb-3">
                <label for="email_display" class="form-label fw-semibold">Email address</label>
                <input type="email" id="email_display" class="form-control" value="{{ $rider->email }}" readonly>
                <div class="form-text">Your email is your login. To change it, please contact support.</div>
            </div>

            <x-form.input name="phone" label="Contact number" type="tel" :value="$rider->phone" :required="true"
                          autocomplete="tel" placeholder="09171234567"
                          help="Customers, vendors and the BinalbaganEats team use this number to reach you." />

            <x-form.input name="address" label="Complete address" :value="$rider->address" :required="true"
                          maxlength="255" autocomplete="street-address" />

            <button type="submit" class="btn btn-primary">Save changes</button>
        </form>
    </div>

    <div class="col-xl-6">
        <form method="POST" action="{{ route('rider.profile.zones') }}" class="be-card p-4 mb-4" id="barangays" novalidate>
            @csrf
            @method('PUT')

            <h2 class="h5 mb-1">Barangays I serve</h2>
            <p class="text-muted small mb-3">You only see deliveries and requests going to these barangays.</p>

            <div class="d-flex gap-2 mb-2">
                <button type="button" class="btn btn-outline-primary btn-sm" data-zones-all>Select all</button>
                <button type="button" class="btn btn-outline-secondary btn-sm" data-zones-none>Clear</button>
            </div>

            <div class="be-zone-grid mb-2" data-zone-grid>
                @foreach ($zones as $zone)
                    <label class="be-zone-option">
                        <input class="form-check-input" type="checkbox" name="zones[]" value="{{ $zone->id }}"
                               @checked(in_array($zone->id, $selected, true))>
                        <span>{{ $zone->zone_name }}</span>
                    </label>
                @endforeach
            </div>
            @error('zones')
                <div class="text-danger small mb-2">{{ $message }}</div>
            @enderror
            @error('zones.*')
                <div class="text-danger small mb-2">{{ $message }}</div>
            @enderror

            <button type="submit" class="btn btn-primary">Save barangays</button>
        </form>

        <form method="POST" action="{{ route('rider.profile.gcash') }}" class="be-card p-4" id="gcash" novalidate>
            @csrf
            @method('PUT')

            <h2 class="h5 mb-1">GCash account</h2>
            <p class="text-muted small mb-3">
                Customers send the advance payment for Buy-for-Me requests to this account.
                You need it to accept those requests. Leave both fields empty to remove it.
            </p>

            <x-form.input name="gcash_number" label="GCash number" type="tel" :value="$rider->gcash_number"
                          placeholder="09171234567" autocomplete="off" />

            <x-form.input name="gcash_name" label="Name on the GCash account" :value="$rider->gcash_name"
                          maxlength="255" autocomplete="off" />

            <button type="submit" class="btn btn-primary">Save GCash details</button>
        </form>
    </div>
</div>
@endsection

@push('scripts')
    <script>
        (function () {
            var grid = document.querySelector('[data-zone-grid]');
            function setAll(value) {
                grid.querySelectorAll('input[type="checkbox"]').forEach(function (box) { box.checked = value; });
            }
            document.querySelector('[data-zones-all]').addEventListener('click', function () { setAll(true); });
            document.querySelector('[data-zones-none]').addEventListener('click', function () { setAll(false); });
        })();
    </script>
@endpush