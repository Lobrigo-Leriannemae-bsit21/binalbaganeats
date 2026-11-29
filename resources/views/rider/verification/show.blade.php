@extends('layouts.rider')

@section('title', 'Verification')

@section('content')
@php
    $profile = $summary['profile'];
    $documents = $summary['documents'];
    $letterType = \App\Enums\RiderDocumentType::AuthorizationLetter;
    $ownName = old('vehicle_in_own_name', $profile ? ($profile->vehicle_in_own_name ? '1' : '0') : '1');
    $accept = fn (\App\Enums\RiderDocumentType $type) => $type->imageOnly()
        ? 'image/jpeg,image/png,image/webp'
        : 'image/jpeg,image/png,image/webp,application/pdf';

    // Show the letter row only if it is needed or already uploaded
    $visibleTypes = collect($documentTypes)->filter(
        fn ($type) => $type !== $letterType || $summary['not_in_own_name'] || $documents->has($type->value)
    );
@endphp

<h1 class="h3 mb-1">Verification</h1>
<p class="text-muted mb-4">Your personal details, motorcycle and documents.</p>

<div class="be-card p-4 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
        <div class="d-flex align-items-center gap-2 mb-1">
            <h2 class="h5 mb-0">Status</h2>
            <span class="be-badge {{ $summary['badge'] }}">{{ $summary['label'] }}</span>
        </div>
        <p class="mb-0 text-muted">{{ $summary['message'] }}</p>
    </div>
    @if ($summary['missing']->isNotEmpty())
        <div class="small">
            <div class="fw-semibold mb-1">Still needed:</div>
            @foreach ($summary['missing'] as $type)
                <span class="be-badge be-badge-warning me-1 mb-1">{{ $type->label() }}</span>
            @endforeach
        </div>
    @endif
</div>

