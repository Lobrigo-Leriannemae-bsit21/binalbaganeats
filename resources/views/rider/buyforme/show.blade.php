@extends('layouts.rider')

@section('title', 'Request '.$buyForMe->request_code)

@section('content')
@php
    $status = $buyForMe->request_status;
    $settlement = $buyForMe->settlement_status;
    $active = ! $status->isFinal();
    $customer = $buyForMe->customer;
    $zone = $buyForMe->deliveryZone;

    $peso = fn (?int $cents) => '₱'.number_format(($cents ?? 0) / 100, 2);
    $estimateCents = $buyForMe->estimated_expense !== null ? (int) round(((float) $buyForMe->estimated_expense) * 100) : null;
    $capCents = $estimateCents !== null ? intdiv($estimateCents * (100 + $overrunPercent), 100) : null;
    $remaining = $buyForMe->remainingCents();
    $hasActual = $buyForMe->actual_expense !== null;
    $mapUrl = 'https://www.google.com/maps/search/?api=1&query='.rawurlencode(trim($buyForMe->delivery_address.', '.($zone?->zone_name ?? '').', Binalbagan, Negros Occidental'));

    $stages = $buyForMe->isCod()
        ? [1 => 'Accepted', 2 => 'Buying items', 3 => 'On the way', 4 => 'Delivered']
        : [1 => 'Accepted', 2 => 'Awaiting advance', 3 => 'Buying items', 4 => 'On the way', 5 => 'Delivered'];
    $current = $buyForMe->isCod()
        ? match ($status) {
            \App\Enums\BuyForMeStatus::Accepted => 1,
            \App\Enums\BuyForMeStatus::Purchasing => 2,
            \App\Enums\BuyForMeStatus::OnTheWay => 3,
            \App\Enums\BuyForMeStatus::Delivered => 4,
            default => 0,
        }
        : match ($status) {
            \App\Enums\BuyForMeStatus::Accepted => 1,
            \App\Enums\BuyForMeStatus::AwaitingAdvance => 2,
            \App\Enums\BuyForMeStatus::Purchasing => 3,
            \App\Enums\BuyForMeStatus::OnTheWay => 4,
            \App\Enums\BuyForMeStatus::Delivered => 5,
            default => 0,
        };
@endphp

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('rider.buyforme.index', ['tab' => 'mine']) }}">Buy-for-Me</a></li>
        <li class="breadcrumb-item active" aria-current="page">{{ $buyForMe->request_code }}</li>
    </ol>
</nav>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
    <div>
        <h1 class="h3 mb-1">Request {{ $buyForMe->request_code }}</h1>
        <p class="text-muted mb-0">{{ $buyForMe->establishment_name }} &rarr; {{ $zone?->zone_name }}</p>
    </div>
    <span class="be-badge {{ $status->badgeClass() }} fs-6">{{ $status->label() }}</span>
</div>

{{-- Progress --}}
<div class="be-card p-4 mb-4">
    @if ($current === 0)
        <div class="alert alert-danger mb-0"><i class="bi bi-x-circle me-1"></i> This request was cancelled.</div>
    @else
        <ol class="be-hprogress">
            @foreach ($stages as $number => $label)
                @php $state = ($number < $current || $current === count($stages)) ? 'done' : ($number === $current ? 'current' : 'todo'); @endphp
                <li class="{{ $state }}" @if ($state === 'current') aria-current="step" @endif>
                    <span class="dot">@if ($state === 'done')<i class="bi bi-check-lg"></i>@endif</span>
                    {{ $label }}
                </li>
            @endforeach
        </ol>
    @endif
</div>

