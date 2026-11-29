<?php

namespace App\Services;

use App\Enums\DocumentStatus;
use App\Enums\RiderDocumentType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Exceptions\RiderVerificationException;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Everything about a rider's identity, vehicle and documents. Files are stored on the PRIVATE
 * disk (storage/app/private/rider-documents/{rider id}/) under random names.
 */
class RiderVerificationService
{
    private const FOLDER = 'rider-documents';

    /**
     * Creates a PENDING rider with profile, documents and service barangays in one transaction.
     * If anything fails, the files saved so far are deleted again.
     *
     * @param  array<string, mixed>  $data  Validated application data.
     * @param  array<string, UploadedFile>  $files  profile_photo plus one entry per document type.
     */
    public function register(array $data, array $files): User
    {
        $stored = [];

        try {
            return DB::transaction(function () use ($data, $files, &$stored) {
                $user = new User([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'phone' => $data['phone'],
                    'address' => $data['address'],
                    'gcash_number' => $data['gcash_number'] ?? null,
                    'gcash_name' => $data['gcash_name'] ?? null,
                    'password' => $data['password'], // hashed by the model cast
                ]);

                // Role and status are fixed here in code. Nothing from the form can change them.
                $user->role = UserRole::Rider;
                $user->status = UserStatus::Pending;
                $user->save();

                $user->serviceZones()->sync($data['service_zones']);

                $user->riderProfile()->create([
                    'date_of_birth' => $data['date_of_birth'],
                    'vehicle_type' => $data['vehicle_type'],
                    'vehicle_brand_model' => $data['vehicle_brand_model'],
                    'plate_number' => $data['plate_number'],
                    'vehicle_color' => $data['vehicle_color'],
                    'vehicle_in_own_name' => $data['vehicle_in_own_name'] === '1',
                    'profile_photo' => $this->put($user, $files['profile_photo'], $stored),
                ]);

                foreach (RiderDocumentType::cases() as $type) {
                    $file = $files[$type->value] ?? null;

                    if ($file instanceof UploadedFile) {
                        $user->riderDocuments()->create([
                            'type' => $type->value,
                            'file_path' => $this->put($user, $file, $stored),
                            'original_name' => $this->cleanName($file),
                            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                        ]);
                    }
                }

                return $user;
            });
        } catch (Throwable $e) {
            foreach ($stored as $path) {
                $this->deleteFile($path);
            }

            throw $e;
        }
    }

    /**
     * Uploads (or replaces) one document. A replaced document goes back to "under review".
     */
    public function replaceDocument(User $rider, RiderDocumentType $type, UploadedFile $file): void
    {
        $mime = $file->getMimeType() ?: 'application/octet-stream';
        $name = $this->cleanName($file);
        $new = $file->store(self::FOLDER.'/'.$rider->id, 'local');
        $old = null;

        try {
            DB::transaction(function () use ($rider, $type, $new, $name, $mime, &$old) {
                $document = $rider->riderDocuments()->where('type', $type->value)->lockForUpdate()->first();
                $old = $document?->file_path;

                $values = [
                    'file_path' => $new,
                    'original_name' => $name,
                    'mime_type' => $mime,
                    'status' => DocumentStatus::Pending->value,
                    'review_note' => null,
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                ];

                if ($document) {
                    $document->update($values);
                } else {
                    $rider->riderDocuments()->create(['type' => $type->value] + $values);
                }
            });
        } catch (Throwable $e) {
            $this->deleteFile($new);

            throw $e;
        }

        $this->deleteFile($old);
        $rider->unsetRelation('riderDocuments');
    }

    /** @throws RiderVerificationException */
    public function replacePhoto(User $rider, UploadedFile $file): void
    {
        $profile = $rider->riderProfile
            ?? throw new RiderVerificationException('Please complete your personal and vehicle details on the Verification page first.');

        $new = $file->store(self::FOLDER.'/'.$rider->id, 'local');
        $old = $profile->profile_photo;

        try {
            $profile->update(['profile_photo' => $new]);
        } catch (Throwable $e) {
            $this->deleteFile($new);

            throw $e;
        }

        $this->deleteFile($old);
    }

