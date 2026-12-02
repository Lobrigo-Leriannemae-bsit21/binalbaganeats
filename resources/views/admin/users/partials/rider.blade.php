@php
    $profile = $summary['profile'];
    $documents = $summary['documents'];
    $letterType = \App\Enums\RiderDocumentType::AuthorizationLetter;

    // The letter is shown only if it is needed or already uploaded
    $visibleTypes = collect(\App\Enums\RiderDocumentType::cases())->filter(
        fn ($type) => $type !== $letterType || $summary['not_in_own_name'] || $documents->has($type->value)
    );

    $cards = [
        ['Active jobs', $stats['active'].' of '.config('rider.max_active_deliveries', 3), 'bi-speedometer2'],
        ['Food deliveries done', number_format($stats['deliveries']), 'bi-bag-check'],
        ['Buy-for-Me done', number_format($stats['requests']), 'bi-bag-heart'],
        ['Barangays served', number_format($zones->count()), 'bi-geo-alt'],
    ];
@endphp

<div class="row g-3 mb-4">
    @foreach ($cards as [$label, $value, $icon])
        <div class="col-6 col-xl-3">
            <div class="be-card be-stat h-100">
                <div class="d-flex align-items-start justify-content-between gap-2">
                    <div>
                        <p class="text-muted small text-uppercase mb-1">{{ $label }}</p>
                        <p class="be-stat-value mb-0" style="font-size: 1.3rem;">{{ $value }}</p>
                    </div>
                    <span class="be-stat-icon"><i class="bi {{ $icon }}"></i></span>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-4">
        <div class="be-card p-4 h-100">
            <h2 class="h6 text-uppercase text-muted mb-3">Personal</h2>
            <ul class="list-unstyled mb-0">
                <li class="py-2 border-bottom"><div class="small text-muted">Date of birth</div>
                    <div>{{ $profile ? $profile->date_of_birth->format('F j, Y').' ('.$profile->date_of_birth->age.' years old)' : '—' }}</div></li>
                <li class="py-2 border-bottom"><div class="small text-muted">Email</div><div class="text-break">{{ $target->email }}</div></li>
                <li class="py-2 border-bottom"><div class="small text-muted">Contact number</div><div>{{ $target->phone ?? '—' }}</div></li>
                <li class="py-2 border-bottom"><div class="small text-muted">Address</div><div>{{ $target->address ?? '—' }}</div></li>
                <li class="py-2"><div class="small text-muted">GCash</div>
                    <div>{{ $target->gcash_number ? $target->gcash_name.', '.$target->gcash_number : 'Not set' }}</div></li>
            </ul>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="be-card p-4 h-100">
            <h2 class="h6 text-uppercase text-muted mb-3">Vehicle</h2>
            @if ($profile)
                <ul class="list-unstyled mb-0">
                    <li class="py-2 border-bottom"><div class="small text-muted">Type</div><div>{{ $profile->vehicle_type }}</div></li>
                    <li class="py-2 border-bottom"><div class="small text-muted">Brand and model</div><div>{{ $profile->vehicle_brand_model }}</div></li>
                    <li class="py-2 border-bottom"><div class="small text-muted">Plate number</div><div class="fw-semibold">{{ $profile->plate_number }}</div></li>
                    <li class="py-2 border-bottom"><div class="small text-muted">Colour</div><div>{{ $profile->vehicle_color }}</div></li>
                    <li class="py-2"><div class="small text-muted">Registered in the rider’s name</div><div>{{ $profile->vehicle_in_own_name ? 'Yes' : 'No (authorization letter needed)' }}</div></li>
                </ul>
            @else
                <p class="text-muted mb-0">No vehicle details yet. This rider has not completed their verification.</p>
            @endif
        </div>
    </div>

    <div class="col-lg-4">
        <div class="be-card p-4 h-100">
            <h2 class="h6 text-uppercase text-muted mb-3">Barangays they will serve</h2>
            @forelse ($zones as $zoneName)
                <span class="be-badge be-badge-neutral me-1 mb-1">{{ $zoneName }}</span>
            @empty
                <p class="text-muted mb-0">None selected.</p>
            @endforelse
        </div>
    </div>
