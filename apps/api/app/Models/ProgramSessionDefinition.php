<?php

namespace App\Models;

use App\Traits\UserStamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProgramSessionDefinition extends Model
{
    use HasFactory, UserStamps;

    protected $fillable = [
        'title',
        'description',
        'session_mode',
        'duration_minutes',
        'total_meetings',
        'min_attendance_percentage',
        'reschedule_deadline_hours',
        'max_reschedule_count',
        'allow_dynamic_qr',
        'allow_pin_checkin',
        'row_status',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'duration_minutes' => 'integer',
        'total_meetings' => 'integer',
        'min_attendance_percentage' => 'decimal:2',
        'reschedule_deadline_hours' => 'integer',
        'max_reschedule_count' => 'integer',
        'allow_dynamic_qr' => 'boolean',
        'allow_pin_checkin' => 'boolean',
        'row_status' => 'integer',
    ];

    public function scheduledSessions(): HasMany
    {
        return $this->hasMany(ScheduledClassSession::class, 'session_definition_id');
    }

    public function scopeActive($query)
    {
        return $query->where('row_status', 1);
    }
}
