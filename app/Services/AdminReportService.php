<?php

namespace App\Services;

use App\Enums\BuyForMeStatus;
use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\ReportRange;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

/**
 * Platform-wide report numbers for administrators. Money is returned in whole centavos (integers).
 *
 * Sales are dated by the moment an order was DELIVERED. The order, user and vendor "received" figures use the
 * moment an order was PLACED (or an account was created). There is no platform fee in the system, so the reports
 * show food sales (the vendors'), delivery fees (paid out to riders) and Suki discounts (paid by BinalbaganEats).
 */
class AdminReportService
{
    /** Delivered orders delivered inside the range (one row per order). */
    private function deliveredQuery(ReportRange $range): Builder
    {
        return DB::table('orders')
            ->join('status_histories as dh', function ($join) {
                $join->on('dh.order_id', '=', 'orders.id')
                    ->where('dh.status', '=', OrderStatus::Delivered->value);
            })
            ->join('payments', 'payments.order_id', '=', 'orders.id')
            ->where('orders.order_status', OrderStatus::Delivered->value)
            ->whereBetween('dh.created_at', [$range->start, $range->end]);
    }

    /** Orders placed inside the range. */
    private function placedQuery(ReportRange $range): Builder
    {
        return DB::table('orders')->whereBetween('orders.created_at', [$range->start, $range->end]);
    }

    // ------------------------------------------------------------------- sales

    /** @return array<string, int> Money values are centavos. */
    public function sales(ReportRange $range): array
    {
        $gcash = PaymentMethod::Gcash->value;
        $cod = PaymentMethod::Cod->value;

        $row = $this->deliveredQuery($range)
            ->selectRaw('COUNT(*) as orders_count')
            ->selectRaw('COALESCE(SUM(orders.subtotal), 0) as food')
            ->selectRaw('COALESCE(SUM(orders.delivery_fee), 0) as fees')
            ->selectRaw('COALESCE(SUM(orders.discount_amount), 0) as discounts')
            ->selectRaw('COALESCE(SUM(orders.total_amount), 0) as paid')
            ->selectRaw('COALESCE(SUM(CASE WHEN payments.payment_method = ? THEN 1 ELSE 0 END), 0) as gcash_orders', [$gcash])
            ->selectRaw('COALESCE(SUM(CASE WHEN payments.payment_method = ? THEN orders.total_amount ELSE 0 END), 0) as gcash_paid', [$gcash])
            ->selectRaw('COALESCE(SUM(CASE WHEN payments.payment_method = ? THEN 1 ELSE 0 END), 0) as cod_orders', [$cod])
            ->selectRaw('COALESCE(SUM(CASE WHEN payments.payment_method = ? THEN orders.total_amount ELSE 0 END), 0) as cod_paid', [$cod])
            ->first();

        $orders = (int) $row->orders_count;
        $food = $this->cents($row->food);

        return [
            'orders' => $orders,
            'food' => $food,
            'average' => $orders > 0 ? (int) round($food / $orders) : 0,
            'fees' => $this->cents($row->fees),
            'discounts' => $this->cents($row->discounts),
            'paid' => $this->cents($row->paid),
            'gcash_orders' => (int) $row->gcash_orders,
            'gcash_paid' => $this->cents($row->gcash_paid),
            'cod_orders' => (int) $row->cod_orders,
            'cod_paid' => $this->cents($row->cod_paid),
            'closed' => $this->closedWithoutDelivery($range),
        ];
    }

    /** Orders cancelled or declined inside the range (dated by when that happened). */
    private function closedWithoutDelivery(ReportRange $range): int
    {
        return (int) DB::table('orders')
            ->join('status_histories as ch', 'ch.order_id', '=', 'orders.id')
            ->whereIn('ch.status', [OrderStatus::Cancelled->value, OrderStatus::Declined->value])
            ->whereBetween('ch.created_at', [$range->start, $range->end])
            ->distinct()
            ->count('orders.id');
    }

    /** Food sales per day (or per month for long ranges), oldest first. @return array<int, array<string, mixed>> */
    public function salesSeries(ReportRange $range): array
    {
        $buckets = $this->buckets($range, ['cents' => 0, 'orders' => 0]);

        $rows = $this->deliveredQuery($range)
            ->selectRaw('DATE(dh.created_at) as day, SUM(orders.subtotal) as total, COUNT(*) as orders_count')
            ->groupBy('day')
            ->get();

        foreach ($rows as $row) {
            $key = $this->key($range, (string) $row->day);

            if (isset($buckets[$key])) {
                $buckets[$key]['cents'] += $this->cents($row->total);
                $buckets[$key]['orders'] += (int) $row->orders_count;
            }
        }

        return $this->scale($buckets, 'cents');
    }

    /** The vendors with the most food sales in the range. @return array<int, array{id: int, name: string, orders: int, food: int, discounts: int}> */
    public function salesByVendor(ReportRange $range, int $limit = 10): array
    {
        return $this->deliveredQuery($range)
            ->leftJoin('vendor_profiles as vp', 'vp.user_id', '=', 'orders.vendor_id')
            ->selectRaw('orders.vendor_id as vendor_id, vp.business_name as name, COUNT(*) as orders_count, SUM(orders.subtotal) as food, SUM(orders.discount_amount) as discounts')
            ->groupBy('orders.vendor_id', 'vp.business_name')
            ->orderByDesc('food')
            ->orderBy('vp.business_name')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'id' => (int) $row->vendor_id,
                'name' => (string) ($row->name ?? 'Vendor'),
                'orders' => (int) $row->orders_count,
                'food' => $this->cents($row->food),
                'discounts' => $this->cents($row->discounts),
            ])
            ->all();
    }

    /** The delivered orders of the range, newest first, 15 per page. */
    public function deliveredOrders(ReportRange $range, int $perPage = 15)
    {
        return $this->deliveredDetail($range)->paginate($perPage);
    }

    /** Every delivered order of the range, one at a time (for the CSV download). */
    public function deliveredRows(ReportRange $range): LazyCollection
    {
        return $this->deliveredDetail($range)->cursor();
    }

    private function deliveredDetail(ReportRange $range): Builder
    {
        return $this->deliveredQuery($range)
            ->join('users as customers', 'customers.id', '=', 'orders.customer_id')
            ->leftJoin('vendor_profiles as vp', 'vp.user_id', '=', 'orders.vendor_id')
            ->select([
                'orders.id',
                'orders.order_number',
                'orders.subtotal',
                'orders.delivery_fee',
                'orders.discount_amount',
                'orders.total_amount',
                'payments.payment_method',
                'dh.created_at as delivered_at',
                'customers.name as customer_name',
                'vp.business_name as vendor_name',
            ])
            ->selectSub('SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi WHERE oi.order_id = orders.id', 'items_count')
            ->orderByDesc('dh.created_at')
            ->orderByDesc('orders.id');
    }

    // ------------------------------------------------------------ order report

    /** @return array<string, mixed> Orders PLACED inside the range. */
    public function orderReport(ReportRange $range): array
    {
        $base = fn () => $this->placedQuery($range);

        $counts = $base()
            ->selectRaw('orders.order_status as status, COUNT(*) as total')
            ->groupBy('orders.order_status')
            ->pluck('total', 'status');

        $placed = (int) $counts->sum();

        $statuses = [];

        foreach ([
            OrderStatus::Pending, OrderStatus::Accepted, OrderStatus::Preparing, OrderStatus::ReadyForPickup,
            OrderStatus::OnTheWay, OrderStatus::Delivered, OrderStatus::Declined, OrderStatus::Cancelled,
        ] as $status) {
            $count = (int) ($counts[$status->value] ?? 0);

            $statuses[] = [
                'status' => $status,
                'count' => $count,
                'percent' => $placed > 0 ? round($count / $placed * 100, 1) : 0.0,
            ];
        }

        $delivered = (int) ($counts[OrderStatus::Delivered->value] ?? 0);
        $declined = (int) ($counts[OrderStatus::Declined->value] ?? 0);
        $cancelled = (int) ($counts[OrderStatus::Cancelled->value] ?? 0);
        $closed = $delivered + $declined + $cancelled;

        $methods = $base()
            ->join('payments', 'payments.order_id', '=', 'orders.id')
            ->selectRaw('payments.payment_method as method, COUNT(*) as total')
            ->groupBy('payments.payment_method')
            ->pluck('total', 'method');

        $weekdays = $base()
            ->selectRaw('DAYOFWEEK(orders.created_at) as dow, COUNT(*) as total')
            ->groupBy('dow')
            ->pluck('total', 'dow');

        $days = [];

        foreach ([2 => 'Mon', 3 => 'Tue', 4 => 'Wed', 5 => 'Thu', 6 => 'Fri', 7 => 'Sat', 1 => 'Sun'] as $number => $label) {
            $days[] = ['label' => $label, 'count' => (int) ($weekdays[$number] ?? 0), 'percent' => 0];
        }

        $busiest = max(array_column($days, 'count'));

        foreach ($days as &$day) {
            $day['percent'] = ($busiest > 0 && $day['count'] > 0) ? max(4, (int) round($day['count'] / $busiest * 100)) : 0;
        }
        unset($day);

        $hourCounts = $base()
            ->selectRaw('HOUR(orders.created_at) as hr, COUNT(*) as total')
            ->groupBy('hr')
            ->pluck('total', 'hr')
            ->map(fn ($total) => (int) $total)
            ->all();

        uksort($hourCounts, fn ($a, $b) => [$hourCounts[$b], $a] <=> [$hourCounts[$a], $b]);

        $topCount = $hourCounts === [] ? 0 : max($hourCounts);
        $topHours = [];

        foreach (array_slice($hourCounts, 0, 5, true) as $hour => $count) {
            $topHours[] = [
                'label' => CarbonImmutable::createFromTime((int) $hour)->format('g A')
                    .' – '.CarbonImmutable::createFromTime(((int) $hour + 1) % 24)->format('g A'),
                'count' => $count,
                'percent' => $topCount > 0 ? max(4, (int) round($count / $topCount * 100)) : 0,
            ];
        }

        return [
            'placed' => $placed,
            'delivered' => $delivered,
            'declined' => $declined,
            'cancelled' => $cancelled,
            'closed' => $closed,
            'in_progress' => $placed - $closed,
            'completion' => $closed > 0 ? round($delivered / $closed * 100, 1) : null,
            'cancel_rate' => $closed > 0 ? round(($declined + $cancelled) / $closed * 100, 1) : null,
            'statuses' => $statuses,
            'cash_orders' => (int) ($methods[PaymentMethod::Cod->value] ?? 0),
            'gcash_orders' => (int) ($methods[PaymentMethod::Gcash->value] ?? 0),
            'weekdays' => $days,
            'busiest_hours' => $topHours,
        ];
    }

    /** Buy-for-Me requests MADE inside the range. @return array<string, int> */
    public function buyForMe(ReportRange $range): array
    {
        $counts = DB::table('buy_for_me_requests')
            ->whereBetween('created_at', [$range->start, $range->end])
            ->selectRaw('request_status as status, COUNT(*) as total')
            ->groupBy('request_status')
            ->pluck('total', 'status');

        $total = (int) $counts->sum();
        $delivered = (int) ($counts[BuyForMeStatus::Delivered->value] ?? 0);
        $cancelled = (int) ($counts[BuyForMeStatus::Cancelled->value] ?? 0);

        $money = DB::table('buy_for_me_requests')
            ->whereBetween('created_at', [$range->start, $range->end])
            ->where('request_status', BuyForMeStatus::Delivered->value)
            ->selectRaw('COALESCE(SUM(delivery_fee), 0) as fees, COALESCE(SUM(actual_expense), 0) as items')
            ->first();

        return [
            'total' => $total,
            'open' => (int) ($counts[BuyForMeStatus::Open->value] ?? 0),
            'in_progress' => $total - $delivered - $cancelled - (int) ($counts[BuyForMeStatus::Open->value] ?? 0),
            'delivered' => $delivered,
            'cancelled' => $cancelled,
            'completion' => ($delivered + $cancelled) > 0 ? (int) round($delivered / ($delivered + $cancelled) * 100) : -1,
            'fees' => $this->cents($money->fees),
            'items' => $this->cents($money->items),
        ];
    }

    /** Every order placed in the range, one at a time (for the CSV download). */
    public function placedRows(ReportRange $range): LazyCollection
    {
        return $this->placedQuery($range)
            ->join('users as c', 'c.id', '=', 'orders.customer_id')
            ->leftJoin('vendor_profiles as vp', 'vp.user_id', '=', 'orders.vendor_id')
            ->leftJoin('delivery_zones as z', 'z.id', '=', 'orders.delivery_zone_id')
            ->leftJoin('payments as p', 'p.order_id', '=', 'orders.id')
            ->select([
                'orders.order_number', 'orders.created_at', 'orders.order_status',
                'c.name as customer_name', 'vp.business_name as vendor_name', 'z.zone_name',
                'p.payment_method', 'p.payment_status',
                'orders.subtotal', 'orders.delivery_fee', 'orders.discount_amount', 'orders.total_amount',
            ])
            ->orderBy('orders.id')
            ->cursor();
    }

    // ------------------------------------------------------------- user report

    /** @return array<string, mixed> */
    public function userReport(ReportRange $range): array
    {
        $roles = [UserRole::Customer->value, UserRole::Vendor->value, UserRole::Rider->value];

        $new = DB::table('users')
            ->whereIn('role', $roles)
            ->whereBetween('created_at', [$range->start, $range->end])
            ->selectRaw('role, COUNT(*) as total')
            ->groupBy('role')
            ->pluck('total', 'role');

        $byStatus = DB::table('users')
            ->whereIn('role', $roles)
            ->selectRaw('role, status, COUNT(*) as total')
            ->groupBy('role', 'status')
            ->get();

        $accounts = [];

        foreach ([UserRole::Customer, UserRole::Vendor, UserRole::Rider] as $role) {
            $rows = $byStatus->where('role', $role->value);

            $accounts[] = [
                'label' => \Illuminate\Support\Str::plural($role->label()),
                'approved' => (int) $rows->where('status', 'approved')->sum('total'),
                'pending' => (int) $rows->where('status', 'pending')->sum('total'),
                'rejected' => (int) $rows->where('status', 'rejected')->sum('total'),
                'total' => (int) $rows->sum('total'),
            ];
        }

        // Sign-ups per day or month
        $buckets = $this->buckets($range, ['count' => 0]);

        $signups = DB::table('users')
            ->whereIn('role', $roles)
            ->whereBetween('created_at', [$range->start, $range->end])
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->get();

        foreach ($signups as $row) {
            $key = $this->key($range, (string) $row->day);

            if (isset($buckets[$key])) {
                $buckets[$key]['count'] += (int) $row->total;
            }
        }

        // The customers who ordered the most (orders placed in the range, with what they spent on delivered ones)
        $topCustomers = $this->placedQuery($range)
            ->join('users as c', 'c.id', '=', 'orders.customer_id')
            ->selectRaw('orders.customer_id as customer_id, c.name as name, COUNT(*) as orders_count, SUM(CASE WHEN orders.order_status = ? THEN orders.total_amount ELSE 0 END) as spent', [OrderStatus::Delivered->value])
            ->groupBy('orders.customer_id', 'c.name')
            ->orderByDesc('orders_count')
            ->orderByDesc('spent')
            ->orderBy('c.name')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'id' => (int) $row->customer_id,
                'name' => (string) $row->name,
                'orders' => (int) $row->orders_count,
                'spent' => $this->cents($row->spent),
            ])
            ->all();

        return [
            'new_customers' => (int) ($new[UserRole::Customer->value] ?? 0),
            'new_vendors' => (int) ($new[UserRole::Vendor->value] ?? 0),
            'new_riders' => (int) ($new[UserRole::Rider->value] ?? 0),
            'active_customers' => (int) $this->placedQuery($range)->distinct()->count('orders.customer_id'),
            'accounts' => $accounts,
            'signups' => $this->scale($buckets, 'count'),
            'top_customers' => $topCustomers,
            'top_riders' => $this->topRiders($range),
        ];
    }

    /** Riders with the most completed jobs in the range (food deliveries plus Buy-for-Me). @return array<int, array<string, mixed>> */
    private function topRiders(ReportRange $range): array
    {
        $food = DB::table('deliveries as d')
            ->join('users as r', 'r.id', '=', 'd.rider_id')
            ->where('d.delivery_status', DeliveryStatus::Delivered->value)
            ->whereBetween('d.delivered_at', [$range->start, $range->end])
            ->selectRaw('d.rider_id as rider_id, r.name as name, COUNT(*) as total')
            ->groupBy('d.rider_id', 'r.name')
            ->get();

        $requests = DB::table('buy_for_me_requests as b')
            ->join('status_histories as h', function ($join) {
                $join->on('h.buy_for_me_request_id', '=', 'b.id')->where('h.status', '=', BuyForMeStatus::Delivered->value);
            })
            ->join('users as r', 'r.id', '=', 'b.rider_id')
            ->where('b.request_status', BuyForMeStatus::Delivered->value)
            ->whereBetween('h.created_at', [$range->start, $range->end])
            ->selectRaw('b.rider_id as rider_id, r.name as name, COUNT(*) as total')
            ->groupBy('b.rider_id', 'r.name')
            ->get();

        $riders = [];

        foreach ($food as $row) {
            $riders[$row->rider_id] ??= ['id' => (int) $row->rider_id, 'name' => (string) $row->name, 'food' => 0, 'requests' => 0];
            $riders[$row->rider_id]['food'] += (int) $row->total;
        }

        foreach ($requests as $row) {
            $riders[$row->rider_id] ??= ['id' => (int) $row->rider_id, 'name' => (string) $row->name, 'food' => 0, 'requests' => 0];
            $riders[$row->rider_id]['requests'] += (int) $row->total;
        }

        return collect($riders)
            ->sortBy([fn ($a, $b) => ($b['food'] + $b['requests']) <=> ($a['food'] + $a['requests']), fn ($a, $b) => $a['name'] <=> $b['name']])
            ->take(10)
            ->values()
            ->all();
    }

    /** Accounts created in the range, one at a time (for the CSV download). */
    public function signupRows(ReportRange $range): LazyCollection
    {
        return DB::table('users')
            ->whereIn('role', [UserRole::Customer->value, UserRole::Vendor->value, UserRole::Rider->value])
            ->whereBetween('created_at', [$range->start, $range->end])
            ->select('name', 'role', 'status', 'created_at')
            ->orderBy('id')
            ->cursor();
    }

    // ----------------------------------------------------------- vendor report

    /**
     * One row per approved vendor. "Received" and the cancelled figures use orders PLACED in the range;
     * "Delivered" and the money use orders DELIVERED in the range.
     *
     * @return array{rows: Collection<int, array<string, mixed>>, summary: array<string, mixed>}
     */
    public function vendorReport(ReportRange $range): array
    {
        $placed = $this->placedQuery($range)
            ->selectRaw('orders.vendor_id as vendor_id, COUNT(*) as received')
            ->selectRaw('SUM(CASE WHEN orders.order_status = ? THEN 1 ELSE 0 END) as delivered_n', [OrderStatus::Delivered->value])
            ->selectRaw('SUM(CASE WHEN orders.order_status IN (?, ?) THEN 1 ELSE 0 END) as closed_n', [OrderStatus::Declined->value, OrderStatus::Cancelled->value])
            ->groupBy('orders.vendor_id')
            ->get()
            ->keyBy('vendor_id');

        $sales = $this->deliveredQuery($range)
            ->selectRaw('orders.vendor_id as vendor_id, COUNT(*) as orders_count, SUM(orders.subtotal) as food, SUM(orders.discount_amount) as discounts')
            ->groupBy('orders.vendor_id')
            ->get()
            ->keyBy('vendor_id');

        $rows = User::query()
            ->ofRole(UserRole::Vendor)
            ->approved()
            ->whereHas('vendorProfile')
            ->with('vendorProfile')
            ->withCount(['menuItems', 'menuItems as menu_available_count' => fn ($query) => $query->where('is_available', true)])
            ->get()
            ->map(function (User $vendor) use ($placed, $sales) {
                $p = $placed->get($vendor->id);
                $s = $sales->get($vendor->id);

                $delivered = (int) ($s->orders_count ?? 0);
                $food = $this->cents($s->food ?? 0);
                $closed = (int) ($p->closed_n ?? 0);
                $finished = (int) ($p->delivered_n ?? 0) + $closed;

                return [
                    'id' => $vendor->id,
                    'name' => $vendor->vendorProfile->business_name,
                    'owner' => $vendor->name,
                    'open' => (bool) $vendor->vendorProfile->is_available,
                    'menu_total' => (int) $vendor->menu_items_count,
                    'menu_available' => (int) $vendor->menu_available_count,
                    'received' => (int) ($p->received ?? 0),
                    'closed' => $closed,
                    'cancel_rate' => $finished > 0 ? round($closed / $finished * 100, 1) : null,
                    'delivered' => $delivered,
                    'food' => $food,
                    'discounts' => $this->cents($s->discounts ?? 0),
                    'average' => $delivered > 0 ? (int) round($food / $delivered) : 0,
                ];
            })
            ->sortBy([['food', 'desc'], ['received', 'desc'], ['name', 'asc']])
            ->values();

        $active = $rows->filter(fn (array $row) => $row['received'] > 0 || $row['delivered'] > 0)->count();
        $top = $rows->first();
        $totalFood = (int) $rows->sum('food');

        return [
            'rows' => $rows,
            'summary' => [
                'vendors' => $rows->count(),
                'active' => $active,
                'food' => $totalFood,
                'average_per_active' => $active > 0 ? (int) round($totalFood / $active) : 0,
                'top_name' => ($top && $top['food'] > 0) ? $top['name'] : null,
                'top_food' => $top['food'] ?? 0,
            ],
        ];
    }

    // ----------------------------------------------------------------- helpers

    /** Empty chart buckets (one per day, or per month for long ranges). @return array<string, array<string, mixed>> */
    private function buckets(ReportRange $range, array $fields): array
    {
        $buckets = [];

        if ($range->bucket === 'day') {
            $many = $range->days > 14;

            for ($date = $range->start; $date->lte($range->end); $date = $date->addDay()) {
                $buckets[$date->toDateString()] = [
                    'label' => $many ? $date->format('j') : $date->format('D'),
                    'full' => $date->format('D, M j'),
                    'percent' => 0,
                ] + $fields;
            }
        } else {
            for ($date = $range->start->startOfMonth(); $date->lte($range->end); $date = $date->addMonthNoOverflow()) {
                $buckets[$date->format('Y-m')] = [
                    'label' => $date->format('M y'),
                    'full' => $date->format('F Y'),
                    'percent' => 0,
                ] + $fields;
            }
        }

        return $buckets;
    }

    private function key(ReportRange $range, string $day): string
    {
        return $range->bucket === 'day' ? $day : substr($day, 0, 7);
    }

    /** Adds the bar heights. @return array<int, array<string, mixed>> */
    private function scale(array $buckets, string $field): array
    {
        $series = array_values($buckets);
        $max = $series === [] ? 0 : max(array_column($series, $field));

        foreach ($series as &$bar) {
            $bar['percent'] = ($max > 0 && $bar[$field] > 0) ? max(4, (int) round($bar[$field] / $max * 100)) : 0;
        }
        unset($bar);

        return $series;
    }

    private function cents(mixed $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}