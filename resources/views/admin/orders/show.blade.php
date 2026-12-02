@extends('layouts.admin')

@section('title', 'Order '.$order->order_number)

@section('content')
@php
    $status = $order->order_status;
    $payment = $order->payment;
    $isGcash = $payment?->payment_method === \App\Enums\PaymentMethod::Gcash;
    $paymentStatus = $payment?->payment_status;
    $final = $status->isFinal();
    $needsReview = $isGcash && ! $final && $paymentStatus === \App\Enums\PaymentStatus::Submitted;
    $delivery = $order->delivery;
    $customer = $order->customer;
    $vendor = $order->vendor;
    $profile = $order->vendorProfile;
    $peso = fn ($amount) => '₱'.number_format((float) $amount, 2);
    $cancelBag = $errors->getBag('cancel');
    $flagBag = $errors->getBag('flag');
@endphp

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('admin.orders.index') }}">Orders</a></li>
        <li class="breadcrumb-item active" aria-current="page">{{ $order->order_number }}</li>
    </ol>
</nav>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
    <div>
        <h1 class="h3 mb-1">Order {{ $order->order_number }}</h1>
        <p class="text-muted mb-0">{{ $profile?->business_name }} &middot; placed {{ $order->created_at->format('M j, Y g:i A') }}</p>
    </div>
    <span class="be-badge {{ $status->badgeClass() }} fs-6">{{ $status->label() }}</span>
</div>

<div class="be-card p-4 mb-4">
    <x-order-progress :status="$status" />
</div>

{{-- Refund --}}
@if ($refund['applies'])
    <div class="alert {{ $refund['returned'] ? 'alert-success' : 'alert-warning' }} d-flex flex-wrap justify-content-between align-items-center gap-2">
        @if ($refund['returned'])
            <span><i class="bi bi-check-circle-fill me-1"></i> The refund of <strong>{{ $peso($refund['cents'] / 100) }}</strong> was marked as returned.</span>
        @else
            <span>
                <i class="bi bi-cash-coin me-1"></i>
                <strong>Refund due: {{ $peso($refund['cents'] / 100) }}.</strong>
                The vendor holds the customer’s GCash payment and must return it.
            </span>
            <form method="POST" action="{{ route('admin.payments.refund', $order->id) }}"
                  data-confirm="Confirm that {{ $peso($refund['cents'] / 100) }} was returned to the customer?">
                @csrf
                <button type="submit" class="btn btn-primary btn-sm">Mark refund returned</button>
            </form>
        @endif
    </div>
@endif

{{-- Actions --}}
@if (! $final)
    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <form method="POST" action="{{ route('admin.orders.cancel', $order->id) }}" class="be-card p-4 h-100" novalidate
                  data-confirm="Cancel {{ $order->order_number }}? The customer, vendor and any rider will be notified.{{ $isGcash && $paymentStatus !== \App\Enums\PaymentStatus::Rejected && $paymentStatus !== \App\Enums\PaymentStatus::Pending ? ' The customer’s GCash payment will need to be refunded.' : '' }}">
                @csrf
                <h2 class="h6 text-uppercase text-muted mb-3">Cancel this order</h2>
                <label for="cancel_reason" class="form-label fw-semibold">Reason</label>
                <textarea id="cancel_reason" name="reason" rows="2" maxlength="250" required
                          class="form-control {{ $cancelBag->has('reason') ? 'is-invalid' : '' }}"
                          placeholder="Why is this order being cancelled?">{{ $cancelBag->any() ? old('reason') : '' }}</textarea>
                @if ($cancelBag->has('reason'))
                    <div class="invalid-feedback">{{ $cancelBag->first('reason') }}</div>
                @endif
                <div class="form-text mb-3">Saved as a note on the order. Suki Points used on it are returned.</div>
                <button type="submit" class="btn btn-outline-danger"><i class="bi bi-x-circle me-1"></i> Cancel order</button>
            </form>
        </div>

        <div class="col-lg-6">
            <form method="POST" action="{{ route('admin.orders.flag', $order->id) }}" class="be-card p-4 h-100" novalidate>
                @csrf
                <h2 class="h6 text-uppercase text-muted mb-3">Flag this order</h2>
                <label for="flag_reason" class="form-label fw-semibold">Note</label>
                <textarea id="flag_reason" name="reason" rows="2" maxlength="500" required
                          class="form-control {{ $flagBag->has('reason') ? 'is-invalid' : '' }}"
                          placeholder="What needs attention?">{{ $flagBag->any() ? old('reason') : '' }}</textarea>
                @if ($flagBag->has('reason'))
                    <div class="invalid-feedback">{{ $flagBag->first('reason') }}</div>
                @endif
                <div class="form-text mb-3">Only administrators see notes.</div>
                <button type="submit" class="btn btn-outline-primary"><i class="bi bi-flag me-1"></i> Add flag</button>
            </form>
        </div>
    </div>
