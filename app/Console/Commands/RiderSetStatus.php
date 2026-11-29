<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\RiderVerificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class RiderSetStatus extends Command
{
    protected $signature = 'riders:set-status
        {email : The rider\'s email address}
        {status : approved, pending or rejected}';

    protected $description = 'DEVELOPMENT ONLY: approve, reject or reset a rider application (the admin screen replaces this in Phase 4)';

    public function handle(RiderVerificationService $verification): int
    {
        if (app()->isProduction()) {
            $this->error('This development command is disabled in production.');

            return self::FAILURE;
        }

        $status = UserStatus::tryFrom(Str::lower((string) $this->argument('status')));

        if (! $status) {
            $this->error('Status must be approved, pending or rejected.');

            return self::FAILURE;
        }

        $rider = User::query()
            ->where('email', Str::lower(trim((string) $this->argument('email'))))
            ->where('role', UserRole::Rider->value)
            ->first();

        if (! $rider) {
            $this->error('No rider account was found with that email.');

            return self::FAILURE;
        }

        $rider->status = $status;
        $rider->save();

        $this->info("{$rider->email} is now {$status->label()}.");

        if ($status === UserStatus::Approved) {
            $summary = $verification->summary($rider->fresh());

            if ($summary['state'] === 'incomplete') {
                $this->warn('Warning: this rider\'s verification is incomplete'
                    .($summary['missing']->isNotEmpty()
                        ? ' (missing: '.$summary['missing']->map(fn ($type) => $type->label())->implode(', ').')'
                        : '')
                    .'. The admin app will require complete documents before approval.');
            }
        }

        return self::SUCCESS;
    }
}