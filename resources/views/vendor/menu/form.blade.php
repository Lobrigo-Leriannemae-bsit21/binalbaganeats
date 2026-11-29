@extends('layouts.vendor')

@php
    $editing = $item->exists;
    $currentChoice = old('category_choice', $item->category ?? '');
    $isOther = $currentChoice === \App\Http\Requests\Vendor\MenuItemRequest::OTHER;
@endphp

@section('title', $editing ? 'Edit menu item' : 'Add menu item')

@section('content')
<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('vendor.menu.index') }}">Menu</a></li>
        <li class="breadcrumb-item active" aria-current="page">{{ $editing ? 'Edit item' : 'Add item' }}</li>
    </ol>
</nav>

<h1 class="h3 mb-4">{{ $editing ? 'Edit “'.$item->item_name.'”' : 'Add a menu item' }}</h1>

@if ($errors->any())
    <div class="alert alert-danger" role="alert">Please check the highlighted fields and try again.</div>
@endif

<form method="POST"
      action="{{ $editing ? route('vendor.menu.update', $item->id) : route('vendor.menu.store') }}"
      enctype="multipart/form-data" novalidate>
    @csrf
    @if ($editing)
        @method('PUT')
    @endif

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="be-card p-4">
                <h2 class="h5 mb-3">Item details</h2>

                <x-form.input name="item_name" label="Item name" :value="$item->item_name"
                              :required="true" maxlength="255" placeholder="e.g. Chicken Inasal" />

                <div class="mb-3">
                    <label for="category_choice" class="form-label fw-semibold">
                        Category <span class="text-danger">*</span>
                    </label>
                    <select id="category_choice" name="category_choice" required
                            class="form-select @error('category_choice') is-invalid @enderror">
                        <option value="" disabled @selected($currentChoice === '')>Choose a category…</option>
                        @foreach ($categories as $name)
                            <option value="{{ $name }}" @selected($currentChoice === $name)>{{ $name }}</option>
                        @endforeach
                        <option value="{{ \App\Http\Requests\Vendor\MenuItemRequest::OTHER }}" @selected($isOther)>Other (type a new category)…</option>
                    </select>
                    @error('category_choice')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror

                    <div id="category-other-wrap" class="mt-2 {{ $isOther ? '' : 'd-none' }}">
                        <input type="text" id="category_other" name="category_other" value="{{ old('category_other') }}"
                               maxlength="100" placeholder="New category name"
                               class="form-control @error('category_other') is-invalid @enderror"
                               aria-label="New category name">
                        @error('category_other')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="mb-3">
                    <label for="description" class="form-label fw-semibold">Description</label>
                    <textarea id="description" name="description" rows="3" maxlength="1000"
                              placeholder="Tell customers what makes this dish good"
                              class="form-control @error('description') is-invalid @enderror">{{ old('description', $item->description) }}</textarea>
                    @error('description')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="row">
                    <div class="col-sm-6">
                        <x-form.input name="price" label="Price (₱)" type="number" :value="$item->price"
                                      :required="true" step="0.01" min="1" max="99999.99" inputmode="decimal"
                                      help="Up to two decimals, like 120 or 120.50." />
                    </div>
                    <div class="col-sm-6">
                        <x-form.input name="prep_time" label="Preparation time (minutes)" type="number"
                                      :value="$item->prep_time" :required="true" min="1" max="180" inputmode="numeric" />
                    </div>
                </div>

                <input type="hidden" name="is_available" value="0">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" role="switch" id="is_available"
                           name="is_available" value="1" @checked((bool) old('is_available', $item->is_available))>
                    <label class="form-check-label" for="is_available">Available for ordering</label>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="be-card p-4">
                <h2 class="h5 mb-3">Photo</h2>

                <img id="menu-preview" src="{{ $item->image_url }}" alt="Item photo preview" class="be-preview mb-3">

                <label for="menu_image" class="form-label fw-semibold">{{ $editing && $item->menu_image ? 'Replace photo' : 'Upload photo' }}</label>
                <input type="file" id="menu_image" name="menu_image"
                       accept="image/jpeg,image/png,image/webp"
                       class="form-control @error('menu_image') is-invalid @enderror">
                <div class="form-text">JPG, PNG or WEBP, up to 4 MB.</div>
                @error('menu_image')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror

                @if ($editing && $item->menu_image)
                    <div class="form-check mt-3">
                        <input class="form-check-input" type="checkbox" id="remove_image" name="remove_image" value="1"
                               @checked(old('remove_image'))>
                        <label class="form-check-label" for="remove_image">Remove the current photo</label>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2 mt-4">
        <button type="submit" class="btn btn-primary">{{ $editing ? 'Save changes' : 'Add to menu' }}</button>
        <a href="{{ route('vendor.menu.index') }}" class="btn btn-outline-secondary">Cancel</a>
    </div>
</form>
@endsection

@push('scripts')
    <script>
        (function () {
            // Show the "new category" box only when "Other" is chosen.
            var choice = document.getElementById('category_choice');
            var wrap = document.getElementById('category-other-wrap');
            var other = document.getElementById('category_other');

            function syncCategory() {
                wrap.classList.toggle('d-none', choice.value !== '{{ \App\Http\Requests\Vendor\MenuItemRequest::OTHER }}');
            }

            choice.addEventListener('change', function () {
                syncCategory();
                if (!wrap.classList.contains('d-none')) { other.focus(); }
            });
            syncCategory();

            // Preview the chosen photo before it is uploaded.
            var file = document.getElementById('menu_image');
            var preview = document.getElementById('menu-preview');
            var original = preview.src;

            file.addEventListener('change', function () {
                preview.src = (file.files && file.files[0]) ? URL.createObjectURL(file.files[0]) : original;
            });
        })();
    </script>
@endpush