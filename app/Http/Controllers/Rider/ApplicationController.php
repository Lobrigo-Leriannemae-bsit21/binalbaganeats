<?php

namespace App\Http\Controllers\Rider;

use App\Enums\RiderDocumentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rider\RiderApplicationRequest;
use App\Models\DeliveryZone;
use App\Services\RiderVerificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class ApplicationController extends Controller
{
    public function create(): View
    {
        return view('rider.auth.apply', [
            'zones' => DeliveryZone::query()->active()->orderBy('zone_name')->get(),
            'vehicleTypes' => config('rider.vehicle_types', []),
            'documentTypes' => RiderDocumentType::cases(),
            'minimumAge' => (int) config('rider.minimum_age', 18),
        ]);
    }

    public function store(RiderApplicationRequest $request, RiderVerificationService $verification): RedirectResponse
    {
        $files = [];

        foreach (['profile_photo', ...array_column(RiderDocumentType::cases(), 'value')] as $field) {
            if ($request->hasFile($field)) {
                $files[$field] = $request->file($field);
            }
        }

        $verification->register($request->validated(), $files);

        return redirect()->route('rider.login')->with(
            'success',
            'Thank you! Your application and documents were received. You will be able to sign in once the BinalbaganEats team approves it.'
        );
    }
}
