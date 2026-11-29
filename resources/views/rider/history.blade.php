@extends('layouts.rider')

@section('title', 'History')

@section('content')
<h1 class="h3 mb-1">History</h1>
<p class="text-muted mb-4">Every delivery and Buy-for-Me request you have accepted.</p>

<div class="be-chip-row mb-4">
    @foreach (['all' => 'All', 'completed' => 'Completed', 'ongoing' => 'On going'] as $key => $label)
        <a href="{{ route('rider.history', $key === 'all' ? [] : ['filter' => $key]) }}"
           class="be-cat-chip {{ $filter === $key ? 'active' : '' }}">
            {{ $label }} <span class="opacity-75">({{ $counts[$key] }})</span>
        </a>
    @endforeach
</div>

@if ($jobs->isEmpty())
    @if ($filter === 'all')
        <x-empty-state icon="bi-clock-history" title="Nothing here yet"
                       text="Deliveries and requests you accept will be listed here.">
            <a href="{{ route('rider.deliveries.index') }}" class="btn btn-primary">See available deliveries</a>
        </x-empty-state>
    @else
        <x-empty-state icon="bi-funnel" title="Nothing in this list" text="Try another filter.">
            <a href="{{ route('rider.history') }}" class="btn btn-primary">Show all</a>
        </x-empty-state>
    @endif
@else
    <div class="be-card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Job</th>
                        <th scope="col">Type</th>
                        <th scope="col">From</th>
                        <th scope="col">Barangay</th>
                        <th scope="col">Status</th>
                        <th scope="col">Date</th>
                        <th scope="col"><span class="visually-hidden">Open</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($jobs as $row)
                        @php
                            $isFood = $row->kind === 'food';
                            $status = $isFood
                                ? \App\Enums\DeliveryStatus::tryFrom($row->status)
                                : \App\Enums\BuyForMeStatus::tryFrom($row->status);
                            $url = $isFood ? route('rider.deliveries.show', $row->ref_id) : route('rider.buyforme.show', $row->ref_id);
                        @endphp
                        <tr>
                            <td class="fw-semibold">{{ $row->code }}</td>
                            <td class="text-nowrap"><i class="bi {{ $isFood ? 'bi-bag' : 'bi-bag-heart' }}"></i> {{ $isFood ? 'Food order' : 'Buy-for-Me' }}</td>
                            <td>{{ $row->place ?? '—' }}</td>
                            <td>{{ $row->zone ?? '—' }}</td>
                            <td><span class="be-badge {{ $status?->badgeClass() ?? 'be-badge-neutral' }}">{{ $status?->label() ?? $row->status }}</span></td>
                            <td class="text-nowrap text-muted small">{{ \Carbon\Carbon::parse($row->sort_at)->format('M j, Y g:i A') }}</td>
                            <td class="text-end"><a href="{{ $url }}" class="btn btn-outline-primary btn-sm">View</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="p-3 d-flex justify-content-center">
            {{ $jobs->links() }}
        </div>
    </div>
@endif
@endsection