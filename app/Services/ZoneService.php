<?php

namespace App\Services;

use App\Exceptions\AdminActionException;
use App\Models\DeliveryZone;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Delivery zones (one per barangay). Zones are never deleted, because orders and requests point to them.
 * A fee change applies to NEW orders and requests only: existing ones keep the fee they were created with.
 */
class ZoneService
{
    /** @param array<string, mixed> $data Validated form data. */
    public function create(array $data): DeliveryZone
    {
        return DeliveryZone::create($this->values($data));
    }

    /**
     * Renaming also updates customers' "preferred barangay", which is stored by name.
     *
     * @param array<string, mixed> $data Validated form data.
     *
     * @throws AdminActionException
     */
    public function update(DeliveryZone $zone, array $data): DeliveryZone
    {
        return DB::transaction(function () use ($zone, $data) {
            $locked = DeliveryZone::query()->whereKey($zone->id)->lockForUpdate()->firstOrFail();
            $oldName = $locked->zone_name;

            if (! $data['is_active'] && $locked->is_active) {
                $this->assertCanDeactivate($locked);
            }

            $locked->update($this->values($data));

            if ($oldName !== $locked->zone_name) {
                User::query()
                    ->where('preferred_delivery_area', $oldName)
                    ->update(['preferred_delivery_area' => $locked->zone_name]);
            }

            return $locked;
        });
    }

    /** Switching a zone to the state it is already in is harmless. @throws AdminActionException */
    public function setActive(DeliveryZone $zone, bool $active): DeliveryZone
    {
        return DB::transaction(function () use ($zone, $active) {
            $locked = DeliveryZone::query()->whereKey($zone->id)->lockForUpdate()->firstOrFail();

            if ($locked->is_active === $active) {
                return $locked;
            }

            if (! $active) {
                $this->assertCanDeactivate($locked);
            }

            $locked->update(['is_active' => $active]);

            return $locked;
        });
    }

    /** Ordering must never be shut off by accident, so at least one zone stays active. */
    private function assertCanDeactivate(DeliveryZone $zone): void
    {
        $activeIds = DeliveryZone::query()->active()->lockForUpdate()->pluck('id');

        if ($activeIds->count() <= 1 && $activeIds->contains($zone->id)) {
            throw new AdminActionException(
                'This is the only active zone. Keep at least one zone active, otherwise customers cannot order. Activate another zone first.'
            );
        }
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function values(array $data): array
    {
        return [
            'zone_name' => $data['zone_name'],
            'distance_range' => $data['distance_range'] ?? null,
            'delivery_fee' => $data['delivery_fee'],
            'estimated_travel_time' => (int) $data['estimated_travel_time'],
            'is_active' => (bool) $data['is_active'],
        ];
    }
}