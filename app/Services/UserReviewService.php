<?php

namespace App\Services;

use App\Enums\DocumentStatus;
use App\Enums\OrderStatus;
use App\Enums\RiderDocumentType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Exceptions\AdminActionException;
use App\Models\Order;
use App\Models\RiderDocument;
use App\Models\User;
use App\Notifications\PortalNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Every administrator decision about an account goes through here.
 *
 * - Administrator accounts can never be changed here (so no one can lock the admins out).
 * - A vendor needs a store profile; a rider needs every required document approved.
 * - A vendor with open orders or a rider with active jobs cannot be suspended.
 * - Rejecting or suspending ends all of the person's sessions immediately.
 * - Repeating an action that was already done is harmless.
 */
class UserReviewService
{
    public function __construct(
        private readonly RiderVerificationService $verification,
        private readonly RiderWorkload $workload,
    ) {
    }

    /** Pending or rejected/suspended -> approved (approve an application, or reactivate an account). */
    public function approve(User $target, User $admin): User
    {
        return DB::transaction(function () use ($target, $admin) {
            $locked = $this->lockManageable($target);

            if ($locked->status === UserStatus::Approved) {
                return $locked; // already done (for example a double click)
            }

            $problems = $this->approvalProblems($locked);

            if ($problems !== []) {
                throw new AdminActionException(
                    'This '.Str::lower($locked->role->label()).' cannot be approved yet: '.implode('; ', $problems).'.'
                );
            }

            $locked->status = UserStatus::Approved;
            $locked->save();

            if ($locked->isVendor()) {
                // Record which administrator approved the store.
                $locked->vendorProfile?->forceFill(['approved_by' => $admin->id])->save();
            }

            return $locked;
        });
    }

    /** Pending -> rejected (an application is turned down). */
    public function reject(User $target, User $admin): User
    {
        return DB::transaction(function () use ($target) {
            $locked = $this->lockManageable($target);

            if ($locked->status === UserStatus::Rejected) {
                return $locked;
            }

            if ($locked->status === UserStatus::Approved) {
                throw new AdminActionException('This account is already active. Use Suspend to block it.');
            }

            $locked->status = UserStatus::Rejected;
            $locked->save();

            $this->endSessions($locked);

            return $locked;
        });
    }

    /** Approved -> rejected (an active account is blocked). Not allowed while the person has work in progress. */
    public function suspend(User $target, User $admin): User
    {
        return DB::transaction(function () use ($target) {
            $locked = $this->lockManageable($target);

            if ($locked->status === UserStatus::Rejected) {
                return $locked;
            }

            if ($locked->status === UserStatus::Pending) {
                throw new AdminActionException('This account is waiting for approval. Use Reject to turn the application down.');
            }

            if ($problem = $this->suspendProblem($locked)) {
                throw new AdminActionException($problem);
            }

            $locked->status = UserStatus::Rejected;
            $locked->save();

            $this->endSessions($locked);

            return $locked;
        });
    }

    /**
     * Approves or rejects ONE rider document. A rejection needs a reason, which the rider sees.
     *
     * @throws AdminActionException
     */
    public function reviewDocument(User $rider, RiderDocumentType $type, User $admin, bool $approve, ?string $note): RiderDocument
    {
        if (! $rider->isRider()) {
            throw new AdminActionException('Only rider documents can be reviewed here.');
        }

        $note = $note !== null ? Str::limit(trim($note), 250, '') : null;

        if (! $approve && blank($note)) {
            throw new AdminActionException('Give a short reason so the rider knows what to fix.');
        }

        return DB::transaction(function () use ($rider, $type, $admin, $approve, $note) {
            $document = RiderDocument::query()
                ->where('user_id', $rider->id)
                ->where('type', $type->value)
                ->lockForUpdate()
                ->first();

            if (! $document) {
                throw new AdminActionException("{$type->label()} has not been uploaded.");
            }

            $document->update([
                'status' => $approve ? DocumentStatus::Approved : DocumentStatus::Rejected,
                'review_note' => $approve ? null : $note,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            if (! $approve) {
                DB::afterCommit(fn () => $this->notifyRider($rider, new PortalNotice(
                    'Document needs attention',
                    "{$type->label()} was rejected: {$note} Please upload a new one.",
                    route('rider.verification.show', [], false),
                    'bi-file-earmark-x',
                    'order'
                )));
            }

            return $document;
        });
    }

    // ---------------------------------------------------------- checks used by the screens

    /**
     * What stands in the way of approving this account (empty = it can be approved).
     *
     * @return array<int, string>
     */
    public function approvalProblems(User $user): array
    {
        if ($user->isVendor()) {
            return $user->vendorProfile()->exists() ? [] : ['the store profile is missing'];
        }

        if (! $user->isRider()) {
            return [];
        }

        $summary = $this->verification->summary($user->fresh());
        $problems = [];

        if ($summary['profile'] === null) {
            $problems[] = 'the personal and vehicle details are missing';
        } elseif (blank($summary['profile']->profile_photo)) {
            $problems[] = 'the profile photo is missing';
        }

        foreach ($summary['required'] as $type) {
            $document = $summary['documents']->get($type->value);

            if (! $document) {
                $problems[] = $type->label().' is missing';
            } elseif ($document->status !== DocumentStatus::Approved) {
                $problems[] = $type->label().' is '.Str::lower($document->status->label());
            }
        }

        return $problems;
    }

    /** Open orders of a vendor, or active jobs of a rider. */
    public function activeWork(User $user): int
    {
        return match (true) {
            $user->isVendor() => Order::query()
                ->where('vendor_id', $user->id)
                ->whereIn('order_status', OrderStatus::activeValues())
                ->count(),
            $user->isRider() => $this->workload->activeCount($user),
            default => 0,
        };
    }

    /** The reason this account cannot be suspended right now, or null if it can. */
    public function suspendProblem(User $user): ?string
    {
        $count = $this->activeWork($user);

        if ($count === 0) {
            return null;
        }

        return $user->isVendor()
            ? "This vendor has {$count} open ".Str::plural('order', $count).'. Wait until they are finished or cancelled before suspending the account.'
            : "This rider has {$count} active ".Str::plural('job', $count).' (deliveries and Buy-for-Me requests). Wait until they are finished before suspending the account.';
    }

    // ----------------------------------------------------------------------- helpers

    /** Locks the account row. Administrator accounts are never allowed through. */
    private function lockManageable(User $target): User
    {
        if ($target->role === UserRole::Admin) {
            throw new AdminActionException('Administrator accounts cannot be changed from this screen.');
        }

        return User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
    }

    private function endSessions(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();

        $user->forceFill(['remember_token' => Str::random(60)])->save();
    }

    private function notifyRider(User $rider, PortalNotice $notice): void
    {
        try {
            $rider->notify($notice);
        } catch (Throwable $e) {
            report($e); // a notification problem must never undo the review
        }
    }
}