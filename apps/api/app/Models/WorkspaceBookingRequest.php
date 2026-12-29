<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkspaceBookingRequest extends Model
{
    protected $fillable = [
        'user_id',
        'mentor_id',
        'subject',
        'notes',
        'status',
        'mentor_note',
        'admin_note',
        'scheduled_start',
        'scheduled_end',
        'reviewed_at',
        'cancelled_at',
        'payload',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_start' => 'datetime',
            'scheduled_end' => 'datetime',
            'reviewed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'payload' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }
}
