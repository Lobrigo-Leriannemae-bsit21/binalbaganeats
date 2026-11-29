@props(['range', 'action'])

<div class="be-card p-3 mb-4">
    @if ($range->error)
        <div class="alert alert-warning py-2 mb-3" role="alert">{{ $range->error }}</div>
    @endif

    <div class="be-chip-row mb-3">
        @foreach (\App\Support\ReportRange::PRESETS as $key => $label)
            <a href="{{ route($action, ['range' => $key]) }}"
               class="be-cat-chip {{ $range->preset === $key ? 'active' : '' }}"
               @if ($range->preset === $key) aria-current="true" @endif>{{ $label }}</a>
        @endforeach
    </div>

    <form method="GET" action="{{ route($action) }}" class="row g-2 align-items-end">
        <input type="hidden" name="range" value="custom">

        <div class="col-6 col-md-3">
            <label for="report-from" class="form-label small fw-semibold mb-1">From</label>
            <input type="date" id="report-from" name="from" required class="form-control"
                   value="{{ $range->start->toDateString() }}" max="{{ now()->toDateString() }}">
        </div>
        <div class="col-6 col-md-3">
            <label for="report-to" class="form-label small fw-semibold mb-1">To</label>
            <input type="date" id="report-to" name="to" required class="form-control"
                   value="{{ $range->end->toDateString() }}" max="{{ now()->toDateString() }}">
        </div>
        <div class="col-md-3">
            <button type="submit" class="btn btn-primary w-100">Apply dates</button>
        </div>
    </form>

    <p class="small text-muted mt-3 mb-0">
        <i class="bi bi-calendar3"></i> Showing <strong>{{ $range->label }}</strong>
        @if ($range->preset === 'custom') (custom range) @endif
    </p>
</div>