<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DeliveryStatus;
use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Services\AdminBuyForMeService;
use App\Services\AdminOrderService;
use App\Services\AdminStatsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        AdminStatsService $stats,
        AdminOrderService $orders,
        AdminBuyForMeService $requests,
    ): View {
        // Anything other than "week" falls back to this month.
        $period = $request->query('period') === 'week' ? 'week' : 'month';
        $stuckMinutes = max(1, (int) config('admin.stuck_after_minutes', 30));

        return view('admin.dashboard', [
            'summary' => $stats->summary(),
            'series' => $stats->ordersSeries($period),
            'period' => $period,
            'recentOrders' => $stats->recentOrders(8),
            'applications' => $stats->pendingApplications(6),
            'extra' => [
                'refunds' => $orders->refundsDue()->count(),
                'advances' => $requests->refundsDue()->count(),
                'stuck' => Delivery::query()
                    ->where('delivery_status', DeliveryStatus::ReadyForPickup->value)
                    ->where('created_at', '<=', now()->subMinutes($stuckMinutes))
                    ->count(),
                'stuckMinutes' => $stuckMinutes,
            ],
        ]);
    }
}