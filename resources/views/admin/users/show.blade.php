@extends('layouts.admin')

@section('title', $target->name)
@section('nav', $target->role->value.'s')

@section('content')
@php
    $status = $target->status;
    $role = $target->role;
    $listRoute = ['customer' => 'admin.customers.index', 'vendor' => 'admin.vendors.index', 'rider' => 'admin.riders.index'][$role->value];
    $peso = fn (int $cents) => '₱'.number_format($cents / 100, 2);
    $photo = isset($summary) && $summary['profile']?->profile_photo
        ? route('admin.riders.files', [$target->id, 'photo'])
        : null;

    $stateText = match (true) {
        $status === \App\Enums\UserStatus::Pending && $role === \App\Enums\UserRole::Vendor => 'This vendor applied and cannot sign in until approved. Customers cannot see the store yet.',
        $status === \App\Enums\UserStatus::Pending && $role === \App\Enums\UserRole::Rider => 'This rider applied and cannot sign in until approved. Review every document below first. A rider can be approved only when every required document is approved.',
        $status === \App\Enums\UserStatus::Pending => 'This account is waiting for approval.',
        $status === \App\Enums\UserStatus::Approved => 'This account can sign in and use the platform.',
        default => 'This account cannot sign in. It was rejected or suspended.',
    };
@endphp

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route($listRoute) }}">{{ \Illuminate\Support\Str::plural($role->label()) }}</a></li>
        <li class="breadcrumb-item active" aria-current="page">{{ $target->name }}</li>
    </ol>
</nav>

<div class="d-flex flex-wrap align-items-center gap-3 mb-4">
    @if ($photo)
        <img src="{{ $photo }}" alt="Profile photo of {{ $target->name }}" class="be-avatar be-avatar-lg be-avatar-img">
    @else
        <span class="be-avatar be-avatar-lg">{{ $target->initials }}</span>
    @endif
    <div>
        <h1 class="h3 mb-1">{{ $target->name }}</h1>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="be-badge be-badge-info">{{ $role->label() }}</span>
            <span class="be-badge {{ $status->badgeClass() }}">{{ $status->adminLabel() }}</span>
            <span class="small text-muted">Joined {{ $target->created_at->format('M j, Y') }}</span>
        </div>
    </div>
</div>

{{-- Account status --}}
<div class="be-card p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
        <div>
            <h2 class="h6 text-uppercase text-muted mb-2">Account status</h2>
            <p class="mb-0">{{ $stateText }}</p>
        </div>

        <div class="d-flex flex-wrap gap-2">
            @if ($status === \App\Enums\UserStatus::Pending)
                <form method="POST" action="{{ route('admin.users.status', [$target->id, 'approve']) }}"
                      data-confirm="Approve {{ $target->name }}? They will be able to sign in.">
                    @csrf
                    <button type="submit" class="btn btn-primary" @disabled($approvalProblems !== [])>
                        <i class="bi bi-check-lg me-1"></i> Approve
                    </button>
                </form>
                <form method="POST" action="{{ route('admin.users.status', [$target->id, 'reject']) }}"
                      data-confirm="Reject the application of {{ $target->name }}? They will not be able to sign in.">
                    @csrf
                    <button type="submit" class="btn btn-outline-danger">Reject</button>
                </form>
            @elseif ($status === \App\Enums\UserStatus::Approved)
                <form method="POST" action="{{ route('admin.users.status', [$target->id, 'suspend']) }}"
                      data-confirm="Suspend {{ $target->name }}? They will be signed out and will not be able to sign in.">
                    @csrf
                    <button type="submit" class="btn btn-outline-danger" @disabled($suspendProblem !== null)>
                        <i class="bi bi-slash-circle me-1"></i> Suspend
                    </button>
                </form>
            @else
                <form method="POST" action="{{ route('admin.users.status', [$target->id, 'reactivate']) }}"
                      data-confirm="Reactivate {{ $target->name }}? They will be able to sign in again.">
                    @csrf
                    <button type="submit" class="btn btn-primary" @disabled($approvalProblems !== [])>
                        <i class="bi bi-arrow-counterclockwise me-1"></i> Reactivate
                    </button>
                </form>
            @endif
        </div>
    </div>

    @if ($status !== \App\Enums\UserStatus::Approved && $approvalProblems !== [])
        <div class="alert alert-warning mt-3 mb-0">
            <strong>Not ready to approve:</strong>
            <ul class="mb-0">
                @foreach ($approvalProblems as $problem)
                    <li>{{ ucfirst($problem) }}.</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($status === \App\Enums\UserStatus::Approved && $suspendProblem)
        <div class="alert alert-warning mt-3 mb-0">{{ $suspendProblem }}</div>
    @endif
</div>

@include('admin.users.partials.'.$role->value)
@endsection