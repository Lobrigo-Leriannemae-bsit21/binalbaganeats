@extends('layouts.app')

@section('title', 'My cart')

@section('content')
<div class="container py-4 py-lg-5">

    <h1 class="h3 mb-4">My cart</h1>

    @if ($groups->isEmpty())
        <x-empty-state icon="bi-cart3" title="Your cart is empty"
                       text="Browse local vendors and add something delicious.">
            <a href="{{ route('vendors.index') }}" class="btn btn-primary">Browse vendors</a>
        </x-empty-state>
    @else
        <div class="row g-4">

            {{-- Items, grouped by store --}}
            <div class="col-lg-8">
                @foreach ($groups as $vendorId => $group)
                    @php($vendorProfile = $group['vendorProfile'])

                    <div class="be-card mb-4">
                        <div class="p-3 border-bottom d-flex justify-content-between align-items-center gap-2">
                            <div>
                                <small class="text-muted">Ordering from</small><br>
                                @if ($vendorProfile)
                                    <a href="{{ route('vendors.show', $vendorProfile) }}" class="fw-semibold">
                                        {{ $vendorProfile->business_name }}
                                    </a>
                                @else
                                    <span class="fw-semibold">Store unavailable</span>
                                @endif
                            </div>
                            @if ($vendorProfile)
                                <span class="be-badge {{ $vendorProfile->is_available ? 'be-badge-success' : 'be-badge-danger' }}">
                                    {{ $vendorProfile->is_available ? 'Open' : 'Closed' }}
                                </span>
                            @endif
                        </div>

                        @foreach ($group['lines'] as $line)
                            @php($item = $line['item'])

                            <div class="d-flex flex-wrap gap-3 p-3 {{ $loop->last ? '' : 'border-bottom' }}">
                                <a href="{{ route('menu.show', $item) }}">
                                    <img src="{{ $item->image_url }}" alt="{{ $item->item_name }}" class="be-cart-img">
                                </a>

                                <div class="flex-grow-1">
                                    <a href="{{ route('menu.show', $item) }}" class="fw-semibold text-dark text-decoration-none">{{ $item->item_name }}</a>
                                    <div class="small text-muted">₱{{ number_format($item->price, 2) }} each</div>
                                    @unless ($line['orderable'])
                                        <span class="be-badge be-badge-danger mt-1">
                                            {{ $item->is_available ? 'Store closed' : 'Unavailable' }}
                                        </span>
                                    @endunless
                                </div>

                                <div class="d-flex align-items-center gap-3 ms-auto">
                                    <form method="POST" action="{{ route('cart.update', $item) }}" data-autosubmit>
                                        @csrf
                                        @method('PATCH')
                                        <x-quantity-input :value="$line['quantity']" :max="$maxQuantity" />
                                        <noscript><button type="submit" class="btn btn-sm btn-outline-primary mt-1">Update</button></noscript>
                                    </form>

                                    <div class="fw-bold text-end be-line-total {{ $line['orderable'] ? '' : 'text-decoration-line-through text-muted' }}">
                                        ₱{{ number_format($line['line_total'], 2) }}
                                    </div>

                                    <form method="POST" action="{{ route('cart.destroy', $item) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger btn-sm"
                                                aria-label="Remove {{ $item->item_name }} from cart">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        @endforeach

                        <div class="p-3 border-top">
                            <div class="d-flex justify-content-between mb-3">
                                <span>{{ $group['itemCount'] }} {{ \Illuminate\Support\Str::plural('item', $group['itemCount']) }}</span>
                                <strong>Subtotal ₱{{ number_format($group['subtotal'], 2) }}</strong>
                            </div>

                            @if (! $vendorProfile || ! $vendorProfile->is_available)
                                <div class="alert alert-warning small mb-2">This store is closed right now, so you can’t check out yet.</div>
                            @elseif ($group['hasUnavailable'])
                                <div class="alert alert-warning small mb-2">
                                    Some items can’t be ordered right now. Remove them to check out from this store.
                                </div>
                            @elseif ($group['canCheckout'])
                                <a href="{{ route('checkout.show', $vendorId) }}" class="btn btn-primary w-100 mb-2">
                                    Checkout {{ $vendorProfile->business_name }}
                                    <i class="bi bi-arrow-right ms-1"></i>
                                </a>
                            @endif

                            @if ($vendorProfile)
                                <a href="{{ route('vendors.show', $vendorProfile) }}" class="btn btn-outline-primary w-100">
                                    Add more from {{ $vendorProfile->business_name }}
                                </a>
                            @endif
                        </div>
                    </div>
                @endforeach

                <form method="POST" action="{{ route('cart.clear') }}" class="mt-3"
                      data-confirm="Remove everything from your cart?">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-link text-danger p-0">
                        <i class="bi bi-x-circle"></i> Clear cart
                    </button>
                </form>
            </div>

            {{-- Combined cart summary; checkout remains separate per store --}}
            <div class="col-lg-4">
                <div class="be-card p-4 be-sticky-summary">
                    <h2 class="h5 mb-3">Cart summary</h2>

                    <div class="d-flex justify-content-between mb-2">
                        <span>Stores</span><strong>{{ $groups->count() }}</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span>Items</span><strong>{{ $itemCount }}</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-3">
                        <span>Subtotal</span><strong>₱{{ number_format($subtotal, 2) }}</strong>
                    </div>

                    <p class="small text-muted mb-0">
                        Check out each store separately. Delivery fees, payment, and order status are handled per store.
                    </p>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection
