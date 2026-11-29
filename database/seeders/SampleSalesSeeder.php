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
 * DEVELOPMENT ONLY. Creates about 45 clearly labelled SAMPLE orders for Juan's Kusina over the
 * last 70 days (plus 8 sample customers) so the vendor reports have something to show.
 * It writes the records directly, so it does not send notifications or touch Suki Points.
 * Safe to run more than once: if the sample orders exist it does nothing.
 * Sample customer password: Password1
 *
 * Run with:  php artisan db:seed --class=SampleSalesSeeder
 * (run SampleVendorSeeder and BarangayZoneSeeder first)
 */
class SampleSalesSeeder extends Seeder
{
    private const MARKER = 'Sample address (seeded), Binalbagan';

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('Sample data is not allowed in production.');

            return;
        }

        $vendor = User::query()->where('email', 'juan@sample.binalbaganeats.test')->first();

        if (! $vendor || ! $vendor->vendorProfile) {
            $this->command?->error('Juan\'s Kusina was not found. Run: php artisan db:seed --class=SampleVendorSeeder');

            return;
        }

        $items = $vendor->menuItems()->where('is_available', true)->get()->values();
        $zones = DeliveryZone::query()->active()->get()->values();

        if ($items->isEmpty() || $zones->isEmpty()) {
            $this->command?->error('Juan needs menu items and active delivery zones. Run the sample vendor and barangay zone seeders first.');

            return;
        }

        if (Order::query()->where('vendor_id', $vendor->id)->where('delivery_address', self::MARKER)->exists()) {
            $this->command?->info('Sample orders already exist. Nothing was added.');

            return;
        }

        mt_srand(2026); // the same sample data every time

        $customers = collect(range(1, 8))->map(fn (int $n) => $this->customer($n))->values();

        DB::transaction(function () use ($vendor, $items, $zones, $customers) {
            for ($i = 1; $i <= 45; $i++) {
                $this->makeOrder($vendor, $items, $zones, $customers);
            }
        });

        $this->command?->info('45 sample orders were added for Juan\'s Kusina.');
    }

    private function customer(int $n): User
    {
        $user = User::firstOrNew(['email' => "customer{$n}@sample.binalbaganeats.test"]);

        if (! $user->exists) {
            // role / status are not mass-assignable, so they are set explicitly.
            $user->forceFill([
                'name' => "Sample Customer {$n}",
                'phone' => sprintf('0917000%04d', $n),
                'role' => UserRole::Customer,
                'status' => UserStatus::Approved,
                'password' => 'Password1',
            ])->save();
        }

        return $user;
    }

    private function makeOrder(User $vendor, Collection $items, Collection $zones, Collection $customers): void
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

        // One to three different dishes, one to three of each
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

        // Sometimes a Suki Points discount (whole pesos, never more than half of the food)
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

        // The history, with believable times (never in the future)
        $steps = match ($status) {
            OrderStatus::Delivered => [['Pending', 0], ['Accepted', 5], ['Preparing', 12], ['Ready for Pickup', 30], ['On the Way', 36], ['Delivered', 55]],
            OrderStatus::Cancelled => [['Pending', 0], ['Cancelled', 8]],
            OrderStatus::Declined => [['Pending', 0], ['Declined', 4]],
            OrderStatus::Preparing => [['Pending', 0], ['Accepted', 5], ['Preparing', 12]],
            default => [['Pending', 0]],
        };

        $last = $placed;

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