{{-- Next step --}}
<div class="be-card p-4 mb-4">
    <h2 class="h6 text-uppercase text-muted mb-3">What to do next</h2>

    @if ($status === \App\Enums\BuyForMeStatus::Accepted)
        <p class="mb-3">Check the items below, then give the customer your <strong>estimated cost for the items</strong> (without the delivery fee of {{ $peso($buyForMe->feeCents()) }}).</p>
        @if (! $hasGcash)
            <div class="alert alert-warning">Add your GCash number first. <a href="{{ route('rider.profile') }}#gcash">Open profile</a></div>
        @endif
        <form method="POST" action="{{ route('rider.buyforme.act', [$buyForMe->id, 'estimate']) }}" novalidate>
            @csrf
            <div class="mb-3" style="max-width: 320px;">
                <label for="estimated_expense" class="form-label fw-semibold">Estimated cost of the items (₱)</label>
                <input type="number" id="estimated_expense" name="estimated_expense" value="{{ old('estimated_expense') }}"
                       min="1" max="100000" step="0.01" inputmode="decimal" required
                       class="form-control @error('estimated_expense') is-invalid @enderror">
                @error('estimated_expense')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
                <div class="form-text">
                    The customer then sends {{ $advancePercent }}% of (this estimate + delivery fee) in advance, rounded up to a whole peso.
                    You can spend at most {{ $overrunPercent }}% more than your estimate.
                </div>
            </div>
            <button type="submit" class="btn btn-primary" @disabled(! $hasGcash)>Send estimate to customer</button>
        </form>

    @elseif ($status === \App\Enums\BuyForMeStatus::AwaitingAdvance)
        @if ($settlement === \App\Enums\BuyForMeSettlement::AdvanceSubmitted)
            <div class="be-inset p-3 mb-3">
                Open <strong>your own GCash account</strong> and check that <strong>{{ $peso($buyForMe->advanceCents()) }}</strong>
                arrived from this customer with reference <strong class="text-break">{{ $buyForMe->gcash_reference_number }}</strong>.
            </div>
            <p class="small text-muted">Do not rely on the screenshot alone. Only confirm after you see the money in your account.</p>

            @if ($buyForMe->advance_proof)
                <a href="{{ route('rider.buyforme.advance.proof', $buyForMe->id) }}" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm mb-3">
                    <i class="bi bi-image"></i> View customer’s screenshot
                </a>
            @endif

            <div class="d-flex flex-wrap gap-2">
                <form method="POST" action="{{ route('rider.buyforme.act', [$buyForMe->id, 'confirm-advance']) }}"
                      data-confirm="Confirm that {{ $peso($buyForMe->advanceCents()) }} arrived in your GCash account?">
                    @csrf
                    <button type="submit" class="btn btn-primary"><i class="bi bi-patch-check me-1"></i> Confirm advance received</button>
                </form>
                <form method="POST" action="{{ route('rider.buyforme.act', [$buyForMe->id, 'reject-advance']) }}"
                      data-confirm="Reject this payment? The customer will be asked to send their GCash details again.">
                    @csrf
                    <button type="submit" class="btn btn-outline-danger">I did not receive it</button>
                </form>
            </div>
        @else
            <p class="mb-1"><i class="bi bi-hourglass-split me-1"></i> Waiting for the customer to send <strong>{{ $peso($buyForMe->advanceCents()) }}</strong> to your GCash number.</p>
            <p class="small text-muted mb-0">Do not buy anything yet. You will be notified when they send it.</p>
        @endif

    @elseif ($status === \App\Enums\BuyForMeStatus::Purchasing)
        <p class="mb-3">
            {{ $buyForMe->isCod() ? 'Buy the items, then record what you spent and upload the receipt. The customer will pay the total on delivery.' : 'The advance is confirmed. Buy the items, then record what you spent and upload the receipt.' }}
        </p>
        <form method="POST" action="{{ route('rider.buyforme.act', [$buyForMe->id, 'purchase']) }}" enctype="multipart/form-data" novalidate>
            @csrf
            <div class="row g-3 mb-3">
                <div class="col-md-5">
                    <label for="actual_expense" class="form-label fw-semibold">Actual cost of the items (₱)</label>
                    <input type="number" id="actual_expense" name="actual_expense" value="{{ old('actual_expense') }}"
                           min="1" max="100000" step="0.01" inputmode="decimal" required
                           class="form-control @error('actual_expense') is-invalid @enderror">
                    @error('actual_expense')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    <div class="form-text">At most {{ $peso($capCents) }} ({{ $overrunPercent }}% above your {{ $peso($estimateCents) }} estimate).</div>
                </div>
                <div class="col-md-7">
                    <label for="receipt" class="form-label fw-semibold">Receipt photo</label>
                    <input type="file" id="receipt" name="receipt" required accept="image/jpeg,image/png,image/webp"
                           class="form-control @error('receipt') is-invalid @enderror">
                    @error('receipt')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    <div class="form-text">A clear photo of the receipt. JPG, PNG or WEBP, up to 4 MB.</div>
                </div>
            </div>
            <button type="submit" class="btn btn-primary"><i class="bi bi-bag-check me-1"></i> Record purchase</button>
        </form>
        <p class="small text-muted mt-3 mb-0">If it costs more than the limit, contact the customer first. An admin can adjust the amount.</p>

    @elseif ($status === \App\Enums\BuyForMeStatus::OnTheWay)
        <form method="POST" action="{{ route('rider.buyforme.act', [$buyForMe->id, 'deliver']) }}" novalidate>
            @csrf
            <div class="be-inset p-3 mb-3">
                @if ($buyForMe->isCod())
                    Collect <strong class="be-price fs-5">{{ $peso($remaining) }}</strong> in cash for the items and delivery fee.
                @elseif ($remaining > 0)
                    Collect <strong class="be-price fs-5">{{ $peso($remaining) }}</strong> from the customer (final total {{ $peso($buyForMe->finalTotalCents()) }} minus the advance of {{ $peso($buyForMe->advanceCents()) }}).
                @elseif ($remaining < 0)
                    Return <strong class="be-price fs-5">{{ $peso(abs($remaining)) }}</strong> in cash to the customer. The advance was more than the final total of {{ $peso($buyForMe->finalTotalCents()) }}.
                @else
                    The advance covers the final total exactly. Nothing to collect or return.
                @endif
            </div>
            <div class="form-check mb-3">
                <input class="form-check-input @error('settled') is-invalid @enderror" type="checkbox" id="settled" name="settled" value="1" required>
                <label class="form-check-label" for="settled">
                    @if ($buyForMe->isCod()) I collected {{ $peso($remaining) }} in cash from the customer
                    @elseif ($remaining > 0) I collected {{ $peso($remaining) }} from the customer
                    @elseif ($remaining < 0) I returned {{ $peso(abs($remaining)) }} to the customer
                    @else I handed over the items and nothing is owed @endif
                </label>
                @error('settled')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2-circle me-1"></i> Mark as delivered</button>
        </form>

    @elseif ($status === \App\Enums\BuyForMeStatus::Delivered)
        <p class="mb-2 text-success"><i class="bi bi-check-circle-fill me-1"></i> Delivered. This request is complete.</p>
        <a href="{{ route('rider.history') }}" class="btn btn-outline-primary btn-sm">Back to history</a>
    @else
        <p class="mb-0 text-muted">This request was cancelled. You do not need to do anything.</p>
    @endif
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="be-card p-4 mb-4">
            <h2 class="h6 text-uppercase text-muted mb-3">Items to buy</h2>
            <p class="fw-semibold mb-1">{{ $buyForMe->establishment_name }}</p>
            <p class="mb-0">{!! nl2br(e($buyForMe->items_summary)) !!}</p>
        </div>

        <div class="be-card p-4">
            <h2 class="h6 text-uppercase text-muted mb-3">Cost &amp; payment</h2>
            <div class="d-flex justify-content-between mb-2">
                <span>Payment method</span><strong>{{ $buyForMe->payment_method?->label() ?? 'GCash' }}</strong>
            </div>
            <div class="d-flex justify-content-between mb-2"><span>Delivery fee</span><span>{{ $peso($buyForMe->feeCents()) }}</span></div>
            @if ($estimateCents !== null)
                <div class="d-flex justify-content-between mb-2"><span>Estimated items</span><span>{{ $peso($estimateCents) }}</span></div>
            @endif
            @if ($hasActual)
                <div class="d-flex justify-content-between mb-2"><span>Actual items</span><span>{{ $peso((int) round(((float) $buyForMe->actual_expense) * 100)) }}</span></div>
            @endif
            @if ($buyForMe->isCod() && $hasActual)
                <div class="d-flex justify-content-between mb-2">
                    <strong>{{ $status === \App\Enums\BuyForMeStatus::Delivered ? 'Payment status' : 'Collect on delivery' }}</strong>
                    <strong>{{ $status === \App\Enums\BuyForMeStatus::Delivered ? 'Paid in full' : $peso($buyForMe->finalTotalCents()) }}</strong>
                </div>
            @elseif (! $buyForMe->isCod() && $buyForMe->advance_amount !== null)
                <div class="d-flex justify-content-between mb-2">
                    <span>Advance ({{ $advancePercent }}%)</span>
                    <span><strong>{{ $peso($buyForMe->advanceCents()) }}</strong> <span class="be-badge {{ $settlement->badgeClass() }} ms-1">{{ $settlement->label() }}</span></span>
                </div>
            @endif
            @if ($buyForMe->receipt_image)
                <a href="{{ route('rider.buyforme.receipt', $buyForMe->id) }}" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm mt-2">
                    <i class="bi bi-receipt"></i> View my receipt
                </a>
            @endif
        </div>
    </div>

    <div class="col-lg-5">
        @if ($active)
            <div class="be-card p-4">
                <h2 class="h6 text-uppercase text-muted mb-3"><i class="bi bi-person"></i> Deliver to</h2>
                <div class="d-flex align-items-center gap-3 mb-3">
                    <span class="be-avatar">{{ $customer?->initials }}</span>
                    <div>
                        <div class="fw-semibold">{{ $customer?->name ?? 'Customer' }}</div>
                        @if ($customer?->phone)
                            <a href="tel:{{ $customer->phone }}"><i class="bi bi-telephone"></i> {{ $customer->phone }}</a>
                        @endif
                    </div>
                </div>
                <p class="mb-1"><i class="bi bi-geo-alt"></i> {{ $buyForMe->delivery_address }}</p>
                <p class="small text-muted mb-3">{{ $zone?->zone_name }} &middot; about {{ $zone?->estimated_travel_time }} min</p>
                <a href="{{ $mapUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-geo-alt"></i> Open in Google Maps
                </a>
            </div>
        @else
            <div class="be-card p-4">
                <h2 class="h6 text-uppercase text-muted mb-2"><i class="bi bi-person"></i> Customer</h2>
                <p class="small text-muted mb-0">The customer’s details are hidden once a request is finished.</p>
            </div>
        @endif
    </div>
</div>
@endsection