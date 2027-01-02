<?php

namespace App\Models;

use App\Traits\HasBranchScope;
use App\Traits\UserStamps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamRoomSession extends Model
{
    use HasBranchScope, HasFactory, UserStamps;

    protected $fillable = [
        'exam_package_id',
        'program_id',
        'batch_id',
        'branch_id',
        'physical_room_id',
        'title',
        'delivery_type',
        'session_date',
        'start_time',
        'end_time',
        'duration_minutes',
        'max_capacity',
        'current_participants_count',
        'session_token',
        'token_generated_at',
        'status',
        'allow_late_entry',
        'late_entry_limit_minutes',
        'row_status',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'session_date' => 'date',
        'duration_minutes' => 'integer',
        'max_capacity' => 'integer',
        'current_participants_count' => 'integer',
        'token_generated_at' => 'datetime',
        'allow_late_entry' => 'boolean',
        'late_entry_limit_minutes' => 'integer',
        'row_status' => 'integer',
    ];

    public function package(): BelongsTo
    {
        return $this->belongsTo(ExamPackage::class, 'exam_package_id');
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class, 'program_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ProgramBatch::class, 'batch_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function physicalRoom(): BelongsTo
    {
        return $this->belongsTo(PhysicalRoom::class, 'physical_room_id');
    }

    public function proctorAssignments(): HasMany
    {
        return $this->hasMany(SessionProctorAssignment::class, 'exam_room_session_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(ExamRoomParticipant::class, 'exam_room_session_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('row_status', 1);
    }
}