    /**
     * Saves the vehicle details. A rider who has no profile yet (an account approved before
     * verification existed) also provides a date of birth here.
     *
     * @param  array<string, mixed>  $data
     */
    public function saveVehicle(User $rider, array $data, ?UploadedFile $letter): void
    {
        if ($letter) {
            $this->replaceDocument($rider, RiderDocumentType::AuthorizationLetter, $letter);
        }

        $values = [
            'vehicle_type' => $data['vehicle_type'],
            'vehicle_brand_model' => $data['vehicle_brand_model'],
            'plate_number' => $data['plate_number'],
            'vehicle_color' => $data['vehicle_color'],
            'vehicle_in_own_name' => $data['vehicle_in_own_name'] === '1',
        ];

        $profile = $rider->riderProfile;

        if ($profile) {
            $profile->update($values);
        } else {
            $rider->riderProfile()->create($values + ['date_of_birth' => $data['date_of_birth']]);
        }

        $rider->unsetRelation('riderProfile');
    }

    /**
     * Where the rider stands: which documents are missing, rejected or still being reviewed.
     *
     * @return array<string, mixed>
     */
    public function summary(User $rider): array
    {
        $profile = $rider->riderProfile;
        $documents = $rider->riderDocuments->keyBy(fn ($document) => $document->type->value);
        $notInOwnName = $profile !== null && ! $profile->vehicle_in_own_name;

        $required = collect(RiderDocumentType::cases())
            ->filter(fn (RiderDocumentType $type) => $type->alwaysRequired()
                || ($type === RiderDocumentType::AuthorizationLetter && $notInOwnName))
            ->values();

        $missing = $required->filter(fn (RiderDocumentType $type) => ! $documents->has($type->value))->values();

        $rejected = $documents
            ->filter(fn ($document) => $document->status === DocumentStatus::Rejected)
            ->map(fn ($document) => $document->type)
            ->values();

        $allApproved = $required->every(
            fn (RiderDocumentType $type) => $documents->get($type->value)?->status === DocumentStatus::Approved
        );

        $incomplete = $profile === null || blank($profile->profile_photo) || $missing->isNotEmpty();

        $state = match (true) {
            $incomplete => 'incomplete',
            $rejected->isNotEmpty() => 'rejected',
            $allApproved => 'verified',
            default => 'pending',
        };

        return [
            'state' => $state,
            'label' => match ($state) {
                'incomplete' => 'Incomplete',
                'rejected' => 'Needs attention',
                'verified' => 'Verified',
                default => 'Under review',
            },
            'badge' => match ($state) {
                'incomplete' => 'be-badge-warning',
                'rejected' => 'be-badge-danger',
                'verified' => 'be-badge-success',
                default => 'be-badge-info',
            },
            'message' => match ($state) {
                'incomplete' => 'Your verification is incomplete. Add your personal and vehicle details and upload every required document.',
                'rejected' => 'Some of your documents need to be replaced. Open Verification to see why.',
                'verified' => 'All your documents are approved.',
                default => 'Your documents are being reviewed by the BinalbaganEats team.',
            },
            'needs_attention' => in_array($state, ['incomplete', 'rejected'], true),
            'profile' => $profile,
            'documents' => $documents,
            'required' => $required,
            'missing' => $missing,
            'rejected' => $rejected,
            'not_in_own_name' => $notInOwnName,
        ];
    }

    // ----------------------------------------------------------------- helpers

    /** @param array<int, string> $stored */
    private function put(User $user, UploadedFile $file, array &$stored): string
    {
        $path = $file->store(self::FOLDER.'/'.$user->id, 'local');
        $stored[] = $path;

        return $path;
    }

    private function cleanName(UploadedFile $file): string
    {
        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));

        return Str::limit($name !== '' ? $name : 'document', 200, '');
    }

    /** Deletes a file only if it lives in the rider documents folder. */
    private function deleteFile(?string $path): void
    {
        if ($path && str_starts_with($path, self::FOLDER.'/')) {
            Storage::disk('local')->delete($path);
        }
    }
}