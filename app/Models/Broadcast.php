<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Broadcast extends Model
{
    // Written only by BroadcastService, never from raw request data.
    protected $fillable = ['sent_by', 'title', 'message', 'audience', 'recipients_count'];

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}