<?php

namespace Database\Seeders;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * DEVELOPMENT ONLY. Creates clearly labelled SAMPLE orders (about 18 per sample vendor, spread over the last 70 days),
 * 8 sample customers and sample deliveries, so the administrator reports have something to show.
 * It writes the records directly, so it sends no notifications and touches no Suki Points.
 * Safe to run more than once: if the sample orders exist it does nothing. Sample customer password: Password1
 *
 * Run (after SampleVendorSeeder, BarangayZoneSeeder and SampleRiderSeeder):
 *   php artisan db:seed --class=SampleReportDataSeeder
 */
class SampleReportDataSeeder extends Seeder
{
    private const MARKER = 'Sample report data (seeded), Binalbagan';

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('Sample data is not allowed in production.');

            return;
        }

        $vendors = User::query()
            ->ofRole(UserRole::Vendor)->approved()->whereHas('vendorProfile')
            ->where('email', 'like', '%@sample.binalbaganeats.test')
            ->get();

        $zones = DeliveryZone::query()->active()->get()->values();

        if ($vendors->isEmpty() || $zones->isEmpty()) {
            $this->command?->error('Run SampleVendorSeeder and BarangayZoneSeeder first.');

            return;
        }

        if (Order::query()->where('delivery_address', self::MARKER)->exists()) {
            $this->command?->info('Sample report data already exists. Nothing was added.');

            return;
        }

        mt_srand(4242); // the same sample data every time

        $customers = collect(range(1, 8))->map(fn (int $n) => $this->customer($n))->values();
        $rider = User::query()->where('email', 'rider@sample.binalbaganeats.test')->first();

        DB::transaction(function () use ($vendors, $zones, $customers, $rider) {
            foreach ($vendors as $vendor) {
                $items = $vendor->menuItems()->where('is_available', true)->get()->values();

                if ($items->isEmpty()) {
                    continue;
                }

                for ($i = 0; $i < 18; $i++) {
                    $this->makeOrder($vendor, $items, $zones, $customers, $rider);
                }
            }
        });

        $this->command?->info('Sample report data was added.');
    }

    private function customer(int $n): User
    {
        $user = User::firstOrNew(['email' => "customer{$n}@sample.binalbaganeats.test"]);

        if (! $user->exists) {
            $joined = now()->subDays(mt_rand(5, 65));

            // role / status are not mass-assignable, so they are set explicitly.
            $user->forceFill([
                'name' => "Sample Customer {$n}",
                'phone' => sprintf('0917000%04d', $n),
                'role' => UserRole::Customer,
                'status' => UserStatus::Approved,
                'password' => 'Password1',
                'created_at' => $joined,
                'updated_at' => $joined,
            ])->save();
        }

        return $user;
    }

    private function makeOrder(User $vendor, Collection $items, Collection $zones, Collection $customers, ?User $rider): void
    {
        $now = now();

        $placed = $now->copy()->subDays(mt_rand(0, 69))->setTime(mt_rand(9, 20), mt_rand(0, 59), mt_rand(0, 59));
        if ($placed->greaterThan($now)) {
            $placed = $now->copy()->subMinutes(mt_rand(60, 240));
        }

        $roll = mt_rand(1, 100);
        $status = match (true) {
            $roll <= 78 => OrderStatus::Delivered,
            $roll <= 86 => OrderStatus::Cancelled,
            $roll <= 92 => OrderStatus::Declined,
            $roll <= 96 => OrderStatus::Preparing,
            default => OrderStatus::Pending,
        };

        $picked = [];
        $wanted = min(mt_rand(1, 3), $items->count());
        while (count($picked) < $wanted) {
            $picked[mt_rand(0, $items->count() - 1)] = mt_rand(1, 3);
        }

        $subtotalCents = 0;
        foreach ($picked as $index => $quantity) {
            $subtotalCents += (int) round(((float) $items[$index]->price) * 100) * $quantity;
        }

        $zone = $zones[mt_rand(0, $zones->count() - 1)];
        $feeCents = (int) round(((float) $zone->delivery_fee) * 100);

        $discountCents = 0;
        if ($subtotalCents >= 10000 && mt_rand(1, 100) <= 25) {
            $discountCents = min(mt_rand(10, 40) * 100, intdiv($subtotalCents, 2));
            $discountCents = intdiv($discountCents, 100) * 100;
        }

        $customer = $customers[mt_rand(0, $customers->count() - 1)];
        $method = mt_rand(1, 100) <= 45 ? PaymentMethod::Gcash : PaymentMethod::Cod;

        $order = Order::create([
            'order_number' => 'TMP-'.Str::random(20),
            'customer_id' => $customer->id,
            'vendor_id' => $vendor->id,
            'delivery_zone_id' => $zone->id,
            'delivery_address' => self::MARKER,
            'subtotal' => $this->money($subtotalCents),
            'delivery_fee' => $this->money($feeCents),
            'discount_amount' => $this->money($discountCents),
            'total_amount' => $this->money($subtotalCents + $feeCents - $discountCents),
            'order_status' => $status,
        ]);

        foreach ($picked as $index => $quantity) {
            $order->items()->create([
                'menu_item_id' => $items[$index]->id,
                'quantity' => $quantity,
                'unit_price' => $items[$index]->price,
            ]);
        }

        $paymentStatus = match (true) {
            $method === PaymentMethod::Cod => $status === OrderStatus::Delivered ? PaymentStatus::Paid : PaymentStatus::Pending,
            in_array($status, [OrderStatus::Delivered, OrderStatus::Preparing], true) => PaymentStatus::Verified,
            default => PaymentStatus::Submitted,
        };

        $order->payment()->create([
            'payment_method' => $method,
            'payment_status' => $paymentStatus,
            'transaction_reference' => $method === PaymentMethod::Gcash ? 'SMPL'.strtoupper(Str::random(10)) : null,
            'verified_by' => $paymentStatus === PaymentStatus::Verified ? $vendor->id : null,
            'verified_at' => $paymentStatus === PaymentStatus::Verified ? $placed->copy()->addMinutes(3) : null,
        ]);

        $steps = match ($status) {
            OrderStatus::Delivered => [['Pending', 0], ['Accepted', 5], ['Preparing', 12], ['Ready for Pickup', 30], ['On the Way', 36], ['Delivered', 55]],
            OrderStatus::Cancelled => [['Pending', 0], ['Cancelled', 8]],
            OrderStatus::Declined => [['Pending', 0], ['Declined', 4]],
            OrderStatus::Preparing => [['Pending', 0], ['Accepted', 5], ['Preparing', 12]],
            default => [['Pending', 0]],
        };

        $last = $placed;
        $deliveredAt = null;

        foreach ($steps as [$label, $minutes]) {
            $at = $placed->copy()->addMinutes($minutes);
            if ($at->greaterThan($now)) {
                $at = $now->copy();
            }

            DB::table('status_histories')->insert([
                'order_id' => $order->id,
                'status' => $label,
                'updated_by' => $label === 'Pending' ? $customer->id : $vendor->id,
                'created_at' => $at,
                'updated_at' => $at,
            ]);

            $last = $at;

            if ($label === 'Delivered') {
                $deliveredAt = $at;
            }
        }

        if ($deliveredAt && $rider) {
            DB::table('deliveries')->insert([
                'order_id' => $order->id,
                'rider_id' => $rider->id,
                'delivery_status' => 'Delivered',
                'assigned_at' => $placed->copy()->addMinutes(31),
                'delivered_at' => $deliveredAt,
                'created_at' => $placed->copy()->addMinutes(30),
                'updated_at' => $deliveredAt,
            ]);
        }

        DB::table('orders')->where('id', $order->id)->update([
            'order_number' => sprintf('BE-%06d', $order->id),
            'created_at' => $placed,
            'updated_at' => $last,
        ]);
    }

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}