@extends('layouts.admin')

@section('title', 'Notifications')

@section('content')
<div class="mb-4">
    <h1 class="h3 mb-1">Notifications</h1>
    <p class="text-muted mb-0">Send an announcement to a group. It appears in their notification bell.</p>
</div>

@if (! $enabled)
    <div class="alert alert-warning">
        Notifications are <strong>switched off</strong>, so nothing can be sent.
        <a href="{{ route('admin.system.edit') }}">Open System settings</a> to turn them back on.
    </div>
@endif

<div class="row g-4">
    <div class="col-lg-6">
        <form method="POST" action="{{ route('admin.notifications.store') }}" class="be-card p-4" novalidate
              data-confirm="Send this announcement now? It cannot be recalled.">
            @csrf

            @if ($errors->any())
                <div class="alert alert-danger py-2" role="alert">Please check the highlighted fields and try again.</div>
            @endif

            <fieldset @disabled(! $enabled)>
                <h2 class="h5 mb-3">New announcement</h2>

                <div class="mb-3">
                    <label for="audience" class="form-label fw-semibold">Send to <span class="text-danger">*</span></label>
                    <select id="audience" name="audience" required class="form-select @error('audience') is-invalid @enderror">
                        <option value="" disabled @selected(! old('audience'))>Choose a group…</option>
                        @foreach ($audiences as $key => $audience)
                            <option value="{{ $key }}" @selected(old('audience') === $key)>{{ $audience['label'] }} ({{ number_format($audience['count']) }})</option>
                        @endforeach
                    </select>
                    @error('audience')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    <div class="form-text">Only approved accounts receive it. The number is how many will.</div>
                </div>

                <x-form.input name="title" label="Title" :required="true" maxlength="80" placeholder="e.g. Holiday delivery hours" />

                <div class="mb-3">
                    <label for="message" class="form-label fw-semibold">Message <span class="text-danger">*</span></label>
                    <textarea id="message" name="message" rows="4" maxlength="300" required
                              class="form-control @error('message') is-invalid @enderror">{{ old('message') }}</textarea>
                    @error('message')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    <div class="form-text"><span id="message-count">0</span> / 300 characters. Plain text only.</div>
                </div>

                <button type="submit" class="btn btn-primary"><i class="bi bi-megaphone me-1"></i> Send notification</button>
            </fieldset>
        </form>
    </div>

    <div class="col-lg-6">
        <div class="be-card p-4 h-100">
            <h2 class="h6 text-uppercase text-muted mb-3">Good to know</h2>
            <ul class="small mb-0 ps-3">
                <li class="mb-2">Announcements are in-app only. They are not emailed or sent by SMS.</li>
                <li class="mb-2">Once sent, an announcement cannot be edited or recalled.</li>
                <li class="mb-2">The same message cannot be sent to the same group twice within 10 minutes.</li>
                <li class="mb-2">Each person’s notice opens their own notifications page.</li>
                <li>Order and payment updates are sent automatically. You don’t need to send them here.</li>
            </ul>
        </div>
    </div>
</div>

<div class="be-card mt-4">
    <div class="p-3 border-bottom"><h2 class="h5 mb-0">Sent announcements</h2></div>

    @if ($history->isEmpty())
        <div class="p-4"><x-empty-state icon="bi-megaphone" title="Nothing sent yet" text="Announcements you send will be listed here." /></div>
    @else
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Sent</th>
                        <th scope="col">To</th>
                        <th scope="col">Announcement</th>
                        <th scope="col" class="text-end">People</th>
                        <th scope="col">By</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($history as $item)
                        <tr>
                            <td class="text-nowrap text-muted small">{{ $item->created_at->format('M j, Y g:i A') }}</td>
                            <td>{{ \App\Services\BroadcastService::AUDIENCES[$item->audience] ?? $item->audience }}</td>
                            <td>
                                <div class="fw-semibold">{{ $item->title }}</div>
                                <div class="small text-muted">{{ $item->message }}</div>
                            </td>
                            <td class="text-end">{{ number_format($item->recipients_count) }}</td>
                            <td>{{ $item->sender?->name ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="p-3 d-flex justify-content-center">{{ $history->links() }}</div>
    @endif
</div>
@endsection

@push('scripts')
    <script>
        (function () {
            var box = document.getElementById('message');
            var count = document.getElementById('message-count');
            function update() { count.textContent = box.value.length; }
            box.addEventListener('input', update);
            update();
        })();
    </script>
@endpush