<?php

namespace App\Services;

use App\Enums\BuyForMeStatus;
use App\Enums\DeliveryStatus;
use App\Models\BuyForMeRequest;
use App\Models\Delivery;
use App\Models\User;

/**
 * How much a rider is working on right now. Food deliveries and Buy-for-Me requests count together
 * against one limit (config/rider.php).
 */
class RiderWorkload
{
    public function limit(): int
    {
        return max(1, (int) config('rider.max_active_deliveries', 3));
    }

    public function activeCount(User $rider): int
    {
        $food = Delivery::query()
            ->where('rider_id', $rider->id)
            ->whereIn('delivery_status', [
                DeliveryStatus::Accepted->value,
                DeliveryStatus::PickedUp->value,
                DeliveryStatus::OnTheWay->value,
            ])
            ->count();

        $requests = BuyForMeRequest::query()
            ->where('rider_id', $rider->id)
            ->whereIn('request_status', [
                BuyForMeStatus::Accepted->value,
                BuyForMeStatus::AwaitingAdvance->value,
                BuyForMeStatus::Purchasing->value,
                BuyForMeStatus::OnTheWay->value,
            ])
            ->count();

        return $food + $requests;
    }

    public function hasRoom(User $rider): bool
    {
        return $this->activeCount($rider) < $this->limit();
    }
}