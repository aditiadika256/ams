<?php

namespace App\Models;

use App\Traits\UserStamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SessionAttendanceRecord extends Model
{
    use HasFactory, UserStamps;

    protected $fillable = [
        'scheduled_class_session_id',
        'student_id',
        'enrollment_id',
        'attendance_status',
        'checkin_method',
        'checkin_at',
        'override_reason',
        'is_rescheduled',
        'reschedule_count',
        'reschedule_requested_at',
        'reschedule_reason',
        'feedback_rating',
        'feedback_criteria',
        'feedback_notes',
        'mentor_evaluation_notes',
        'row_status',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'checkin_at' => 'datetime',
        'is_rescheduled' => 'boolean',
        'reschedule_count' => 'integer',
        'reschedule_requested_at' => 'datetime',
        'feedback_rating' => 'integer',
        'feedback_criteria' => 'array',
        'row_status' => 'integer',
    ];

    public function classSession(): BelongsTo
    {
        return $this->belongsTo(ScheduledClassSession::class, 'scheduled_class_session_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function scopeActive($query)
    {
        return $query->where('row_status', 1);
    }
}
