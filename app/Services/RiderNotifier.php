<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\BuyForMeRequest;
use App\Models\Order;
use App\Models\User;
use App\Notifications\PortalNotice;
use Illuminate\Notifications\DatabaseNotification;
use Throwable;

/**
 * Builds and sends the riders' notifications. A failure here is logged but never interrupts the
 * order or request that caused it.
 *
 * "New job" alerts are limited so a rider with many barangays is not flooded:
 *  - at most config('rider.max_unread_job_alerts') unread alerts at a time
 *  - none for jobs the rider cannot take (workload full, or no GCash number for Buy-for-Me)
 *  - never twice for the same job
 * Alerts are marked read for everybody as soon as the job is taken or cancelled.
 */
class RiderNotifier
{
    public function __construct(private readonly RiderWorkload $workload)
    {
    }

    // ----------------------------------------------------------- new job alerts

    public function deliveryAvailable(Order $order, ?int $exceptRiderId = null): void
    {
        $order->loadMissing(['vendorProfile', 'deliveryZone']);

        $this->alertRiders(
            (int) $order->delivery_zone_id,
            'order:'.$order->id,
            'New delivery available',
            ($order->vendorProfile?->business_name ?? 'A vendor').' → '.($order->deliveryZone?->zone_name ?? 'your area')
                .'. Delivery fee ₱'.number_format((float) $order->delivery_fee, 2).'.',
            route('rider.deliveries.index', ['tab' => 'available'], false),
            'bi-bag',
            false,
            $exceptRiderId,
        );
    }

    public function requestAvailable(BuyForMeRequest $request): void
    {
        $request->loadMissing('deliveryZone');

        $this->alertRiders(
            (int) $request->delivery_zone_id,
            'bfm:'.$request->id,
            'New Buy-for-Me request',
            $request->establishment_name.' → '.($request->deliveryZone?->zone_name ?? 'your area')
                .'. Delivery fee ₱'.number_format((float) $request->delivery_fee, 2).'.',
            route('rider.buyforme.index', ['tab' => 'available'], false),
            'bi-bag-heart',
            true,
            null,
        );
    }

    /** The job was taken or cancelled: its alerts are marked read for every rider. */
    public function retireAlerts(string $jobKey): void
    {
        try {
            DatabaseNotification::query()
                ->where('notifiable_type', (new User)->getMorphClass())
                ->whereNull('read_at')
                ->where('data', 'like', '%"job_key":"'.$jobKey.'"%')
                ->update(['read_at' => now()]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    // --------------------------------------------------------- notices to a rider

    public function deliveryCancelled(Order $order, User $rider): void
    {
        $this->send($rider, new PortalNotice(
            'Delivery cancelled',
            "{$order->order_number} was cancelled. You do not need to pick it up.",
            route('rider.deliveries.index', ['tab' => 'mine'], false),
            'bi-x-circle',
            'order'
        ));
    }

    public function advanceSubmitted(BuyForMeRequest $request): void
    {
        if (! $request->rider) {
            return;
        }

        $this->send($request->rider, new PortalNotice(
            'Advance payment sent',
            "The customer sent the advance for {$request->request_code}. Check your GCash account for ₱"
                .number_format($request->advanceCents() / 100, 2).', then confirm it.',
            route('rider.buyforme.show', $request->id, false),
            'bi-phone',
            'payment'
        ));
    }

    public function requestCancelled(BuyForMeRequest $request, User $rider): void
    {
        $this->send($rider, new PortalNotice(
            'Request cancelled',
            "The customer cancelled {$request->request_code}. You do not need to buy anything for it.",
            route('rider.buyforme.index', ['tab' => 'mine'], false),
            'bi-x-circle',
            'order'
        ));
    }

    // ------------------------------------------------------------------ helpers

    private function alertRiders(
        int $zoneId,
        string $jobKey,
        string $title,
        string $message,
        string $url,
        string $icon,
        bool $needsGcash,
        ?int $exceptRiderId,
    ): void {
        try {
            $riders = User::query()
                ->ofRole(UserRole::Rider)
                ->approved()
                ->whereHas('serviceZones', fn ($query) => $query->where('delivery_zones.id', $zoneId))
                ->when($needsGcash, fn ($query) => $query->whereNotNull('gcash_number')->where('gcash_number', '!=', ''))
                ->when($exceptRiderId, fn ($query, int $id) => $query->whereKeyNot($id))
                ->get();
        } catch (Throwable $e) {
            report($e);

            return;
        }

        $cap = max(1, (int) config('rider.max_unread_job_alerts', 5));

        foreach ($riders as $rider) {
            if (! $this->workload->hasRoom($rider)) {
                continue; // cannot take another job right now
            }

            if ($rider->unreadNotifications()->where('data', 'like', '%"job_key":"'.$jobKey.'"%')->exists()) {
                continue; // already alerted about this job
            }

            if ($rider->unreadNotifications()->where('data', 'like', '%"category":"available"%')->count() >= $cap) {
                continue; // do not flood this rider
            }

            $this->send($rider, new PortalNotice($title, $message, $url, $icon, 'available', $jobKey));
        }
    }

    private function send(User $rider, PortalNotice $notice): void
    {
        try {
            $rider->notify($notice);
        } catch (Throwable $e) {
            report($e);
        }
    }
}