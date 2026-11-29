<?php

namespace App\Console\Commands;

use App\Enums\DocumentStatus;
use App\Enums\RiderDocumentType;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class RiderReviewDocument extends Command
{
    protected $signature = 'riders:review-document
        {email : The rider\'s email address}
        {type : government_id, drivers_license, or_cr, clearance, motorcycle_photo or authorization_letter}
        {status : approved, rejected or pending}
        {--note= : A short reason shown to the rider (for a rejection)}';

    protected $description = 'DEVELOPMENT ONLY: approve or reject a rider document (the admin screen replaces this in Phase 4)';

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('This development command is disabled in production.');

            return self::FAILURE;
        }

        $type = RiderDocumentType::tryFrom(Str::lower((string) $this->argument('type')));
        $status = DocumentStatus::tryFrom(Str::lower((string) $this->argument('status')));

        if (! $type || ! $status) {
            $this->error('Check the document type and use a status of approved, rejected or pending.');

            return self::FAILURE;
        }

        $rider = User::query()
            ->where('email', Str::lower(trim((string) $this->argument('email'))))
            ->where('role', UserRole::Rider->value)
            ->first();

        $document = $rider?->riderDocuments()->where('type', $type->value)->first();

        if (! $document) {
            $this->error('No such document was found for that rider.');

            return self::FAILURE;
        }

        $document->update([
            'status' => $status,
            'review_note' => $status === DocumentStatus::Rejected ? Str::limit((string) $this->option('note'), 250, '') : null,
            'reviewed_at' => $status === DocumentStatus::Pending ? null : now(),
        ]);

        $this->info("{$type->label()} of {$rider->email} is now {$status->label()}.");

        return self::SUCCESS;
    }
}