</div>

{{-- Documents --}}
<div class="be-card" id="documents">
    <div class="p-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h2 class="h5 mb-1">Documents</h2>
            <p class="small text-muted mb-0">Open each file, then approve it or reject it with a reason the rider will see.</p>
        </div>
        <span class="be-badge {{ $summary['badge'] }}">{{ $summary['label'] }}</span>
    </div>

    @foreach ($visibleTypes as $type)
        @php
            $document = $documents->get($type->value);
            $bag = 'doc_'.$type->value;
            $error = $errors->getBag($bag)->first('note');
            $fileUrl = route('admin.riders.files', [$target->id, $type->value]);
        @endphp

        <div class="p-3 {{ $loop->last ? '' : 'border-bottom' }}">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                <div class="fw-semibold"><i class="bi {{ $type->icon() }} me-1"></i>{{ $type->label() }}</div>
                @if ($document)
                    <span class="be-badge {{ $document->status->badgeClass() }}">{{ $document->status->label() }}</span>
                @else
                    <span class="be-badge be-badge-warning">Not uploaded</span>
                @endif
            </div>

            @if ($document)
                <div class="d-flex flex-wrap gap-3 align-items-start">
                    @unless ($document->isPdf())
                        <a href="{{ $fileUrl }}" target="_blank" rel="noopener">
                            <img src="{{ $fileUrl }}" alt="{{ $type->label() }}" class="img-thumbnail" style="max-height: 120px; width: auto;">
                        </a>
                    @endunless

                    <div class="flex-grow-1">
                        <p class="small mb-1">
                            <i class="bi bi-paperclip"></i> {{ $document->original_name }}
                            &middot; uploaded {{ $document->updated_at->format('M j, Y') }}
                            &middot; <a href="{{ $fileUrl }}" target="_blank" rel="noopener">Open file</a>
                        </p>

                        @if ($document->reviewed_at)
                            <p class="small text-muted mb-1">
                                Reviewed {{ $document->reviewed_at->format('M j, Y g:i A') }}
                                @if ($document->reviewer) by {{ $document->reviewer->name }} @endif
                            </p>
                        @endif

                        @if ($document->status === \App\Enums\DocumentStatus::Rejected && $document->review_note)
                            <p class="small text-danger mb-1"><strong>Reason given:</strong> {{ $document->review_note }}</p>
                        @endif

                        <form method="POST" action="{{ route('admin.riders.documents.review', [$target->id, $type->value, 'approve']) }}" novalidate>
                            @csrf
                            <div class="input-group input-group-sm mt-2">
                                <input type="text" name="note" maxlength="250"
                                       value="{{ $errors->getBag($bag)->any() ? old('note') : '' }}"
                                       placeholder="Reason (needed to reject)"
                                       class="form-control {{ $error ? 'is-invalid' : '' }}"
                                       aria-label="Reason for {{ $type->label() }}">
                                <button type="submit" class="btn btn-primary" @disabled($document->status === \App\Enums\DocumentStatus::Approved)>Approve</button>
                                <button type="submit" formaction="{{ route('admin.riders.documents.review', [$target->id, $type->value, 'reject']) }}"
                                        class="btn btn-outline-danger">Reject</button>
                            </div>
                            @if ($error)
                                <div class="text-danger small mt-1">{{ $error }}</div>
                            @endif
                        </form>
                    </div>
                </div>
            @else
                <p class="small text-muted mb-0">
                    {{ $type->alwaysRequired() || $summary['not_in_own_name'] ? 'The rider has not uploaded this required document yet.' : 'Not needed.' }}
                </p>
            @endif
        </div>
    @endforeach
</div>