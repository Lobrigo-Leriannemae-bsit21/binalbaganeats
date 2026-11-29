@props(['status'])

@php
    $stages = [1 => 'Order received', 2 => 'Accepted', 3 => 'Preparing', 4 => 'Ready for pickup', 5 => 'On the way', 6 => 'Delivered'];

    $current = match ($status) {
        \App\Enums\OrderStatus::Pending => 1,
        \App\Enums\OrderStatus::Accepted => 2,
        \App\Enums\OrderStatus::Preparing => 3,
        \App\Enums\OrderStatus::ReadyForPickup => 4,
        \App\Enums\OrderStatus::OnTheWay => 5,
        \App\Enums\OrderStatus::Delivered => 6,
        default => null,
    };
@endphp

@if ($current === null)
    <div class="alert alert-danger mb-0" role="status">
        <i class="bi bi-x-circle me-1"></i>
        {{ $status === \App\Enums\OrderStatus::Declined ? 'This order was declined.' : 'This order was cancelled.' }}
    </div>
@else
    <ol class="be-hprogress">
        @foreach ($stages as $number => $label)
            @php
                $state = ($number < $current || $current === 6) ? 'done' : ($number === $current ? 'current' : 'todo');
            @endphp
            <li class="{{ $state }}" @if ($state === 'current') aria-current="step" @endif>
                <span class="dot">@if ($state === 'done')<i class="bi bi-check-lg"></i>@endif</span>
                {{ $label }}
            </li>
        @endforeach
    </ol>
@endif