<?php

namespace App\Services;

use App\Enums\BuyForMeStatus;
use App\Enums\DeliveryStatus;
use App\Enums\DocumentStatus;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Order;
use App\Models\RiderDocument;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Platform-wide numbers for the administrator dashboard. Everything is counted from real records.
 * Money is returned in whole centavos (integers). "Sales" means the food subtotal of Delivered
 * orders (the delivery fee is shown separately), the same rule the vendor dashboard uses.
 */
class AdminStatsService
{
    /** @return array<string, int> */
    public function summary(): array
    {
        // Orders by status
        $orderCounts = DB::table('orders')
            ->selectRaw('order_status, COUNT(*) as total')
            ->groupBy('order_status')
            ->pluck('total', 'order_status');

        $orders = fn (OrderStatus ...$statuses) => (int) collect($statuses)
            ->sum(fn (OrderStatus $status) => $orderCounts[$status->value] ?? 0);

        $delivered = DB::table('orders')
            ->where('order_status', OrderStatus::Delivered->value)
            ->selectRaw('COALESCE(SUM(subtotal), 0) as food, COALESCE(SUM(delivery_fee), 0) as fees')
            ->first();

        // Accounts by role and status
        $userCounts = DB::table('users')
            ->selectRaw('role, status, COUNT(*) as total')
            ->groupBy('role', 'status')
            ->get();

        $users = fn (UserRole $role, ?UserStatus $status = null) => (int) $userCounts
            ->where('role', $role->value)
            ->when($status, fn ($rows) => $rows->where('status', $status->value))
            ->sum('total');

        // Food deliveries by status
        $deliveryCounts = DB::table('deliveries')
            ->selectRaw('delivery_status, COUNT(*) as total')
            ->groupBy('delivery_status')
            ->pluck('total', 'delivery_status');

        $deliveries = fn (DeliveryStatus ...$statuses) => (int) collect($statuses)
            ->sum(fn (DeliveryStatus $status) => $deliveryCounts[$status->value] ?? 0);

        // Buy-for-Me requests by status
        $requestCounts = DB::table('buy_for_me_requests')
            ->selectRaw('request_status, COUNT(*) as total')
            ->groupBy('request_status')
            ->pluck('total', 'request_status');

        $requests = fn (BuyForMeStatus ...$statuses) => (int) collect($statuses)
            ->sum(fn (BuyForMeStatus $status) => $requestCounts[$status->value] ?? 0);

        return [
            'orders_total' => (int) $orderCounts->sum(),
            'orders_pending' => $orders(OrderStatus::Pending),
            'orders_in_progress' => $orders(OrderStatus::Accepted, OrderStatus::Preparing, OrderStatus::ReadyForPickup, OrderStatus::OnTheWay),
            'orders_completed' => $orders(OrderStatus::Delivered),
            'orders_closed' => $orders(OrderStatus::Declined, OrderStatus::Cancelled),

            'sales_cents' => $this->cents($delivered->food),
            'fees_cents' => $this->cents($delivered->fees),

            'users_total' => (int) $userCounts->where('role', '!=', UserRole::Admin->value)->sum('total'),
            'customers' => $users(UserRole::Customer),
            'vendors' => $users(UserRole::Vendor, UserStatus::Approved),
            'vendors_pending' => $users(UserRole::Vendor, UserStatus::Pending),
            'riders' => $users(UserRole::Rider, UserStatus::Approved),
            'riders_pending' => $users(UserRole::Rider, UserStatus::Pending),
            'documents_pending' => RiderDocument::query()->where('status', DocumentStatus::Pending->value)->count(),

            'deliveries_waiting' => $deliveries(DeliveryStatus::ReadyForPickup),
            'deliveries_active' => $deliveries(DeliveryStatus::Accepted, DeliveryStatus::PickedUp, DeliveryStatus::OnTheWay),
            'deliveries_done' => $deliveries(DeliveryStatus::Delivered),

            'requests_total' => (int) $requestCounts->sum(),
            'requests_open' => $requests(BuyForMeStatus::Open),
            'requests_active' => $requests(BuyForMeStatus::Accepted, BuyForMeStatus::AwaitingAdvance, BuyForMeStatus::Purchasing, BuyForMeStatus::OnTheWay),
            'requests_done' => $requests(BuyForMeStatus::Delivered),
        ];
    }

    /**
     * Orders PLACED per day (last 7 days) or per week of the month (this month).
     *
     * @return array{title: string, total: int, bars: array<int, array{label: string, full: string, count: int, percent: int}>}
     */
    public function ordersSeries(string $period): array
    {
        $today = CarbonImmutable::today();
        $bars = [];

        if ($period === 'week') {
            $start = $today->subDays(6)->startOfDay();

            $rows = DB::table('orders')
                ->whereBetween('created_at', [$start, $today->endOfDay()])
                ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
                ->groupBy('day')
                ->pluck('total', 'day');

            for ($i = 0; $i < 7; $i++) {
                $date = $start->addDays($i);

                $bars[] = [
                    'label' => $date->format('D'),
                    'full' => $date->format('l, M j'),
                    'count' => (int) ($rows[$date->toDateString()] ?? 0),
                    'percent' => 0,
                ];
            }

            $title = 'Last 7 days';
        } else {
            $start = $today->startOfMonth();

            $rows = DB::table('orders')
                ->whereBetween('created_at', [$start, $today->endOfDay()])
                ->selectRaw('FLOOR((DAY(created_at) - 1) / 7) + 1 as wk, COUNT(*) as total')
                ->groupBy('wk')
                ->pluck('total', 'wk');

            $weeks = (int) ceil($today->day / 7);

            for ($week = 1; $week <= $weeks; $week++) {
                $from = ($week - 1) * 7 + 1;
                $to = min($week * 7, $today->daysInMonth);

                $bars[] = [
                    'label' => 'Week '.$week,
                    'full' => 'Week '.$week.' ('.$start->format('M').' '.$from.'–'.$to.')',
                    'count' => (int) ($rows[$week] ?? 0),
                    'percent' => 0,
                ];
            }

            $title = $today->format('F Y');
        }

        $max = max(array_column($bars, 'count'));

        foreach ($bars as &$bar) {
            $bar['percent'] = ($max > 0 && $bar['count'] > 0) ? max(4, (int) round($bar['count'] / $max * 100)) : 0;
        }
        unset($bar);

        return [
            'title' => $title,
            'total' => (int) array_sum(array_column($bars, 'count')),
            'bars' => $bars,
        ];
    }

    /** @return Collection<int, Order> */
    public function recentOrders(int $limit = 8): Collection
    {
        return Order::query()
            ->with(['customer:id,name', 'vendorProfile:id,user_id,business_name'])
            ->withSum('items', 'quantity')
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /** Vendors and riders waiting for approval, newest first. @return Collection<int, User> */
    public function pendingApplications(int $limit = 6): Collection
    {
        return User::query()
            ->whereIn('role', [UserRole::Vendor->value, UserRole::Rider->value])
            ->where('status', UserStatus::Pending->value)
            ->with('vendorProfile:id,user_id,business_name')
            ->withCount('riderDocuments')
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    private function cents(mixed $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}