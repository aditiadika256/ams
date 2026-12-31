<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkspaceBookingRequest extends Model
{
    protected $fillable = [
        'user_id',
        'mentor_id',
        'source_flow',
        'program_access_id',
        'available_time_id',
        'subject',
        'notes',
        'status',
        'mentor_note',
        'admin_note',
        'scheduled_start',
        'scheduled_end',
        'requested_date',
        'start_time',
        'end_time',
        'mode',
        'location',
        'topic',
        'student_offered_fee',
        'admin_approved_student_fee',
        'mentor_fee',
        'platform_margin',
        'wallet_hold_id',
        'student_note',
        'admin_reviewed_by',
        'mentor_responded_at',
        'completed_at',
        'completed_by',
        'reviewed_at',
        'cancelled_at',
        'payload',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_start' => 'datetime',
            'scheduled_end' => 'datetime',
            'requested_date' => 'date',
            'student_offered_fee' => 'decimal:2',
            'admin_approved_student_fee' => 'decimal:2',
            'mentor_fee' => 'decimal:2',
            'platform_margin' => 'decimal:2',
            'mentor_responded_at' => 'datetime',
            'completed_at' => 'datetime',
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

    public function mentorProfile(): BelongsTo
    {
        return $this->belongsTo(Mentor::class, 'mentor_id', 'user_id');
    }

    public function programAccess(): BelongsTo
    {
        return $this->belongsTo(ProgramAccess::class);
    }

    public function walletHold(): BelongsTo
    {
        return $this->belongsTo(WalletHold::class);
    }
}
