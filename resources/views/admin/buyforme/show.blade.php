@extends('layouts.admin')

@section('title', 'Request '.$buyForMe->request_code)
@section('nav', 'buyforme')

@section('content')
@php
    $status = $buyForMe->request_status;
    $settlement = $buyForMe->settlement_status;
    $final = $status->isFinal();
    $customer = $buyForMe->customer;
    $rider = $buyForMe->rider;
    $zone = $buyForMe->deliveryZone;

    $peso = fn (?int $cents) => '₱'.number_format(($cents ?? 0) / 100, 2);
    $fee = $buyForMe->feeCents();
    $estimate = $buyForMe->estimated_expense !== null ? (int) round(((float) $buyForMe->estimated_expense) * 100) : null;
    $actual = $buyForMe->actual_expense !== null ? (int) round(((float) $buyForMe->actual_expense) * 100) : null;
    $remaining = $buyForMe->remainingCents();
    $advancePaid = $buyForMe->advanceConfirmed();

    $canSetExpense = in_array($status, [\App\Enums\BuyForMeStatus::Purchasing, \App\Enums\BuyForMeStatus::OnTheWay], true);
    $cancelBag = $errors->getBag('cancel');
    $expenseBag = $errors->getBag('expense');
    $current = $status->stage();
@endphp

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('admin.buyforme.index') }}">Buy-for-Me</a></li>
        <li class="breadcrumb-item active" aria-current="page">{{ $buyForMe->request_code }}</li>
    </ol>
</nav>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
    <div>
        <h1 class="h3 mb-1">Request {{ $buyForMe->request_code }}</h1>
        <p class="text-muted mb-0">{{ $buyForMe->establishment_name }} &middot; made {{ $buyForMe->created_at->format('M j, Y g:i A') }}</p>
    </div>
    <span class="be-badge {{ $status->badgeClass() }} fs-6">{{ $status->label() }}</span>
</div>

{{-- Progress --}}
<div class="be-card p-4 mb-4">
    @if ($current === null)
        <div class="alert alert-danger mb-0"><i class="bi bi-x-circle me-1"></i> This request was cancelled.</div>
    @else
        <ol class="be-hprogress">
            @foreach (\App\Enums\BuyForMeStatus::STAGES as $number => $label)
                @php $state = ($number < $current || $current === 6) ? 'done' : ($number === $current ? 'current' : 'todo'); @endphp
                <li class="{{ $state }}" @if ($state === 'current') aria-current="step" @endif>
                    <span class="dot">@if ($state === 'done')<i class="bi bi-check-lg"></i>@endif</span>
                    {{ $label }}
                </li>
            @endforeach
        </ol>
    @endif
</div>

{{-- Advance to settle --}}
@if ($refund['applies'])
    <div class="alert {{ $refund['returned'] ? 'alert-success' : 'alert-warning' }} d-flex flex-wrap justify-content-between align-items-center gap-2">
        @if ($refund['returned'])
            <span><i class="bi bi-check-circle-fill me-1"></i> The advance of <strong>{{ $peso($buyForMe->advanceCents()) }}</strong> was marked as returned.</span>
        @else
            <span>
                <i class="bi bi-cash-coin me-1"></i>
                <strong>Advance to settle: {{ $peso($buyForMe->advanceCents()) }}.</strong>
                The customer sent it to {{ $rider?->name ?? 'the rider' }}{{ $refund['confirmed'] ? ' (the rider confirmed receiving it)' : ' (the rider never confirmed it)' }}.
                Settle it outside the app.
            </span>
            <form method="POST" action="{{ route('admin.buyforme.refund', $buyForMe->id) }}"
                  data-confirm="Confirm that the advance of {{ $peso($buyForMe->advanceCents()) }} was settled with the customer?">
                @csrf
                <button type="submit" class="btn btn-primary btn-sm">Mark returned</button>
            </form>
        @endif
    </div>
