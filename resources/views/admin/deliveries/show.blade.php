@extends('layouts.admin')

@section('title', 'Delivery '.$delivery->order->order_number)
@section('nav', 'deliveries')

@section('content')
@php
    $order = $delivery->order;
    $state = $delivery->delivery_status;
    $rider = $delivery->rider;
    $zone = $order->deliveryZone;
    $profile = $order->vendorProfile;
    $done = $state === \App\Enums\DeliveryStatus::Delivered;
    $changeable = ! $done && in_array($order->order_status, [\App\Enums\OrderStatus::ReadyForPickup, \App\Enums\OrderStatus::OnTheWay], true);
    $canRelease = $rider !== null && $state === \App\Enums\DeliveryStatus::Accepted;
    $assignBag = $errors->getBag('assign');
    $releaseBag = $errors->getBag('release');
    $since = match ($state) {
        \App\Enums\DeliveryStatus::ReadyForPickup => $delivery->created_at,
        \App\Enums\DeliveryStatus::Accepted => $delivery->assigned_at ?? $delivery->updated_at,
        default => $delivery->updated_at,
    };
    $stuck = in_array($state, [\App\Enums\DeliveryStatus::ReadyForPickup, \App\Enums\DeliveryStatus::Accepted], true)
        && $since && $since->lte(now()->subMinutes($stuckMinutes));
    $peso = fn ($amount) => '₱'.number_format((float) $amount, 2);
@endphp

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('admin.deliveries.index') }}">Deliveries</a></li>
        <li class="breadcrumb-item active" aria-current="page">{{ $order->order_number }}</li>
    </ol>
</nav>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
    <div>
        <h1 class="h3 mb-1">Delivery for {{ $order->order_number }}</h1>
        <p class="text-muted mb-0">{{ $profile?->business_name }} &rarr; {{ $zone?->zone_name }}</p>
    </div>
    <div>
        <span class="be-badge {{ $state->badgeClass() }} fs-6">{{ $state->label() }}</span>
        @if ($stuck) <span class="be-badge be-badge-warning fs-6 ms-1">Stuck</span> @endif
    </div>
</div>

<div class="be-card p-4 mb-4">
    <x-delivery-progress :status="$state" />
    <p class="small text-muted mt-3 mb-0">
        {{ $rider ? 'With '.$rider->name.'.' : 'Waiting for a rider.' }}
        Since {{ $since?->format('M j, g:i A') }} ({{ $since?->diffForHumans() }}).
        @if ($stuck) This is longer than {{ $stuckMinutes }} minutes. @endif
    </p>
</div>

