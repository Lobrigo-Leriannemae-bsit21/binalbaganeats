<?php

namespace App\Http\Controllers\Rider;

use App\Http\Controllers\Controller;
use App\Services\RiderStatsService;
use App\Services\RiderVerificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request, RiderStatsService $stats, RiderVerificationService $verification): View
    {
        $rider = $request->user();

        return view('rider.dashboard', [
            'rider' => $rider,
            'summary' => $stats->summary($rider),
            'jobs' => $stats->activeJobs($rider),
            'verification' => $verification->summary($rider),
        ]);
    }
}