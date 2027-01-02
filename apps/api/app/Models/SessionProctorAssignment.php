<?php

namespace App\Models;

use App\Traits\UserStamps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SessionProctorAssignment extends Model
{
    use HasFactory, UserStamps;

    protected $fillable = [
        'exam_room_session_id',
        'user_id',
        'role',
        'assigned_notes',
        'row_status',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'row_status' => 'integer',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(ExamRoomSession::class, 'exam_room_session_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('row_status', 1);
    }

    public function scopeForSessionBranch(Builder $query, ?int $branchId): Builder
    {
        return $query->whereHas('user', fn (Builder $user) => $branchId === null
            ? $user->whereNull('branch_id')
            : $user->where('branch_id', $branchId));
    }
}
