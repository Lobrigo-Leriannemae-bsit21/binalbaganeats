<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\User;
use App\Support\ReportRange;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

/**
 * Report numbers for ONE vendor. Every query is limited to that vendor's own orders.
 * Money is returned in whole centavos (integers), so totals always add up exactly.
 *
 * Sales are dated by the moment an order was DELIVERED. The order report uses the moment it was PLACED.
 */
class VendorReportService
{
    /** Delivered orders of one vendor, delivered inside the range (one row per order). */
    private function deliveredQuery(User $vendor, ReportRange $range): Builder
    {
        return DB::table('orders')
            ->join('status_histories as dh', function ($join) {
                $join->on('dh.order_id', '=', 'orders.id')
                    ->where('dh.status', '=', OrderStatus::Delivered->value);
            })
            ->join('payments', 'payments.order_id', '=', 'orders.id')
            ->where('orders.vendor_id', $vendor->id)
            ->where('orders.order_status', OrderStatus::Delivered->value)
            ->whereBetween('dh.created_at', [$range->start, $range->end]);
    }

    // ------------------------------------------------------------------- sales

    /** @return array<string, int> Money values are centavos. */
    public function sales(User $vendor, ReportRange $range): array
    {
        $gcash = PaymentMethod::Gcash->value;
        $cod = PaymentMethod::Cod->value;

        $row = $this->deliveredQuery($vendor, $range)
            ->selectRaw('COUNT(*) as orders_count')
            ->selectRaw('COALESCE(SUM(orders.subtotal), 0) as food')
            ->selectRaw('COALESCE(SUM(orders.delivery_fee), 0) as fees')
            ->selectRaw('COALESCE(SUM(orders.discount_amount), 0) as discounts')
            ->selectRaw('COALESCE(SUM(orders.total_amount), 0) as paid')
            ->selectRaw('COALESCE(SUM(CASE WHEN payments.payment_method = ? THEN 1 ELSE 0 END), 0) as gcash_orders', [$gcash])
            ->selectRaw('COALESCE(SUM(CASE WHEN payments.payment_method = ? THEN 1 ELSE 0 END), 0) as cod_orders', [$cod])
            ->selectRaw('COALESCE(SUM(CASE WHEN payments.payment_method = ? THEN orders.total_amount ELSE 0 END), 0) as gcash_received', [$gcash])
            ->selectRaw('COALESCE(SUM(CASE WHEN payments.payment_method = ? THEN orders.delivery_fee ELSE 0 END), 0) as gcash_fees', [$gcash])
            ->selectRaw('COALESCE(SUM(CASE WHEN payments.payment_method = ? THEN orders.total_amount ELSE 0 END), 0) as cod_collected', [$cod])
            ->selectRaw('COALESCE(SUM(CASE WHEN payments.payment_method = ? THEN orders.delivery_fee ELSE 0 END), 0) as cod_fees', [$cod])
            ->first();

        $orders = (int) $row->orders_count;
        $food = $this->cents($row->food);
        $codCollected = $this->cents($row->cod_collected);

        return [
            'orders' => $orders,
            'food' => $food,
            'average' => $orders > 0 ? (int) round($food / $orders) : 0,
            'delivery_fees' => $this->cents($row->fees),
            'discounts' => $this->cents($row->discounts),
            'customer_paid' => $this->cents($row->paid),
            'gcash_orders' => (int) $row->gcash_orders,
            'cod_orders' => (int) $row->cod_orders,
            'gcash_received' => $this->cents($row->gcash_received),
            'gcash_fees' => $this->cents($row->gcash_fees),
            'cod_collected' => $codCollected,
            // The rider keeps the delivery fee and hands over the rest; BinalbaganEats pays the discount.
            'cod_owed' => $codCollected - $this->cents($row->cod_fees),
            'cancelled' => $this->closedWithoutDelivery($vendor, $range),
        ];
    }

    /** Orders cancelled or declined inside the range (dated by when that happened). */
    private function closedWithoutDelivery(User $vendor, ReportRange $range): int
    {
        return (int) DB::table('orders')
            ->join('status_histories as ch', 'ch.order_id', '=', 'orders.id')
            ->where('orders.vendor_id', $vendor->id)
            ->whereIn('ch.status', [OrderStatus::Cancelled->value, OrderStatus::Declined->value])
            ->whereBetween('ch.created_at', [$range->start, $range->end])
            ->distinct()
            ->count('orders.id');
    }

