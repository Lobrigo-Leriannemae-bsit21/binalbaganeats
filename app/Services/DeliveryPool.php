<?php

namespace App\Services;

use App\Enums\BuyForMeStatus;
use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Models\BuyForMeRequest;
use App\Models\Delivery;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** The jobs a rider is allowed to see and accept: untaken, in a barangay they serve. */
class DeliveryPool
{
    /** Food deliveries: ready for pickup, untaken. @return Builder<Delivery> */
    public function forRider(User $rider): Builder
    {
        $zoneIds = $rider->serviceZones()->pluck('delivery_zones.id')->all();

        return Delivery::query()
            ->whereNull('rider_id')
            ->where('delivery_status', DeliveryStatus::ReadyForPickup->value)
            ->whereHas('order', fn (Builder $query) => $query
                ->where('order_status', OrderStatus::ReadyForPickup->value)
                ->whereIn('delivery_zone_id', $zoneIds));
    }

    public function count(User $rider): int
    {
        return $this->forRider($rider)->count();
    }

    /** Buy-for-Me requests: open, untaken. @return Builder<BuyForMeRequest> */
    public function requestsForRider(User $rider): Builder
    {
        $zoneIds = $rider->serviceZones()->pluck('delivery_zones.id')->all();

        return BuyForMeRequest::query()
            ->whereNull('rider_id')
            ->where('request_status', BuyForMeStatus::Open->value)
            ->whereIn('delivery_zone_id', $zoneIds);
    }

    public function requestCount(User $rider): int
    {
        return $this->requestsForRider($rider)->count();
    }
}