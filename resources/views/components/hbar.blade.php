@props(['label', 'percent' => 0, 'value', 'tone' => 'accent'])

@php
    $width = max(0, min(100, (float) $percent));
@endphp

<div class="be-hbar tone-{{ $tone }}">
    <div class="be-hbar-label">{{ $label }}</div>
    <div class="be-hbar-track"><div class="be-hbar-fill" style="width: {{ $width }}%"></div></div>
    <div class="be-hbar-value">{{ $value }}</div>
</div>