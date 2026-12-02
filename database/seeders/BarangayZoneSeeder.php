<?php

namespace Database\Seeders;

use App\Models\DeliveryZone;
use Illuminate\Database\Seeder;

/**
 * Creates one delivery zone per barangay of Binalbagan and switches off the three
 * placeholder zones from Phase 1C (they are deactivated, not deleted, because earlier
 * test orders still point to them).
 *
 * Safe to run more than once: zones that already exist are never changed, so fees you
 * edit later are not overwritten.
 *
 * Run with:  php artisan db:seed --class=BarangayZoneSeeder
 */
class BarangayZoneSeeder extends Seeder
{
    public function run(): void
    {
        // barangay, distance, delivery fee (PHP), travel time (minutes)
        $barangays = [
            ['Amontay', '33 km', 185.00, 56],
            ['Bagroy', '9.3 km', 70.00, 14],
            ['Bi-ao', '23 km', 135.00, 41],
            ['Canmoros', '2.6 km', 35.00, 10],
            ['Enclaro', '1.6 km', 30.00, 5],
            ['Marina', '6.5 km', 55.00, 10],
            ['Paglaum', '0.95 km', 25.00, 3],
            ['Payao', '12 km', 80.00, 19],
            ['Progreso', '1.8 km', 30.00, 7],
            ['San Jose', '4.8 km', 45.00, 9],
            ['San Juan', '8.2 km', 65.00, 15],
            ['San Pedro', '1.2 km', 25.00, 4],
            ['San Teodoro', '0.85 km', 25.00, 3],
            ['San Vicente', '1.9 km', 30.00, 6],
            ['Santo Rosario', '1.1 km', 25.00, 4],
            ['Santol', '27 km', 155.00, 42],
        ];

        foreach ($barangays as [$name, $distance, $fee, $minutes]) {
            DeliveryZone::firstOrCreate(
                ['zone_name' => 'Brgy. '.$name],
                [
                    'distance_range' => $distance,
                    'delivery_fee' => $fee,
                    'estimated_travel_time' => $minutes,
                    'is_active' => true,
                ]
            );
        }

        // Switch off the Phase 1C placeholder zones.
        DeliveryZone::query()
            ->whereIn('zone_name', [
                'Zone 1 - Brgy. San Pedro & Poblacion Core',
                'Zone 2 - Nearby Barangays',
                'Zone 3 - Outer Barangays',
            ])
            ->update(['is_active' => false]);

        $this->command?->info('Barangay delivery zones are ready ('.count($barangays).' zones).');
    }
}