<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Traits\UserStamps;
use App\Traits\HasBranchScope;

class ExamAttempt extends Model
{
    use HasBranchScope, HasFactory, UserStamps;

    protected $fillable = [
        'branch_id',
        'session_id',
        'started_at',
        'submitted_at',
        'score_total',
        'meta',
        'proctor_status',
        'row_status',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'submitted_at' => 'datetime',
        'score_total' => 'decimal:2',
        'meta' => 'array',
        'row_status' => 'integer',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(ExamSession::class, 'session_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(ExamAnswer::class, 'attempt_id');
    }

    public function proctorEvents(): HasMany
    {
        return $this->hasMany(ProctorEvent::class, 'attempt_id');
    }

    public function proctorLogs(): HasMany
    {
        return $this->hasMany(ProctorLog::class, 'exam_attempt_id');
    }

    public function itemResponses(): HasMany
    {
        return $this->hasMany(ExamItemResponse::class, 'exam_attempt_id');
    }
}
