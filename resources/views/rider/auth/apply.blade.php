@extends('layouts.portal-auth')

@section('title', 'Apply as a rider')
@section('body_class', 'role-rider')
@section('card_class', 'wide')

@section('content')
@php
    $chosen = collect(old('service_zones', []))->map(fn ($id) => (int) $id)->all();
    $ownName = old('vehicle_in_own_name', '1');
    $letterType = \App\Enums\RiderDocumentType::AuthorizationLetter;
    $accept = fn (\App\Enums\RiderDocumentType $type) => $type->imageOnly()
        ? 'image/jpeg,image/png,image/webp'
        : 'image/jpeg,image/png,image/webp,application/pdf';
@endphp

    <div class="text-center mb-4">
        <div class="d-flex justify-content-center mb-2">
            <x-logo :size="52" :tagline="false" :href="route('home')" />
        </div>
        <div class="be-portal-label">Rider application</div>
        <p class="text-muted mb-0">Tell us about yourself and your motorcycle, and upload your documents. We review every application before it goes live.</p>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            Please check the highlighted fields and try again.
            @if ($errors->hasAny(array_merge(['profile_photo'], array_column($documentTypes, 'value'))))
                Your chosen files were not kept, so you will need to choose them again.
            @endif
        </div>
    @endif

    <form method="POST" action="{{ route('rider.apply.store') }}" enctype="multipart/form-data" novalidate>
        @csrf

        {{-- A. Personal information --}}
        <h2 class="h6 text-uppercase text-muted mb-3">A. Personal information</h2>

        <div class="row">
            <div class="col-md-6">
                <x-form.input name="name" label="Full name" :required="true" autocomplete="name" />
            </div>
            <div class="col-md-6">
                <x-form.input name="date_of_birth" label="Date of birth" type="date" :required="true"
                              :max="now()->subYears($minimumAge)->toDateString()" autocomplete="bday"
                              :help="'You must be at least '.$minimumAge.' years old.'" />
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <x-form.input name="phone" label="Contact number" type="tel" :required="true"
                              placeholder="09171234567" autocomplete="tel" />
            </div>
            <div class="col-md-6">
                <x-form.input name="email" label="Email address" type="email" :required="true"
                              autocomplete="email" help="You will use this to sign in." />
            </div>
        </div>

        <x-form.input name="address" label="Complete address" :required="true" maxlength="255"
                      placeholder="House or street, purok, barangay, Binalbagan" autocomplete="street-address" />

        <div class="mb-3">
            <label for="profile_photo" class="form-label fw-semibold">Profile photo <span class="text-danger">*</span></label>
            <input type="file" id="profile_photo" name="profile_photo" required
                   accept="image/jpeg,image/png,image/webp"
                   class="form-control @error('profile_photo') is-invalid @enderror">
            <div class="form-text">A clear photo of your face. JPG, PNG or WEBP, up to 3 MB.</div>
            @error('profile_photo')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>

        <div class="row">
            <div class="col-md-6">
                <x-form.input name="password" label="Password" type="password" :required="true"
                              autocomplete="new-password" help="At least 8 characters, with letters and numbers." />
            </div>
            <div class="col-md-6">
                <x-form.input name="password_confirmation" label="Confirm password" type="password"
                              :required="true" autocomplete="new-password" />
            </div>
        </div>

        {{-- B. Vehicle information --}}
        <h2 class="h6 text-uppercase text-muted mt-4 mb-3">B. Vehicle information</h2>

        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="vehicle_type" class="form-label fw-semibold">Vehicle type <span class="text-danger">*</span></label>
                <select id="vehicle_type" name="vehicle_type" required
                        class="form-select @error('vehicle_type') is-invalid @enderror">
                    <option value="" disabled @selected(! old('vehicle_type'))>Choose…</option>
                    @foreach ($vehicleTypes as $type)
                        <option value="{{ $type }}" @selected(old('vehicle_type') === $type)>{{ $type }}</option>
                    @endforeach
                </select>
                @error('vehicle_type')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
            <div class="col-md-6">
                <x-form.input name="vehicle_brand_model" label="Motorcycle brand and model" :required="true"
                              maxlength="100" placeholder="e.g. Honda Click 125i" />
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <x-form.input name="plate_number" label="Plate number" :required="true" maxlength="16"
                              placeholder="ABC 1234" autocomplete="off" />
            </div>
            <div class="col-md-6">
                <x-form.input name="vehicle_color" label="Motorcycle colour" :required="true" maxlength="50"
                              placeholder="e.g. Red and black" />
            </div>
        </div>

        <fieldset class="mb-3">
            <legend class="form-label fw-semibold fs-6">Is the motorcycle registered in your name? <span class="text-danger">*</span></legend>
            <div class="form-check form-check-inline">
                <input class="form-check-input" type="radio" name="vehicle_in_own_name" id="own-yes" value="1" @checked($ownName === '1')>
                <label class="form-check-label" for="own-yes">Yes</label>
            </div>
            <div class="form-check form-check-inline">
                <input class="form-check-input" type="radio" name="vehicle_in_own_name" id="own-no" value="0" @checked($ownName === '0')>
                <label class="form-check-label" for="own-no">No, it belongs to someone else</label>
            </div>
            @error('vehicle_in_own_name')
                <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
        </fieldset>

        {{-- C. Document uploads --}}
        <h2 class="h6 text-uppercase text-muted mt-4 mb-1">C. Document uploads</h2>
        <p class="small text-muted mb-3">
            Photos or scans must be clear and readable. JPG, PNG, WEBP or PDF, up to 5 MB each.
            Your documents are kept private and are only seen by the BinalbaganEats team.
        </p>

        @foreach ($documentTypes as $type)
            @continue($type === $letterType)

            <div class="mb-3">
                <label for="{{ $type->value }}" class="form-label fw-semibold">
                    <i class="bi {{ $type->icon() }} me-1"></i>{{ $type->label() }} <span class="text-danger">*</span>
                </label>
                <input type="file" id="{{ $type->value }}" name="{{ $type->value }}" required
                       accept="{{ $accept($type) }}"
                       class="form-control @error($type->value) is-invalid @enderror">
                <div class="form-text">{{ $type->hint() }}</div>
                @error($type->value)
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>
        @endforeach

        <div class="mb-3 {{ $ownName === '0' ? '' : 'd-none' }}" id="letter-panel">
            <label for="{{ $letterType->value }}" class="form-label fw-semibold">
                <i class="bi {{ $letterType->icon() }} me-1"></i>{{ $letterType->label() }} <span class="text-danger">*</span>
            </label>
            <input type="file" id="{{ $letterType->value }}" name="{{ $letterType->value }}"
                   accept="{{ $accept($letterType) }}"
                   class="form-control @error($letterType->value) is-invalid @enderror">
            <div class="form-text">{{ $letterType->hint() }}</div>
            @error($letterType->value)
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>

        {{-- D. Barangays --}}
        <h2 class="h6 text-uppercase text-muted mt-4 mb-1">D. Barangays you are willing to serve <span class="text-danger">*</span></h2>
        <p class="small text-muted mb-3">You will only see deliveries going to these barangays. You can change them later in your profile.</p>

        <div class="d-flex gap-2 mb-2">
            <button type="button" class="btn btn-outline-primary btn-sm" data-zones-all>Select all</button>
            <button type="button" class="btn btn-outline-secondary btn-sm" data-zones-none>Clear</button>
        </div>

        <div class="be-zone-grid mb-1" data-zone-grid>
            @foreach ($zones as $zone)
                <label class="be-zone-option">
                    <input class="form-check-input" type="checkbox" name="service_zones[]" value="{{ $zone->id }}"
                           @checked(in_array($zone->id, $chosen, true))>
                    <span>{{ $zone->zone_name }}</span>
                </label>
            @endforeach
        </div>
        @error('service_zones')
            <div class="text-danger small mb-2">{{ $message }}</div>
        @enderror
        @error('service_zones.*')
            <div class="text-danger small mb-2">{{ $message }}</div>
        @enderror

        {{-- GCash --}}
        <h2 class="h6 text-uppercase text-muted mt-4 mb-1">GCash (optional)</h2>
        <p class="small text-muted mb-3">Customers send their advance payment for Buy-for-Me requests to this account. You can add it later.</p>

        <div class="row">
            <div class="col-md-6">
                <x-form.input name="gcash_number" label="GCash number" type="tel" placeholder="09171234567" autocomplete="off" />
            </div>
            <div class="col-md-6">
                <x-form.input name="gcash_name" label="Name on the GCash account" maxlength="255" autocomplete="off" />
            </div>
        </div>

        <button type="submit" class="btn btn-primary w-100 mt-2">Submit application</button>
    </form>

    <p class="text-center small mt-4 mb-0">
        Already approved? <a href="{{ route('rider.login') }}">Log in</a>
    </p>
@endsection

@push('scripts')
    <script>
        (function () {
            // Select all / clear for the barangay list
            var grid = document.querySelector('[data-zone-grid]');
            function setAll(value) {
                grid.querySelectorAll('input[type="checkbox"]').forEach(function (box) { box.checked = value; });
            }
            document.querySelector('[data-zones-all]').addEventListener('click', function () { setAll(true); });
            document.querySelector('[data-zones-none]').addEventListener('click', function () { setAll(false); });

            // The authorization letter is only needed when the motorcycle is not in the rider's name
            var panel = document.getElementById('letter-panel');
            var letter = document.getElementById('authorization_letter');
            var radios = document.querySelectorAll('input[name="vehicle_in_own_name"]');

            function syncLetter() {
                var notMine = document.querySelector('input[name="vehicle_in_own_name"]:checked');
                var show = notMine && notMine.value === '0';
                panel.classList.toggle('d-none', !show);
                letter.required = !!show;
            }

            radios.forEach(function (radio) { radio.addEventListener('change', syncLetter); });
            syncLetter();
        })();
    </script>
@endpush