<?php

namespace App\Models;

use App\Traits\HasBranchScope;
use App\Traits\UserStamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ScheduledClassSession extends Model
{
    use HasBranchScope, HasFactory, UserStamps;

    protected $fillable = [
        'session_definition_id',
        'program_id',
        'batch_id',
        'branch_id',
        'physical_room_id',
        'mentor_id',
        'mentor_schedule_id',
        'title',
        'meeting_number',
        'scheduled_start',
        'scheduled_end',
        'actual_started_at',
        'actual_ended_at',
        'status',
        'session_token',
        'checkin_pin',
        'qr_payload',
        'virtual_meeting_url',
        'documentation_photo_url',
        'mentor_notes',
        'row_status',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'meeting_number' => 'integer',
        'scheduled_start' => 'datetime',
        'scheduled_end' => 'datetime',
        'actual_started_at' => 'datetime',
        'actual_ended_at' => 'datetime',
        'row_status' => 'integer',
    ];

    public function sessionDefinition(): BelongsTo
    {
        return $this->belongsTo(ProgramSessionDefinition::class, 'session_definition_id');
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function physicalRoom(): BelongsTo
    {
        return $this->belongsTo(PhysicalRoom::class);
    }

    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }

    public function mentorSchedule(): BelongsTo
    {
        return $this->belongsTo(MentorSchedule::class, 'mentor_schedule_id');
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(SessionAttendanceRecord::class, 'scheduled_class_session_id');
    }

    public function scopeActive($query)
    {
        return $query->where('row_status', 1);
    }
}
