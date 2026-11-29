<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use App\Enums\RiderDocumentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiderDocument extends Model
{
    // Created and changed only by RiderVerificationService and the admin review (Phase 4).
    protected $fillable = [
        'type',
        'file_path',
        'original_name',
        'mime_type',
        'status',
        'review_note',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => RiderDocumentType::class,
            'status' => DocumentStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPdf(): bool
    {
        return $this->mime_type === 'application/pdf';
    }
}