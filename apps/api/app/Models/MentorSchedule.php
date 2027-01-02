<?php

namespace App\Models;

use App\Traits\HasBranchScope;
use App\Traits\UserStamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MentorSchedule extends Model
{
    use HasBranchScope, HasFactory, UserStamps;

    protected $fillable = [
        'mentor_id',
        'branch_id',
        'physical_room_id',
        'title',
        'description',
        'subject',
        'learning_topic',
        'location',
        'status',
        'slot_status',
        'guest_email',
        'color_hex',
        'start_time',
        'end_time',
        'duration_minutes',
        'is_active',
        'row_status',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'start_time' => 'datetime',
        'end_time' => 'datetime',
        'duration_minutes' => 'integer',
        'is_active' => 'boolean',
        'row_status' => 'integer',
    ];

    public function mentor(): BelongsTo
    {
        return $this->belongsTo(Mentor::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function physicalRoom(): BelongsTo
    {
        return $this->belongsTo(PhysicalRoom::class);
    }

    public function scopeActive($query)
    {
        return $query->where('row_status', 1);
    }
}