@endif

{{-- Actions --}}
@unless ($final)
    <div class="row g-4 mb-4">
        @if ($canSetExpense)
            <div class="col-lg-7">
                <form method="POST" action="{{ route('admin.buyforme.expense', $buyForMe->id) }}" class="be-card p-4 h-100" novalidate
                      data-confirm="Record this cost? The customer and the rider will be notified.">
                    @csrf
                    <h2 class="h6 text-uppercase text-muted mb-1">Set the actual cost</h2>
                    <p class="small text-muted mb-3">
                        A rider cannot record more than {{ $overrunPercent }}% above the estimate ({{ $peso($capCents) }}).
                        If the real cost is higher, agree it with the customer first, then record it here.
                        @if ($status === \App\Enums\BuyForMeStatus::Purchasing)
                            This also records the purchase for the rider and moves the request to <strong>On the Way</strong>, with no receipt photo.
                        @else
                            This corrects the amount the rider recorded.
                        @endif
                    </p>

                    <div class="row g-3 mb-3">
                        <div class="col-sm-5">
                            <label for="actual_expense" class="form-label fw-semibold">Actual cost of the items (₱)</label>
                            <input type="number" id="actual_expense" name="actual_expense" required min="1" max="100000" step="0.01" inputmode="decimal"
                                   value="{{ $expenseBag->any() ? old('actual_expense') : ($actual ? number_format($actual / 100, 2, '.', '') : '') }}"
                                   class="form-control {{ $expenseBag->has('actual_expense') ? 'is-invalid' : '' }}">
                            @if ($expenseBag->has('actual_expense'))
                                <div class="invalid-feedback">{{ $expenseBag->first('actual_expense') }}</div>
                            @endif
                        </div>
                        <div class="col-sm-7">
                            <label for="expense_reason" class="form-label fw-semibold">Reason</label>
                            <input type="text" id="expense_reason" name="reason" required maxlength="250"
                                   value="{{ $expenseBag->any() ? old('reason') : '' }}"
                                   placeholder="For example: prices went up at the shop"
                                   class="form-control {{ $expenseBag->has('reason') ? 'is-invalid' : '' }}">
                            @if ($expenseBag->has('reason'))
                                <div class="invalid-feedback">{{ $expenseBag->first('reason') }}</div>
                            @endif
                        </div>
                    </div>

                    <div class="form-check mb-3">
                        <input class="form-check-input {{ $expenseBag->has('agreed') ? 'is-invalid' : '' }}" type="checkbox" id="agreed" name="agreed" value="1" required>
                        <label class="form-check-label" for="agreed">The customer agreed to this amount</label>
                        @if ($expenseBag->has('agreed'))
                            <div class="invalid-feedback d-block">{{ $expenseBag->first('agreed') }}</div>
                        @endif
                    </div>

                    <button type="submit" class="btn btn-primary"><i class="bi bi-receipt me-1"></i> Record the cost</button>
                </form>
            </div>
        @endif

        <div class="{{ $canSetExpense ? 'col-lg-5' : 'col-lg-6' }}">
            <form method="POST" action="{{ route('admin.buyforme.cancel', $buyForMe->id) }}" class="be-card p-4 h-100" novalidate
                  data-confirm="Cancel {{ $buyForMe->request_code }}? The customer{{ $rider ? ' and the rider' : '' }} will be notified.{{ $advancePaid || $settlement === \App\Enums\BuyForMeSettlement::AdvanceSubmitted ? ' The advance will need to be settled outside the app.' : '' }}">
                @csrf
                <h2 class="h6 text-uppercase text-muted mb-3">Cancel this request</h2>
                <label for="cancel_reason" class="form-label fw-semibold">Reason</label>
                <textarea id="cancel_reason" name="reason" rows="2" maxlength="250" required
                          class="form-control {{ $cancelBag->has('reason') ? 'is-invalid' : '' }}"
                          placeholder="Why is this request being cancelled?">{{ $cancelBag->any() ? old('reason') : '' }}</textarea>
                @if ($cancelBag->has('reason'))
                    <div class="invalid-feedback">{{ $cancelBag->first('reason') }}</div>
                @endif
                <div class="form-text mb-3">The reason is sent to the customer{{ $rider ? ' and the rider' : '' }}.</div>
                <button type="submit" class="btn btn-outline-danger"><i class="bi bi-x-circle me-1"></i> Cancel request</button>
            </form>
        </div>
    </div>
