<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminStatsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request, AdminStatsService $stats): View
    {
        $validated = $request->validate([
            'period' => ['sometimes', 'in:week,month'],
        ]);
        $period = $validated['period'] ?? 'month';

        return view('admin.dashboard', [
            'summary' => $stats->summary(),
            'series' => $stats->ordersSeries($period),
            'period' => $period,
            'recentOrders' => $stats->recentOrders(),
            'applications' => $stats->pendingApplications(),
        ]);
    }
}
