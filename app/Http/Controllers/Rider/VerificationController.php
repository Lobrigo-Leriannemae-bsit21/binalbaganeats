<?php

namespace App\Http\Controllers\Rider;

use App\Enums\RiderDocumentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rider\ReplaceDocumentRequest;
use App\Http\Requests\Rider\UpdateVehicleRequest;
use App\Services\RiderVerificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Every action works on the SIGNED-IN rider's own details and files only. */
class VerificationController extends Controller
{
    public function __construct(private readonly RiderVerificationService $verification)
    {
    }

    public function show(Request $request): View
    {
        $rider = $request->user();

        return view('rider.verification.show', [
            'rider' => $rider,
            'summary' => $this->verification->summary($rider),
            'vehicleTypes' => config('rider.vehicle_types', []),
            'documentTypes' => RiderDocumentType::cases(),
            'minimumAge' => (int) config('rider.minimum_age', 18),
        ]);
    }

    public function updateVehicle(UpdateVehicleRequest $request): RedirectResponse
    {
        $this->verification->saveVehicle(
            $request->user(),
            $request->validated(),
            $request->file('authorization_letter'),
        );

        return redirect()->route('rider.verification.show')->with('success', 'Your details were saved.');
    }

    public function replaceDocument(ReplaceDocumentRequest $request): RedirectResponse
    {
        $type = $request->documentType();

        $this->verification->replaceDocument($request->user(), $type, $request->file('document'));

        return redirect()->route('rider.verification.show')
            ->with('success', "{$type->label()} uploaded. It will be reviewed by the BinalbaganEats team.");
    }

    /** The rider's OWN profile photo or document, from private storage. Nobody else can open it here. */
    public function file(Request $request, string $file): StreamedResponse
    {
        $rider = $request->user();

        if ($file === 'photo') {
            $path = $rider->riderProfile?->profile_photo;
            $cache = 'private, max-age=86400';
        } else {
            $type = RiderDocumentType::from($file);
            $path = $rider->riderDocuments()->where('type', $type->value)->value('file_path');
            $cache = 'private, no-store';
        }

        abort_unless(
            $path && str_starts_with($path, 'rider-documents/') && Storage::disk('local')->exists($path),
            404
        );

        return Storage::disk('local')->response($path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => $cache,
        ]);
    }
}