    /**
     * Food sales per day (or per month for long ranges), oldest first.
     *
     * @return array<int, array{label: string, full: string, cents: int, orders: int, percent: int}>
     */
    public function salesSeries(User $vendor, ReportRange $range): array
    {
        $rows = $this->deliveredQuery($vendor, $range)
            ->selectRaw('DATE(dh.created_at) as day, SUM(orders.subtotal) as total, COUNT(*) as orders_count')
            ->groupBy('day')
            ->get();

        $buckets = [];

        if ($range->bucket === 'day') {
            $manyDays = $range->days > 14;

            for ($date = $range->start; $date->lte($range->end); $date = $date->addDay()) {
                $buckets[$date->toDateString()] = [
                    'label' => $manyDays ? $date->format('j') : $date->format('D'),
                    'full' => $date->format('D, M j'),
                    'cents' => 0,
                    'orders' => 0,
                    'percent' => 0,
                ];
            }
        } else {
            for ($date = $range->start->startOfMonth(); $date->lte($range->end); $date = $date->addMonthNoOverflow()) {
                $buckets[$date->format('Y-m')] = [
                    'label' => $date->format('M y'),
                    'full' => $date->format('F Y'),
                    'cents' => 0,
                    'orders' => 0,
                    'percent' => 0,
                ];
            }
        }

        foreach ($rows as $row) {
            $key = $range->bucket === 'day' ? $row->day : substr((string) $row->day, 0, 7);

            if (isset($buckets[$key])) {
                $buckets[$key]['cents'] += $this->cents($row->total);
                $buckets[$key]['orders'] += (int) $row->orders_count;
            }
        }

        $series = array_values($buckets);
        $max = $series === [] ? 0 : max(array_column($series, 'cents'));

        foreach ($series as &$bar) {
            $bar['percent'] = ($max > 0 && $bar['cents'] > 0) ? max(4, (int) round($bar['cents'] / $max * 100)) : 0;
        }
        unset($bar);

        return $series;
    }

    /** The delivered orders of the range, newest first, 15 per page. */
    public function deliveredOrders(User $vendor, ReportRange $range, int $perPage = 15): LengthAwarePaginator
    {
        return $this->deliveredDetail($vendor, $range)->paginate($perPage);
    }

    /** Every delivered order of the range, one at a time (for the CSV download). */
    public function exportRows(User $vendor, ReportRange $range): LazyCollection
    {
        return $this->deliveredDetail($vendor, $range)->cursor();
    }

