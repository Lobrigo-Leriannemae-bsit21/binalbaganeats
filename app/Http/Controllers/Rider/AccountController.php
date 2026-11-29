<?php

namespace App\Http\Controllers\Rider;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\PasswordUpdateRequest;
use App\Services\AccountSecurityService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function __construct(private readonly AccountSecurityService $security)
    {
    }

    public function password(): View
    {
        return view('rider.account.password');
    }

    public function updatePassword(PasswordUpdateRequest $request): RedirectResponse
    {
        $this->security->changePassword($request->user(), $request->validated('password'), $request);

        return redirect()->route('rider.password')
            ->with('success', 'Your password was changed. Other devices were signed out.');
    }

    public function settings(Request $request): View
    {
        $rider = $request->user();

        return view('rider.account.settings', [
            'rider' => $rider,
            'zoneNames' => $rider->serviceZones()->orderBy('zone_name')->pluck('zone_name'),
            'limit' => max(1, (int) config('rider.max_active_deliveries', 3)),
        ]);
    }
}