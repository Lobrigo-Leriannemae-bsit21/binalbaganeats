<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiderProfile extends Model
{
    // user_id is set through $user->riderProfile()->create(...), never from input.
    protected $fillable = [
        'date_of_birth',
        'vehicle_type',
        'vehicle_brand_model',
        'plate_number',
        'vehicle_color',
        'vehicle_in_own_name',
        'profile_photo',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'vehicle_in_own_name' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Address of the (private) photo, served only to the rider. The "v" part changes when the
     * photo is replaced, so the browser never shows an old picture.
     */
    protected function photoUrl(): Attribute
    {
        return Attribute::get(fn () => $this->profile_photo
            ? route('rider.files.show', 'photo').'?v='.substr(md5($this->profile_photo), 0, 8)
            : null);
    }
}