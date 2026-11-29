@extends('layouts.vendor')

@section('title', 'Menu')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">Your menu</h1>
        <p class="text-muted mb-0">
            {{ $totals['all'] }} {{ \Illuminate\Support\Str::plural('item', $totals['all']) }}
            &middot; {{ $totals['available'] }} available
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('vendor.categories.index') }}" class="btn btn-outline-primary">
            <i class="bi bi-tags me-1"></i> Categories
        </a>
        <a href="{{ route('vendor.menu.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i> Add menu item
        </a>
    </div>
</div>

@if ($totals['all'] === 0)
    <x-empty-state icon="bi-egg-fried" title="Your menu is empty"
                   text="Add your first dish so customers can start ordering.">
        <a href="{{ route('vendor.menu.create') }}" class="btn btn-primary">Add menu item</a>
    </x-empty-state>
@else
    {{-- Filters --}}
    <form method="GET" action="{{ route('vendor.menu.index') }}" role="search" class="be-card p-3 mb-4">
        <div class="row g-2 align-items-end">
            <div class="col-lg-5">
                <label for="q" class="form-label small fw-semibold mb-1">Search</label>
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                    <input type="search" id="q" name="q" value="{{ $q }}" maxlength="100" class="form-control"
                           placeholder="Search your menu…">
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <label for="category" class="form-label small fw-semibold mb-1">Category</label>
                <select id="category" name="category" class="form-select">
                    <option value="">All categories</option>
                    @foreach ($categories as $name)
                        <option value="{{ $name }}" @selected($category === $name)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-6 col-lg-2">
                <label for="availability" class="form-label small fw-semibold mb-1">Availability</label>
                <select id="availability" name="availability" class="form-select">
                    <option value="">All</option>
                    <option value="available" @selected($availability === 'available')>Available</option>
                    <option value="unavailable" @selected($availability === 'unavailable')>Unavailable</option>
                </select>
            </div>
            <div class="col-lg-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-grow-1">Filter</button>
                @if ($q || $category || $availability)
                    <a href="{{ route('vendor.menu.index') }}" class="btn btn-outline-secondary">Clear</a>
                @endif
            </div>
        </div>
    </form>

    @if ($items->isEmpty())
        <x-empty-state icon="bi-search" title="No items match your filters"
                       text="Try a different search or clear the filters.">
            <a href="{{ route('vendor.menu.index') }}" class="btn btn-primary">Show all items</a>
        </x-empty-state>
    @else
        @foreach ($items as $item)
            <div class="be-card be-menu-row mb-3 {{ $item->is_available ? '' : 'is-off' }}">
                <img src="{{ $item->image_url }}" alt="" class="be-menu-img" loading="lazy">

                <div class="be-menu-info">
                    <div class="fw-semibold">{{ $item->item_name }}</div>
                    <div class="small text-muted">{{ $item->category }} &middot; about {{ $item->prep_time }} min</div>
                    @if ($item->description)
                        <div class="small text-muted">{{ \Illuminate\Support\Str::limit($item->description, 90) }}</div>
                    @endif
                    <div class="be-price mt-1">₱{{ number_format($item->price, 2) }}</div>
                </div>

                <div class="be-menu-actions">
                    <form method="POST" action="{{ route('vendor.menu.availability', $item->id) }}"
                          class="be-switch-form" data-autosubmit>
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="is_available" value="0">
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" role="switch"
                                   id="available-{{ $item->id }}" name="is_available" value="1"
                                   @checked($item->is_available)>
                            <label class="form-check-label small" for="available-{{ $item->id }}">
                                {{ $item->is_available ? 'Available' : 'Unavailable' }}
                            </label>
                        </div>
                        <noscript><button type="submit" class="btn btn-sm btn-outline-primary mt-1">Save</button></noscript>
                    </form>

                    <a href="{{ route('vendor.menu.edit', $item->id) }}" class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-pencil"></i> Edit
                    </a>

                    <form method="POST" action="{{ route('vendor.menu.destroy', $item->id) }}"
                          data-confirm="{{ $item->order_items_count > 0
                              ? 'This item has been ordered before, so it will be switched off instead of deleted. Continue?'
                              : 'Delete “'.$item->item_name.'”? This cannot be undone.' }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger btn-sm"
                                aria-label="{{ $item->order_items_count > 0 ? 'Switch off' : 'Delete' }} {{ $item->item_name }}">
                            <i class="bi bi-trash"></i>
                        </button>
                    </form>
                </div>
            </div>
        @endforeach

        <div class="mt-4 d-flex justify-content-center">
            {{ $items->links() }}
        </div>
    @endif
@endif
@endsection