<div class="row g-4">
    {{-- Details --}}
    <div class="col-xl-5">
        <form method="POST" action="{{ route('rider.verification.vehicle') }}" enctype="multipart/form-data" class="be-card p-4" novalidate>
            @csrf
            @method('PUT')

            <h2 class="h5 mb-3">Personal and vehicle details</h2>

            @if ($errors->any())
                <div class="alert alert-danger py-2" role="alert">Please check the highlighted fields.</div>
            @endif

            <div class="mb-3">
                <label class="form-label fw-semibold">Full name</label>
                <input type="text" class="form-control" value="{{ $rider->name }}" readonly>
                <div class="form-text">Change your name, phone and address in your <a href="{{ route('rider.profile') }}">profile</a>.</div>
            </div>

            @if ($profile)
                <div class="mb-3">
                    <label class="form-label fw-semibold">Date of birth</label>
                    <input type="text" class="form-control" value="{{ $profile->date_of_birth->format('F j, Y') }}" readonly>
                    <div class="form-text">To correct it, please contact the BinalbaganEats team.</div>
                </div>
            @else
                <x-form.input name="date_of_birth" label="Date of birth" type="date" :required="true"
                              :max="now()->subYears($minimumAge)->toDateString()"
                              :help="'You must be at least '.$minimumAge.' years old.'" />
            @endif

            <h3 class="h6 text-uppercase text-muted mt-4 mb-3">Vehicle</h3>

            <div class="mb-3">
                <label for="vehicle_type" class="form-label fw-semibold">Vehicle type <span class="text-danger">*</span></label>
                <select id="vehicle_type" name="vehicle_type" required class="form-select @error('vehicle_type') is-invalid @enderror">
                    <option value="" disabled @selected(! old('vehicle_type', $profile?->vehicle_type))>Choose…</option>
                    @foreach ($vehicleTypes as $type)
                        <option value="{{ $type }}" @selected(old('vehicle_type', $profile?->vehicle_type) === $type)>{{ $type }}</option>
                    @endforeach
                </select>
                @error('vehicle_type')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <x-form.input name="vehicle_brand_model" label="Motorcycle brand and model" :value="$profile?->vehicle_brand_model"
                          :required="true" maxlength="100" />

            <x-form.input name="plate_number" label="Plate number" :value="$profile?->plate_number"
                          :required="true" maxlength="16" autocomplete="off" />

            <x-form.input name="vehicle_color" label="Motorcycle colour" :value="$profile?->vehicle_color"
                          :required="true" maxlength="50" />

            <fieldset class="mb-3">
                <legend class="form-label fw-semibold fs-6">Registered in your name? <span class="text-danger">*</span></legend>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" name="vehicle_in_own_name" id="own-yes" value="1" @checked($ownName === '1')>
                    <label class="form-check-label" for="own-yes">Yes</label>
                </div>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" name="vehicle_in_own_name" id="own-no" value="0" @checked($ownName === '0')>
                    <label class="form-check-label" for="own-no">No</label>
                </div>
                @error('vehicle_in_own_name')
                    <div class="text-danger small mt-1">{{ $message }}</div>
                @enderror
            </fieldset>

            <div class="mb-3 {{ $ownName === '0' ? '' : 'd-none' }}" id="letter-panel">
                <label for="authorization_letter" class="form-label fw-semibold">
                    Authorization letter @unless ($documents->has($letterType->value)) <span class="text-danger">*</span> @endunless
                </label>
                <input type="file" id="authorization_letter" name="authorization_letter"
                       accept="{{ $accept($letterType) }}"
                       class="form-control @error('authorization_letter') is-invalid @enderror">
                <div class="form-text">
                    {{ $documents->has($letterType->value) ? 'One is already on file. Choose a file only to replace it.' : $letterType->hint() }}
                </div>
                @error('authorization_letter')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            <button type="submit" class="btn btn-primary">Save details</button>
        </form>
    </div>

    {{-- Documents --}}
    <div class="col-xl-7">
        <div class="be-card">
            <div class="p-3 border-bottom">
                <h2 class="h5 mb-1">Documents</h2>
                <p class="small text-muted mb-0">JPG, PNG, WEBP or PDF, up to 5 MB each. Uploading a new file replaces the old one and sends it for review again.</p>
            </div>

            @foreach ($visibleTypes as $type)
                @php
                    $document = $documents->get($type->value);
                    $required = $type->alwaysRequired() || $summary['not_in_own_name'];
                @endphp

                <div class="p-3 {{ $loop->last ? '' : 'border-bottom' }}">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                        <div>
                            <div class="fw-semibold"><i class="bi {{ $type->icon() }} me-1"></i>{{ $type->label() }}</div>
                            <div class="small text-muted">{{ $type->hint() }}</div>
                        </div>
                        @if ($document)
                            <span class="be-badge {{ $document->status->badgeClass() }}">{{ $document->status->label() }}</span>
                        @elseif ($required)
                            <span class="be-badge be-badge-warning">Missing</span>
                        @else
                            <span class="be-badge be-badge-neutral">Not needed</span>
                        @endif
                    </div>

                    @if ($document)
                        <p class="small mb-2">
                            <i class="bi bi-paperclip"></i> {{ $document->original_name }}
                            &middot; uploaded {{ $document->updated_at->format('M j, Y') }}
                            &middot; <a href="{{ route('rider.files.show', $type->value) }}" target="_blank" rel="noopener">View</a>
                        </p>

                        @if ($document->review_note && $document->status === \App\Enums\DocumentStatus::Rejected)
                            <div class="alert alert-danger py-2 small mb-2">
                                <strong>Why it was rejected:</strong> {{ $document->review_note }}
                            </div>
                        @endif
                    @endif

                    <form method="POST" action="{{ route('rider.verification.document', $type->value) }}" enctype="multipart/form-data">
                        @csrf
                        <div class="input-group input-group-sm">
                            <input type="file" name="document" required accept="{{ $accept($type) }}"
                                   class="form-control" aria-label="{{ $document ? 'Replace' : 'Upload' }} {{ $type->label() }}">
                            <button type="submit" class="btn btn-primary">{{ $document ? 'Replace' : 'Upload' }}</button>
                        </div>
                    </form>
                </div>
            @endforeach
        </div>

        <p class="small text-muted mt-3">
            Your profile photo is changed on the <a href="{{ route('rider.profile') }}">Profile</a> page,
            and the barangays you serve are set there too.
        </p>
    </div>
</div>
@endsection

@push('scripts')
    <script>
        (function () {
            var panel = document.getElementById('letter-panel');
            document.querySelectorAll('input[name="vehicle_in_own_name"]').forEach(function (radio) {
                radio.addEventListener('change', function () {
                    var chosen = document.querySelector('input[name="vehicle_in_own_name"]:checked');
                    panel.classList.toggle('d-none', !(chosen && chosen.value === '0'));
                });
            });
        })();
    </script>
@endpush