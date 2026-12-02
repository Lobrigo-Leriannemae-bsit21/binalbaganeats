<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Exceptions\AdminActionException;
use App\Models\Broadcast;
use App\Models\User;
use App\Notifications\PortalNotice;
use App\Support\SystemSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Announcements from an administrator. They are in-app notices (the notification bell) sent to APPROVED accounts only.
 * The link on every notice is fixed in code (each role's own notifications page), never typed by the administrator.
 */
class BroadcastService
{
    public const AUDIENCES = [
        'customers' => 'All customers',
        'vendors' => 'All vendors',
        'riders' => 'All riders',
        'everyone' => 'Everyone (customers, vendors and riders)',
    ];

    /** @return array<int, array{0: UserRole, 1: string}> */
    private function targets(string $audience): array
    {
        $all = [
            'customers' => [UserRole::Customer, route('notifications.index', [], false)],
            'vendors' => [UserRole::Vendor, route('vendor.notifications.index', [], false)],
            'riders' => [UserRole::Rider, route('rider.notifications.index', [], false)],
        ];

        return $audience === 'everyone' ? array_values($all) : [$all[$audience]];
    }

    public function recipientCount(string $audience): int
    {
        return (int) collect($this->targets($audience))
            ->sum(fn (array $target) => User::query()->ofRole($target[0])->approved()->count());
    }

    /** @throws AdminActionException */
    public function send(User $admin, string $audience, string $title, string $message): Broadcast
    {
        if (! SystemSettings::notificationsEnabled()) {
            throw new AdminActionException('Notifications are switched off in System settings, so nothing can be sent.');
        }

        if (! array_key_exists($audience, self::AUDIENCES)) {
            throw new AdminActionException('Choose who should receive the message.');
        }

        if ($this->recipientCount($audience) === 0) {
            throw new AdminActionException('There is nobody in that group yet, so there is nobody to send this to.');
        }

        $duplicate = Broadcast::query()
            ->where('sent_by', $admin->id)
            ->where('audience', $audience)
            ->where('title', $title)
            ->where('message', $message)
            ->where('created_at', '>=', now()->subMinutes(10))
            ->exists();

        if ($duplicate) {
            throw new AdminActionException('This exact message was already sent to that group in the last 10 minutes.');
        }

        return DB::transaction(function () use ($admin, $audience, $title, $message) {
            $broadcast = Broadcast::create([
                'sent_by' => $admin->id,
                'title' => $title,
                'message' => $message,
                'audience' => $audience,
                'recipients_count' => 0,
            ]);

            $sent = 0;

            foreach ($this->targets($audience) as [$role, $url]) {
                User::query()->ofRole($role)->approved()->chunkById(200, function ($users) use (&$sent, $title, $message, $url) {
                    Notification::send($users, new PortalNotice($title, $message, $url, 'bi-megaphone', 'announcement'));

                    $sent += $users->count();
                });
            }

            $broadcast->update(['recipients_count' => $sent]);

            Log::info('Administrator sent an announcement', [
                'broadcast' => $broadcast->id, 'audience' => $audience, 'recipients' => $sent, 'admin_id' => $admin->id,
            ]);

            return $broadcast;
        });
    }
}