@props(['status'])

@php
    $stages = [1 => 'Accepted', 2 => 'Picked up', 3 => 'On the way', 4 => 'Delivered'];

    $current = match ($status) {
        \App\Enums\DeliveryStatus::Accepted => 1,
        \App\Enums\DeliveryStatus::PickedUp => 2,
        \App\Enums\DeliveryStatus::OnTheWay => 3,
        \App\Enums\DeliveryStatus::Delivered => 4,
        default => 0,
    };
@endphp

<ol class="be-hprogress">
    @foreach ($stages as $number => $label)
        @php
            $state = ($number < $current || $current === 4) ? 'done' : ($number === $current ? 'current' : 'todo');
        @endphp
        <li class="{{ $state }}" @if ($state === 'current') aria-current="step" @endif>
            <span class="dot">@if ($state === 'done')<i class="bi bi-check-lg"></i>@endif</span>
            {{ $label }}
        </li>
    @endforeach
</ol>