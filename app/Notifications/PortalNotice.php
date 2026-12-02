<?php

namespace App\Notifications;

use App\Support\SystemSettings;
use Illuminate\Notifications\Notification;

/** One notification for the vendor, rider or admin portals, stored in the database. */
class PortalNotice extends Notification
{
    /**
     * @param  string  $url  A path inside this site, such as /vendor/orders/5 (never a full external address).
     * @param  string  $category  order | payment | available | announcement (controls the icon colour and rider alert limits)
     * @param  string|null  $jobKey  For "new job" alerts: which job it is about, such as order:12 or bfm:5
     */
    public function __construct(
        public readonly string $title,
        public readonly string $message,
        public readonly string $url,
        public readonly string $icon = 'bi-bell',
        public readonly string $category = 'order',
        public readonly ?string $jobKey = null,
    ) {
    }

    /** When an administrator switches notifications off, no channel is used and nothing is stored. */
    public function via(object $notifiable): array
    {
        return SystemSettings::notificationsEnabled() ? ['database'] : [];
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        $data = [
            'title' => $this->title,
            'message' => $this->message,
            'url' => $this->url,
            'icon' => $this->icon,
            'category' => $this->category,
        ];

        if ($this->jobKey !== null) {
            $data['job_key'] = $this->jobKey;
        }

        return $data;
    }
}