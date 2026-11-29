<?php

namespace App\Services;

use App\Enums\BuyForMeStatus;
use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Models\BuyForMeRequest;
use App\Models\Delivery;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Dashboard numbers for ONE rider. Every query is limited to that rider's own work.
 * Food deliveries and Buy-for-Me requests are counted together.
 */
class RiderStatsService
{
    /**
     * @return array<string, int>
     */
    public function summary(User $rider): array
    {
        $deliveries = fn () => Delivery::query()->where('rider_id', $rider->id);
        $requests = fn () => BuyForMeRequest::query()->where('rider_id', $rider->id);

        // Accepted but not on the road yet
        $assigned = $deliveries()->where('delivery_status', DeliveryStatus::Accepted->value)->count()
            + $requests()->whereIn('request_status', $this->values([
                BuyForMeStatus::Accepted, BuyForMeStatus::AwaitingAdvance, BuyForMeStatus::Purchasing,
            ]))->count();

        // Picked up or on the way
        $ongoing = $deliveries()->whereIn('delivery_status', $this->values([DeliveryStatus::PickedUp, DeliveryStatus::OnTheWay]))->count()
            + $requests()->where('request_status', BuyForMeStatus::OnTheWay->value)->count();

        $completed = $deliveries()->where('delivery_status', DeliveryStatus::Delivered->value)->count()
            + $requests()->where('request_status', BuyForMeStatus::Delivered->value)->count();

        $completedToday = $deliveries()->where('delivery_status', DeliveryStatus::Delivered->value)->whereDate('delivered_at', today())->count()
            + $requests()->where('request_status', BuyForMeStatus::Delivered->value)->whereDate('updated_at', today())->count();

        // What is waiting in the barangays this rider serves (not yet taken by anyone)
        $zoneIds = $rider->serviceZones()->pluck('delivery_zones.id')->all();

        $openFood = Delivery::query()
            ->whereNull('rider_id')
            ->where('delivery_status', DeliveryStatus::ReadyForPickup->value)
            ->whereHas('order', fn ($query) => $query
                ->where('order_status', OrderStatus::ReadyForPickup->value)
                ->whereIn('delivery_zone_id', $zoneIds))
            ->count();

        $openRequests = BuyForMeRequest::query()
            ->whereNull('rider_id')
            ->where('request_status', BuyForMeStatus::Open->value)
            ->whereIn('delivery_zone_id', $zoneIds)
            ->count();

        return [
            'assigned' => $assigned,
            'ongoing' => $ongoing,
            'completed' => $completed,
            'completed_today' => $completedToday,
            'active' => $assigned + $ongoing,
            'limit' => max(1, (int) config('rider.max_active_deliveries', 3)),
            'open_food' => $openFood,
            'open_requests' => $openRequests,
            'zone_count' => count($zoneIds),
        ];
    }

    /**
     * The rider's current work, newest activity first. Only the barangay is shown here:
     * customer names, phone numbers and addresses stay on the assigned job's own page.
     *
     * @return Collection<int, array{type: string, icon: string, code: string, from: string, to: string, label: string, badge: string, at: int, url: string}>
     */
    public function activeJobs(User $rider, int $limit = 8): Collection
    {
        $food = Delivery::query()
            ->where('rider_id', $rider->id)
            ->whereIn('delivery_status', $this->values([DeliveryStatus::Accepted, DeliveryStatus::PickedUp, DeliveryStatus::OnTheWay]))
            ->with(['order.vendorProfile', 'order.deliveryZone'])
            ->latest('updated_at')
            ->limit($limit)
            ->get()
            ->map(fn (Delivery $delivery) => [
                'type' => 'Food order',
                'icon' => 'bi-bag',
                'code' => (string) $delivery->order?->order_number,
                'from' => $delivery->order?->vendorProfile?->business_name ?? 'Vendor',
                'to' => $delivery->order?->deliveryZone?->zone_name ?? '—',
                'label' => $delivery->delivery_status->label(),
                'badge' => $delivery->delivery_status->badgeClass(),
                'at' => $delivery->updated_at?->timestamp ?? 0,
                'url' => route('rider.deliveries.show', $delivery->id),
            ]);

        $requests = BuyForMeRequest::query()
            ->where('rider_id', $rider->id)
            ->whereIn('request_status', $this->values([
                BuyForMeStatus::Accepted, BuyForMeStatus::AwaitingAdvance, BuyForMeStatus::Purchasing, BuyForMeStatus::OnTheWay,
            ]))
            ->with('deliveryZone')
            ->latest('updated_at')
            ->limit($limit)
            ->get()
            ->map(fn (BuyForMeRequest $request) => [
                'type' => 'Buy-for-Me',
                'icon' => 'bi-bag-heart',
                'code' => $request->request_code,
                'from' => $request->establishment_name,
                'to' => $request->deliveryZone?->zone_name ?? '—',
                'label' => $request->request_status->label(),
                'badge' => $request->request_status->badgeClass(),
                'at' => $request->updated_at?->timestamp ?? 0,
                'url' => route('rider.buyforme.show', $request->id),
            ]);

        return $food->concat($requests)->sortByDesc('at')->take($limit)->values();
    }

    /**
     * @param  array<int, \BackedEnum>  $cases
     * @return array<int, string>
     */
    private function values(array $cases): array
    {
        return array_map(fn ($case) => $case->value, $cases);
    }
}