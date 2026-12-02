<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RiderDocumentType;
use App\Enums\UserRole;
use App\Exceptions\AdminActionException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UserReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Rider files and document decisions. Only administrators reach these routes. */
class RiderReviewController extends Controller
{
    public function __construct(private readonly UserReviewService $reviews)
    {
    }

    /** A rider's profile photo or document, from private storage. */
    public function file(int $user, string $file): StreamedResponse
    {
        $rider = User::query()->ofRole(UserRole::Rider)->findOrFail($user);

        $path = $file === 'photo'
            ? $rider->riderProfile?->profile_photo
            : $rider->riderDocuments()->where('type', RiderDocumentType::from($file)->value)->value('file_path');

        abort_unless(
            $path && str_starts_with($path, 'rider-documents/') && Storage::disk('local')->exists($path),
            404
        );

        return Storage::disk('local')->response($path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** approve | reject one document (the route only allows these two). */
    public function review(Request $request, int $user, string $type, string $decision): RedirectResponse
    {
        $rider = User::query()->ofRole(UserRole::Rider)->findOrFail($user);

        $documentType = RiderDocumentType::from($type);
        $reject = $decision === 'reject';

        // Each document has its own error bag, so a mistake is shown only next to that document.
        $data = $request->validateWithBag('doc_'.$documentType->value, [
            'note' => [$reject ? 'required' : 'nullable', 'string', 'min:3', 'max:250'],
        ], [
            'note.required' => 'Give a short reason so the rider knows what to fix.',
            'note.min' => 'The reason must be at least 3 characters.',
            'note.max' => 'The reason must not be longer than 250 characters.',
        ]);

        try {
            $this->reviews->reviewDocument($rider, $documentType, $request->user(), ! $reject, $data['note'] ?? null);
        } catch (AdminActionException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with(
            'success',
            $reject
                ? "{$documentType->label()} was rejected. The rider was notified."
                : "{$documentType->label()} was approved."
        );
    }
}