@else
    <div class="be-card p-4 mb-4">
        <form method="POST" action="{{ route('admin.orders.flag', $order->id) }}" novalidate>
            @csrf
            <h2 class="h6 text-uppercase text-muted mb-3">Flag this order</h2>
            <div class="input-group">
                <input type="text" name="reason" maxlength="500" required placeholder="What needs attention?"
                       value="{{ $flagBag->any() ? old('reason') : '' }}"
                       class="form-control {{ $flagBag->has('reason') ? 'is-invalid' : '' }}" aria-label="Flag note">
                <button type="submit" class="btn btn-outline-primary"><i class="bi bi-flag me-1"></i> Add flag</button>
            </div>
            @if ($flagBag->has('reason'))
                <div class="text-danger small mt-1">{{ $flagBag->first('reason') }}</div>
            @endif
        </form>
    </div>
@endif

<div class="row g-4">
    <div class="col-lg-7">

        {{-- Items --}}
        <div class="be-card mb-4">
            <div class="p-3 border-bottom"><h2 class="h6 text-uppercase text-muted mb-0">Items</h2></div>
            @foreach ($order->items as $item)
                <div class="d-flex justify-content-between align-items-center gap-3 p-3 {{ $loop->last ? '' : 'border-bottom' }}">
                    <div class="d-flex align-items-center gap-3">
                        <img src="{{ $item->menuItem->image_url }}" alt="" class="be-cart-img">
                        <div>
                            <div class="fw-semibold">{{ $item->menuItem->item_name }}</div>
                            <div class="small text-muted">{{ $item->quantity }} &times; {{ $peso($item->unit_price) }}</div>
                        </div>
                    </div>
                    <strong>{{ $peso($item->line_total) }}</strong>
                </div>
            @endforeach
        </div>

        {{-- Totals --}}
        <div class="be-card p-4 mb-4">
            <h2 class="h6 text-uppercase text-muted mb-3">Totals</h2>
            <div class="d-flex justify-content-between mb-2"><span>Food subtotal</span><strong>{{ $peso($order->subtotal) }}</strong></div>
            <div class="d-flex justify-content-between mb-2"><span>Delivery fee</span><span>{{ $peso($order->delivery_fee) }}</span></div>
            @if ((float) $order->discount_amount > 0)
                <div class="d-flex justify-content-between mb-2 text-success">
                    <span>Suki Points discount <small>(covered by BinalbaganEats)</small></span>
                    <span>−{{ $peso($order->discount_amount) }}</span>
                </div>
            @endif
            <div class="d-flex justify-content-between fs-5 pt-2 border-top">
                <strong>Customer pays</strong><strong class="be-price">{{ $peso($order->total_amount) }}</strong>
            </div>
        </div>

        {{-- History --}}
        <div class="be-card p-4 mb-4">
            <h2 class="h6 text-uppercase text-muted mb-3">History</h2>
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

        {{-- Flags --}}
        <div class="be-card p-4">
            <h2 class="h6 text-uppercase text-muted mb-3"><i class="bi bi-flag"></i> Notes and flags</h2>
            @forelse ($order->flags as $flag)
                <div class="py-2 {{ $loop->last ? '' : 'border-bottom' }}">
                    <div>{{ $flag->flag_reason }}</div>
                    <div class="small text-muted">{{ $flag->flagger?->name ?? 'Unknown' }} &middot; {{ $flag->created_at->format('M j, Y g:i A') }}</div>
                </div>
            @empty
                <p class="text-muted mb-0">No notes on this order.</p>
            @endforelse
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
            <p class="mb-1"><i class="bi bi-geo-alt"></i> {{ $order->delivery_address }}</p>
            <p class="small text-muted mb-0">{{ $order->deliveryZone?->zone_name }}</p>
        </div>

        {{-- Vendor --}}
        <div class="be-card p-4 mb-4">
            <h2 class="h6 text-uppercase text-muted mb-3">Vendor</h2>
            <a href="{{ $vendor ? route('admin.users.show', $vendor->id) : '#' }}" class="fw-semibold text-dark">{{ $profile?->business_name }}</a>
            <div class="small text-muted">{{ $vendor?->name }} &middot; {{ $vendor?->phone }}</div>
            <p class="small mt-2 mb-0"><i class="bi bi-geo-alt"></i> {{ $profile?->business_address }}</p>
        </div>

        {{-- Delivery --}}
        <div class="be-card p-4 mb-4">
            <h2 class="h6 text-uppercase text-muted mb-3">Delivery</h2>
            @if ($delivery)
                <div class="d-flex justify-content-between mb-2">
                    <span>Status</span>
                    <span class="be-badge {{ $delivery->delivery_status->badgeClass() }}">{{ $delivery->delivery_status->label() }}</span>
                </div>
                <div class="d-flex justify-content-between mb-3">
                    <span>Rider</span>
                    <strong>{{ $delivery->rider?->name ?? 'Not assigned yet' }}</strong>
                </div>
                @if ($delivery->rider?->phone)
                    <p class="small mb-3"><i class="bi bi-telephone"></i> {{ $delivery->rider->phone }}</p>
                @endif
                <a href="{{ route('admin.deliveries.show', $delivery->id) }}" class="btn btn-outline-primary btn-sm">Manage delivery</a>
            @else
                <p class="text-muted mb-0">No delivery yet. It is created when the vendor marks the order ready for pickup.</p>
            @endif
        </div>

        {{-- Payment --}}
        @if ($payment)
            <div class="be-card p-4 mb-4">
                <h2 class="h6 text-uppercase text-muted mb-3">Payment</h2>

                <div class="d-flex justify-content-between mb-2"><span>Method</span><strong>{{ $payment->payment_method->label() }}</strong></div>
                <div class="d-flex justify-content-between mb-2">
                    <span>Status</span>
                    <span class="be-badge {{ $paymentStatus->badgeClass() }}">{{ $paymentStatus->label() }}</span>
                </div>

                @if ($isGcash)
                    @if ($payment->transaction_reference)
                        <div class="d-flex justify-content-between mb-2 gap-2">
                            <span>Reference</span><strong class="text-break text-end">{{ $payment->transaction_reference }}</strong>
                        </div>
                    @endif

                    @if ($payment->verifier && $payment->verified_at)
                        <p class="small text-muted mb-2">Reviewed by {{ $payment->verifier->name }} on {{ $payment->verified_at->format('M j, g:i A') }}.</p>
                    @endif

                    @if ($payment->proof_of_payment)
                        <a href="{{ route('admin.payments.proof', $order->id) }}" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm w-100">
                            <i class="bi bi-image"></i> View payment screenshot
                        </a>
                    @endif

                    @if ($needsReview)
                        <div class="be-inset p-3 mt-3">
                            <p class="small mb-2">This payment has not been reviewed. Normally the vendor does this by checking their GCash account. Step in only if the vendor is not responding.</p>
                            <div class="d-flex flex-wrap gap-2">
                                <form method="POST" action="{{ route('admin.payments.review', [$order->id, 'verify']) }}"
                                      data-confirm="Verify this payment? Do this only after confirming the money arrived.">
                                    @csrf
                                    <button type="submit" class="btn btn-primary btn-sm">Verify payment</button>
                                </form>
                                <form method="POST" action="{{ route('admin.payments.review', [$order->id, 'reject']) }}"
                                      data-confirm="Reject this payment? The customer will be asked to send their GCash details again.">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-danger btn-sm">Reject</button>
                                </form>
                            </div>
                        </div>
                    @endif
                @else
                    <p class="small text-muted mb-0">The rider collects {{ $peso($order->total_amount) }} in cash on delivery.</p>
                @endif
            </div>
        @endif

        {{-- Suki Points --}}
        @if ($order->sukiPointTransactions->isNotEmpty())
            <div class="be-card p-4">
                <h2 class="h6 text-uppercase text-muted mb-3"><i class="bi bi-gift"></i> Suki Points</h2>
                @foreach ($order->sukiPointTransactions as $row)
                    <div class="d-flex justify-content-between align-items-center {{ $loop->last ? '' : 'mb-2' }}">
                        <span>{{ $row->type->label() }}</span>
                        <span>
                            <strong class="{{ $row->signedPoints() >= 0 ? 'be-point-plus' : 'be-point-minus' }}">{{ $row->signedPoints() >= 0 ? '+' : '−' }}{{ number_format(abs($row->signedPoints())) }}</strong>
                            <span class="be-badge {{ $row->badgeClass() }} ms-1">{{ $row->statusLabel() }}</span>
                        </span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
@endsection