@endunless

<div class="row g-4">
    <div class="col-lg-7">

        {{-- Items --}}
        <div class="be-card p-4 mb-4">
            <h2 class="h6 text-uppercase text-muted mb-3">Items requested</h2>
            <p class="fw-semibold mb-1">{{ $buyForMe->establishment_name }}</p>
            <p class="mb-0">{!! nl2br(e($buyForMe->items_summary)) !!}</p>
        </div>

        {{-- Cost --}}
        <div class="be-card p-4 mb-4">
            <h2 class="h6 text-uppercase text-muted mb-3">Cost &amp; payment</h2>

            <div class="d-flex justify-content-between mb-2"><span>Payment method</span><strong>{{ $buyForMe->payment_method?->label() ?? 'GCash' }}</strong></div>
            <div class="d-flex justify-content-between mb-2"><span>Delivery fee</span><span>{{ $peso($fee) }}</span></div>

            @if ($estimate === null)
                <p class="small text-muted mb-0">The rider has not confirmed an estimate yet.</p>
            @else
                <div class="d-flex justify-content-between mb-2"><span>Estimated items</span><span>{{ $peso($estimate) }}</span></div>
                <div class="d-flex justify-content-between mb-2"><span>Estimated total</span><strong>{{ $peso($estimate + $fee) }}</strong></div>
                @if ($buyForMe->isCod())
                    <div class="d-flex justify-content-between mb-2">
                        <span>{{ $status === \App\Enums\BuyForMeStatus::Delivered ? 'Payment status' : 'Pay on delivery' }}</span>
                        <strong>{{ $status === \App\Enums\BuyForMeStatus::Delivered ? 'Paid in full' : $peso($buyForMe->finalTotalCents() ?? $buyForMe->estimatedTotalCents()) }}</strong>
                    </div>
                @else
                    <div class="d-flex justify-content-between mb-2">
                        <span>Advance ({{ $advancePercent }}%)</span>
                        <span><strong>{{ $peso($buyForMe->advanceCents()) }}</strong> <span class="be-badge {{ $settlement->badgeClass() }} ms-1">{{ $settlement->label() }}</span></span>
                    </div>
                @endif

                @if (! $buyForMe->isCod() && $buyForMe->gcash_reference_number)
                    <div class="d-flex justify-content-between mb-2 gap-2"><span>Advance reference</span><strong class="text-break text-end">{{ $buyForMe->gcash_reference_number }}</strong></div>
                @endif

                @if ($actual !== null)
                    <div class="d-flex justify-content-between pt-2 mt-2 border-top mb-2"><span>Actual items</span><span>{{ $peso($actual) }}</span></div>
                    <div class="d-flex justify-content-between mb-2"><span>Final total</span><strong class="be-price">{{ $peso($actual + $fee) }}</strong></div>

                    @if ($buyForMe->isCod())
                        <div class="d-flex justify-content-between pt-2 border-top">
                            <strong>{{ $status === \App\Enums\BuyForMeStatus::Delivered ? 'Payment status' : 'Pay on delivery' }}</strong>
                            <strong>{{ $status === \App\Enums\BuyForMeStatus::Delivered ? 'Paid in full' : $peso($actual + $fee) }}</strong>
                        </div>
                    @elseif ($advancePaid && $remaining !== null)
                        <div class="d-flex justify-content-between pt-2 border-top">
                            @if ($status === \App\Enums\BuyForMeStatus::Delivered)
                                <strong>Settled</strong><strong class="text-success">Paid in full</strong>
                            @elseif ($remaining > 0)
                                <strong>Customer pays the rider on delivery</strong><strong>{{ $peso($remaining) }}</strong>
                            @elseif ($remaining < 0)
                                <strong>Rider returns change</strong><strong>{{ $peso(abs($remaining)) }}</strong>
                            @else
                                <strong>Balance</strong><strong class="text-success">Nothing more to pay</strong>
                            @endif
                        </div>
                    @endif
                @endif
            @endif
        </div>

        {{-- History --}}
        <div class="be-card p-4">
            <h2 class="h6 text-uppercase text-muted mb-3">History</h2>
            <ul class="list-unstyled mb-0">
                @foreach ($buyForMe->statusHistories as $history)
                    <li class="d-flex justify-content-between gap-3 py-2 {{ $loop->last ? '' : 'border-bottom' }}">
                        <span>
                            <span class="fw-semibold">{{ $history->status }}</span>
                            @if ($history->updater) <span class="small text-muted">&middot; {{ $history->updater->name }}</span> @endif
                        </span>
                        <span class="text-muted small text-nowrap">{{ $history->created_at->format('M j, g:i A') }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>

    <div class="col-lg-5">

        {{-- Customer --}}
        <div class="be-card p-4 mb-4">
            <h2 class="h6 text-uppercase text-muted mb-3">Customer</h2>
            <div class="d-flex align-items-center gap-3 mb-3">
                <span class="be-avatar">{{ $customer?->initials }}</span>
                <div>
                    <a href="{{ $customer ? route('admin.users.show', $customer->id) : '#' }}" class="fw-semibold text-dark">{{ $customer?->name ?? 'Customer' }}</a>
                    <div class="small text-muted">{{ $customer?->phone }} &middot; {{ $customer?->email }}</div>
                </div>
            </div>
            <p class="mb-1"><i class="bi bi-geo-alt"></i> {{ $buyForMe->delivery_address }}</p>
            <p class="small text-muted mb-0">{{ $zone?->zone_name }}</p>
        </div>

        {{-- Rider --}}
        <div class="be-card p-4 mb-4">
            <h2 class="h6 text-uppercase text-muted mb-3">Rider</h2>
            @if ($rider)
                <div class="d-flex align-items-center gap-3 mb-2">
                    <span class="be-avatar">{{ $rider->initials }}</span>
                    <div>
                        <a href="{{ route('admin.users.show', $rider->id) }}" class="fw-semibold text-dark">{{ $rider->name }}</a>
                        @if ($rider->phone) <div class="small"><i class="bi bi-telephone"></i> {{ $rider->phone }}</div> @endif
                    </div>
                </div>
                <p class="small text-muted mb-0">GCash: {{ $rider->gcash_number ? $rider->gcash_name.', '.$rider->gcash_number : 'not set' }}</p>
            @else
                <p class="text-muted mb-0">No rider has accepted this request yet.</p>
            @endif
        </div>

        {{-- Files --}}
        <div class="be-card p-4">
            <h2 class="h6 text-uppercase text-muted mb-3">Files</h2>
            <div class="d-grid gap-2">
                @if ($buyForMe->advance_proof)
                    <a href="{{ route('admin.buyforme.advance.proof', $buyForMe->id) }}" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-image"></i> Customer’s advance screenshot
                    </a>
                @endif
                @if ($buyForMe->receipt_image)
                    <a href="{{ route('admin.buyforme.receipt', $buyForMe->id) }}" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-receipt"></i> Rider’s purchase receipt
                    </a>
                @endif
            </div>
            @unless ($buyForMe->advance_proof || $buyForMe->receipt_image)
                <p class="small text-muted mb-0">No files yet.</p>
            @endunless
        </div>
    </div>
</div>
@endsection