    private function deliveredDetail(User $vendor, ReportRange $range): Builder
    {
        return $this->deliveredQuery($vendor, $range)
            ->join('users as customers', 'customers.id', '=', 'orders.customer_id')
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
            ])
            ->selectSub('SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi WHERE oi.order_id = orders.id', 'items_count')
            ->orderByDesc('dh.created_at')
            ->orderByDesc('orders.id');
    }

    // ------------------------------------------------------------ order report

    /** @return array<string, mixed> Orders PLACED inside the range. */
    public function orderReport(User $vendor, ReportRange $range): array
    {
        $base = fn () => DB::table('orders')
            ->where('orders.vendor_id', $vendor->id)
            ->whereBetween('orders.created_at', [$range->start, $range->end]);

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

        // GCash versus cash
        $methods = $base()
            ->join('payments', 'payments.order_id', '=', 'orders.id')
            ->selectRaw('payments.payment_method as method, COUNT(*) as total')
            ->groupBy('payments.payment_method')
            ->pluck('total', 'method');

        $cashOrders = (int) ($methods[PaymentMethod::Cod->value] ?? 0);
        $gcashOrders = (int) ($methods[PaymentMethod::Gcash->value] ?? 0);

        // Busiest days of the week (Monday first)
        $weekdays = $base()
            ->selectRaw('DAYOFWEEK(orders.created_at) as dow, COUNT(*) as total')
            ->groupBy('dow')
            ->pluck('total', 'dow');

        $days = [];
        foreach ([2 => 'Mon', 3 => 'Tue', 4 => 'Wed', 5 => 'Thu', 6 => 'Fri', 7 => 'Sat', 1 => 'Sun'] as $number => $label) {
            $days[] = ['label' => $label, 'count' => (int) ($weekdays[$number] ?? 0), 'percent' => 0];
        }

        $busiestDay = max(array_column($days, 'count'));

        foreach ($days as &$day) {
            $day['percent'] = ($busiestDay > 0 && $day['count'] > 0) ? max(4, (int) round($day['count'] / $busiestDay * 100)) : 0;
        }
        unset($day);

        // The five busiest hours of the day
        $hourCounts = $base()
            ->selectRaw('HOUR(orders.created_at) as hr, COUNT(*) as total')
            ->groupBy('hr')
            ->pluck('total', 'hr')
            ->map(fn ($total) => (int) $total)
            ->all();

        uksort($hourCounts, fn ($a, $b) => [$hourCounts[$b], $a] <=> [$hourCounts[$a], $b]);

        $topHours = [];
        $topCount = $hourCounts === [] ? 0 : max($hourCounts);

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
            'cash_orders' => $cashOrders,
            'gcash_orders' => $gcashOrders,
            'weekdays' => $days,
            'busiest_hours' => $topHours,
        ];
    }

    // --------------------------------------------------------------- analytics

    /** @return array<string, mixed> */
    public function analytics(User $vendor, ReportRange $range): array
    {
        // What was sold: delivered orders in the range, one row per menu item.
        $items = $this->deliveredQuery($vendor, $range)
            ->join('order_items as oi', 'oi.order_id', '=', 'orders.id')
            ->join('menu_items as mi', 'mi.id', '=', 'oi.menu_item_id')
            ->selectRaw('mi.id as item_id, mi.item_name, mi.category, SUM(oi.quantity) as qty, SUM(oi.quantity * oi.unit_price) as revenue')
            ->groupBy('mi.id', 'mi.item_name', 'mi.category')
            ->orderByDesc('qty')
            ->orderByDesc('revenue')
            ->orderBy('mi.item_name')
            ->get()
            ->map(fn ($row) => [
                'name' => $row->item_name,
                'category' => $row->category,
                'units' => (int) $row->qty,
                'cents' => $this->cents($row->revenue),
            ]);

        $units = (int) $items->sum('units');
        $sales = (int) $items->sum('cents');
        $topUnits = (int) ($items->first()['units'] ?? 0);

        $topItems = $items->take(10)->map(fn (array $item) => $item + [
            'percent' => $topUnits > 0 ? max(4, (int) round($item['units'] / $topUnits * 100)) : 0,
        ])->values()->all();

        $categories = $items->groupBy('category')
            ->map(fn ($group, $name) => [
                'name' => $name,
                'units' => (int) $group->sum('units'),
                'cents' => (int) $group->sum('cents'),
                'percent' => $sales > 0 ? round($group->sum('cents') / $sales * 100, 1) : 0.0,
            ])
            ->sortByDesc('cents')
            ->values()
            ->all();

        // Customers who ordered in the range: "new" if their first real order with this store is inside it.
        $customers = DB::table('orders')
            ->where('vendor_id', $vendor->id)
            ->whereNotIn('order_status', [OrderStatus::Declined->value, OrderStatus::Cancelled->value])
            ->selectRaw('customer_id, MIN(created_at) as first_at')
            ->groupBy('customer_id')
            ->havingRaw('SUM(CASE WHEN created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) > 0', [$range->start, $range->end])
            ->get();

        $new = $customers->filter(fn ($row) => Carbon::parse($row->first_at)->gte($range->start))->count();
        $total = $customers->count();
        $returning = $total - $new;

        return [
            'units' => $units,
            'sales' => $sales,
            'top_items' => $topItems,
            'categories' => $categories,
            'customers' => [
                'total' => $total,
                'new' => $new,
                'returning' => $returning,
                'new_percent' => $total > 0 ? round($new / $total * 100, 1) : 0.0,
                'returning_percent' => $total > 0 ? round($returning / $total * 100, 1) : 0.0,
            ],
        ];
    }

    private function cents(mixed $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}