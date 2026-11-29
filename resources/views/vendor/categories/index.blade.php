@extends('layouts.vendor')

@section('title', 'Menu categories')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">Menu categories</h1>
        <p class="text-muted mb-0">Rename a category and every item in it is updated at once.</p>
    </div>
    <a href="{{ route('vendor.menu.index') }}" class="btn btn-outline-primary">
        <i class="bi bi-arrow-left me-1"></i> Back to menu
    </a>
</div>

@if ($errors->any())
    <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
@endif

@if ($categories->isEmpty())
    <x-empty-state icon="bi-tags" title="No categories yet"
                   text="Categories appear here once you add menu items.">
        <a href="{{ route('vendor.menu.create') }}" class="btn btn-primary">Add menu item</a>
    </x-empty-state>
@else
    <div class="be-card">
        @foreach ($categories as $row)
            <div class="be-cat-row {{ $loop->last ? '' : 'border-bottom' }}">
                <div class="be-cat-name">
                    <span class="be-step-icon be-cat-icon"><i class="bi {{ \App\Models\MenuItem::categoryIcon($row->category) }}"></i></span>
                    <div>
                        <div class="fw-semibold">{{ $row->category }}</div>
                        <div class="small text-muted">
                            {{ $row->total }} {{ \Illuminate\Support\Str::plural('item', $row->total) }}
                            &middot; {{ $row->available }} available
                            &middot; <a href="{{ route('vendor.menu.index', ['category' => $row->category]) }}">View items</a>
                        </div>
                    </div>
                </div>

                <form method="POST" action="{{ route('vendor.categories.rename') }}" class="be-cat-form" novalidate>
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="category" value="{{ $row->category }}">
                    <label class="visually-hidden" for="rename-{{ $loop->index }}">New name for {{ $row->category }}</label>
                    <input type="text" id="rename-{{ $loop->index }}" name="new_name" value="{{ $row->category }}"
                           maxlength="100" required class="form-control">
                    <button type="submit" class="btn btn-outline-primary">Rename</button>
                </form>
            </div>
        @endforeach
    </div>

    <p class="small text-muted mt-3">
        If you rename a category to the name of another one you already have, the two are combined.
        New categories are created from the Add menu item page by choosing “Other”.
    </p>
@endif
@endsection