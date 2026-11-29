<?php

namespace App\Http\Controllers\Rider;

use App\Exceptions\RiderVerificationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rider\UpdateGcashRequest;
use App\Http\Requests\Rider\UpdatePhotoRequest;
use App\Http\Requests\Rider\UpdateProfileRequest;
use App\Http\Requests\Rider\UpdateServiceZonesRequest;
use App\Models\DeliveryZone;
use App\Services\RiderVerificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Every action works on the SIGNED-IN rider only. No rider id is ever taken from the browser. */
class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        $rider = $request->user();

        return view('rider.profile', [
            'rider' => $rider,
            'profile' => $rider->riderProfile,
            'zones' => DeliveryZone::query()->active()->orderBy('zone_name')->get(),
            'currentZoneIds' => $rider->serviceZones()->pluck('delivery_zones.id')->all(),
        ]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $request->user()->update($request->validated());

        return redirect()->route('rider.profile')->with('success', 'Your profile was updated.');
    }

    public function updatePhoto(UpdatePhotoRequest $request, RiderVerificationService $verification): RedirectResponse
    {
        try {
            $verification->replacePhoto($request->user(), $request->file('photo'));
        } catch (RiderVerificationException $e) {
            return redirect()->route('rider.profile')->with('error', $e->getMessage());
        }

        return redirect()->route('rider.profile')->with('success', 'Your profile photo was updated.');
    }

    public function updateZones(UpdateServiceZonesRequest $request): RedirectResponse
    {
        // Barangays that are no longer active are dropped from the list when you save.
        $request->user()->serviceZones()->sync($request->validated('zones'));

        return redirect()->route('rider.profile')->with('success', 'The barangays you serve were updated.');
    }

    public function updateGcash(UpdateGcashRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $request->user()->update([
            'gcash_number' => $data['gcash_number'] ?? null,
            'gcash_name' => $data['gcash_name'] ?? null,
        ]);

        return redirect()->route('rider.profile')->with(
            'success',
            filled($data['gcash_number'] ?? null)
                ? 'Your GCash details were saved.'
                : 'Your GCash details were removed. You will not be able to accept Buy-for-Me requests until you add them again.'
        );
    }
}