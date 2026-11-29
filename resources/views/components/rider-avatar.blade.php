@props(['user', 'size' => ''])

@php
    $photo = $user->riderProfile?->photo_url;
@endphp

@if ($photo)
    <img src="{{ $photo }}" alt="" class="be-avatar be-avatar-img {{ $size }}">
@else
    <span class="be-avatar {{ $size }}">{{ $user->initials }}</span>
@endif