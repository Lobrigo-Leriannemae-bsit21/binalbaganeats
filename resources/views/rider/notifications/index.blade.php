@extends('layouts.rider')

@section('title', 'Notifications')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 mb-1">Notifications</h1>
        <p class="text-muted mb-0">New jobs, payments and cancellations.</p>
    </div>

    <div class="d-flex flex-wrap gap-2">
        @if ($unreadCount > 0)
            <form method="POST" action="{{ route('rider.notifications.read-all') }}">
                @csrf
                <button type="submit" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-check2-all"></i> Mark all as read
                </button>
            </form>
        @endif

        @if ($notificationCount > 0)
            <form method="POST" action="{{ route('rider.notifications.destroy-all') }}"
                  data-confirm="Delete all your notifications? This can’t be undone.">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-outline-danger btn-sm">
                    <i class="bi bi-trash"></i> Delete all
                </button>
            </form>
        @endif
    </div>
</div>

<div class="be-chip-row mb-4">
    <a href="{{ route('rider.notifications.index') }}" class="be-cat-chip {{ $filter === 'all' ? 'active' : '' }}">All</a>
    <a href="{{ route('rider.notifications.index', ['filter' => 'unread']) }}" class="be-cat-chip {{ $filter === 'unread' ? 'active' : '' }}">
        Unread ({{ $unreadCount }})
    </a>
</div>

@if ($notifications->isEmpty())
    @if ($filter === 'unread')
        <x-empty-state icon="bi-check2-circle" title="You’re all caught up" text="You have no unread notifications.">
            <a href="{{ route('rider.notifications.index') }}" class="btn btn-primary">Show all notifications</a>
        </x-empty-state>
    @else
        <x-empty-state icon="bi-bell-slash" title="No notifications yet"
                       text="You’ll be told here about new deliveries and requests in your barangays, advance payments and cancellations." />
    @endif
@else
    <div class="be-card overflow-hidden">
        @foreach ($notifications as $notification)
            @php
                $data = $notification->data;
                $isUnread = $notification->read_at === null;
            @endphp

            <div class="d-flex align-items-stretch {{ $loop->last ? '' : 'border-bottom' }}">
                <form method="POST" action="{{ route('rider.notifications.read', $notification->id) }}"
                      class="flex-grow-1">
                    @csrf
                    <button type="submit" class="be-notice {{ $isUnread ? 'unread' : '' }}">
                        <span class="be-notice-icon cat-{{ $data['category'] ?? 'order' }}">
                            <i class="bi {{ $data['icon'] ?? 'bi-bell' }}"></i>
                        </span>
                        <span class="be-notice-body">
                            <span class="be-notice-title">{{ $data['title'] ?? 'Notification' }}</span>
                            <span class="be-notice-text">{{ $data['message'] ?? '' }}</span>
                            <span class="be-notice-time">{{ $notification->created_at->diffForHumans() }}</span>
                        </span>
                        @if ($isUnread)
                            <span class="be-notice-dot" aria-label="Unread"></span>
                        @endif
                    </button>
                </form>
                <form method="POST"
                      action="{{ route('rider.notifications.destroy', ['notification' => $notification->id, 'filter' => $filter]) }}"
                      class="d-flex align-items-center px-3">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger btn-sm"
                            aria-label="Delete notification: {{ $data['title'] ?? 'Notification' }}"
                            title="Delete notification">
                        <i class="bi bi-trash"></i>
                    </button>
                </form>
            </div>
        @endforeach
    </div>

    <div class="mt-4 d-flex justify-content-center">
        {{ $notifications->links() }}
    </div>
@endif
@endsection