<div class="row g-4">
    <div class="col-lg-7">

        @if ($changeable)
            {{-- Assign / reassign --}}
            <form method="POST" action="{{ route('admin.deliveries.assign', $delivery->id) }}" class="be-card p-4 mb-4" novalidate
                  data-confirm="{{ $rider ? 'Move this delivery from '.$rider->name.' to another rider?' : 'Assign this delivery to the chosen rider?' }}">
                @csrf
                <h2 class="h5 mb-1">{{ $rider ? 'Reassign to another rider' : 'Assign to a rider' }}</h2>
                <p class="small text-muted mb-3">
                    Any approved rider with room for another job can take it, even outside their usual barangays.
                    @if ($rider)
                        The delivery keeps its progress ({{ $state->label() }}), so you arrange the hand-over between the two riders.
                    @endif
                </p>

                <div class="mb-3">
                    <label for="rider_id" class="form-label fw-semibold">Rider</label>
                    <select id="rider_id" name="rider_id" required class="form-select {{ $assignBag->has('rider_id') ? 'is-invalid' : '' }}">
                        <option value="" disabled @selected(! old('rider_id'))>Choose a rider…</option>
                        @foreach ($riders as $row)
                            <option value="{{ $row['rider']->id }}" @disabled($row['active'] >= $limit)
                                    @selected($assignBag->any() && (int) old('rider_id') === $row['rider']->id)>
                                {{ $row['rider']->name }} · {{ $row['active'] }} of {{ $limit }} active · {{ $row['serves'] ? 'serves this barangay' : 'outside their barangays' }}{{ $row['active'] >= $limit ? ' (full)' : '' }}
                            </option>
                        @endforeach
                    </select>
                    @if ($assignBag->has('rider_id'))
                        <div class="invalid-feedback">{{ $assignBag->first('rider_id') }}</div>
                    @endif
                    @if ($riders->isEmpty())
                        <div class="form-text text-danger">There is no other approved rider.</div>
                    @endif
                </div>

                <div class="mb-3">
                    <label for="assign_reason" class="form-label fw-semibold">Reason</label>
                    <textarea id="assign_reason" name="reason" rows="2" maxlength="250" required
                              class="form-control {{ $assignBag->has('reason') ? 'is-invalid' : '' }}"
                              placeholder="For example: the rider’s motorcycle broke down">{{ $assignBag->any() ? old('reason') : '' }}</textarea>
                    @if ($assignBag->has('reason'))
                        <div class="invalid-feedback">{{ $assignBag->first('reason') }}</div>
                    @endif
                    <div class="form-text">Saved as a note on the order.</div>
                </div>

                <button type="submit" class="btn btn-primary" @disabled($riders->isEmpty())>
                    <i class="bi bi-arrow-left-right me-1"></i> {{ $rider ? 'Reassign delivery' : 'Assign delivery' }}
                </button>
            </form>

            {{-- Release --}}
            @if ($canRelease)
                <form method="POST" action="{{ route('admin.deliveries.release', $delivery->id) }}" class="be-card p-4 mb-4" novalidate
                      data-confirm="Release this delivery? {{ $rider->name }} loses it and other riders in the barangay are alerted.">
                    @csrf
                    <h2 class="h5 mb-1">Release back to the pool</h2>
                    <p class="small text-muted mb-3">Use this when {{ $rider->name }} has not picked the order up. Riders in the barangay see it again.</p>

                    <div class="mb-3">
                        <label for="release_reason" class="form-label fw-semibold">Reason</label>
                        <textarea id="release_reason" name="reason" rows="2" maxlength="250" required
                                  class="form-control {{ $releaseBag->has('reason') ? 'is-invalid' : '' }}"
                                  placeholder="For example: the rider is not responding">{{ $releaseBag->any() ? old('reason') : '' }}</textarea>
                        @if ($releaseBag->has('reason'))
                            <div class="invalid-feedback">{{ $releaseBag->first('reason') }}</div>
                        @endif
                    </div>

                    <button type="submit" class="btn btn-outline-danger"><i class="bi bi-box-arrow-in-left me-1"></i> Release delivery</button>
                </form>
            @elseif ($rider)
                <div class="alert alert-info">
                    {{ $rider->name }} already picked the order up, so it cannot go back to the pool. Reassign it to another rider instead.
                </div>
            @endif
        @else
            <div class="alert alert-secondary">This delivery is {{ $done ? 'complete' : 'closed' }} and can no longer be changed.</div>
        @endif

        {{-- History --}}
        <div class="be-card p-4">
            <h2 class="h6 text-uppercase text-muted mb-3">Order history</h2>
            <ul class="list-unstyled mb-0">
                @foreach ($order->statusHistories as $history)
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

        {{-- Rider --}}
        <div class="be-card p-4 mb-4">
            <h2 class="h6 text-uppercase text-muted mb-3">Rider</h2>
            @if ($rider)
                <div class="d-flex align-items-center gap-3">
                    <span class="be-avatar">{{ $rider->initials }}</span>
                    <div>
                        <a href="{{ route('admin.users.show', $rider->id) }}" class="fw-semibold text-dark">{{ $rider->name }}</a>
                        @if ($rider->phone)
                            <div class="small"><i class="bi bi-telephone"></i> {{ $rider->phone }}</div>
                        @endif
                    </div>
                </div>
            @else
                <p class="text-muted mb-0">No rider yet.</p>
            @endif
        </div>

        {{-- Order --}}
        <div class="be-card p-4 mb-4">
            <h2 class="h6 text-uppercase text-muted mb-3">Order</h2>
            <div class="d-flex justify-content-between mb-2">
                <span>Order</span><a href="{{ route('admin.orders.show', $order->id) }}" class="fw-semibold">{{ $order->order_number }}</a>
            </div>
            <div class="d-flex justify-content-between mb-2">
                <span>Order status</span><span class="be-badge {{ $order->order_status->badgeClass() }}">{{ $order->order_status->label() }}</span>
            </div>
            <div class="d-flex justify-content-between mb-2">
                <span>Payment</span><strong>{{ $order->payment?->payment_method->label() }}</strong>
            </div>
            <div class="d-flex justify-content-between">
                <span>Delivery fee</span><strong>{{ $peso($order->delivery_fee) }}</strong>
            </div>
        </div>

        {{-- Pickup and drop-off --}}
        <div class="be-card p-4">
            <h2 class="h6 text-uppercase text-muted mb-3">Route</h2>
            <p class="mb-1"><i class="bi bi-shop"></i> <strong>{{ $profile?->business_name }}</strong></p>
            <p class="small text-muted mb-3">{{ $profile?->business_address }}</p>
            <p class="mb-1"><i class="bi bi-person"></i> <strong>{{ $order->customer?->name }}</strong>
                @if ($order->customer?->phone) &middot; {{ $order->customer->phone }} @endif</p>
            <p class="small text-muted mb-0">{{ $order->delivery_address }} &middot; {{ $zone?->zone_name }}</p>
        </div>
    </div>
</div>
@endsection