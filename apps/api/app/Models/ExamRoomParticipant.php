<?php

namespace App\Models;

use App\Traits\UserStamps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamRoomParticipant extends Model
{
    use HasFactory, UserStamps;

    protected $fillable = [
        'exam_room_session_id',
        'user_id',
        'program_access_id',
        'seat_number',
        'attendance_status',
        'checked_in_at',
        'row_status',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'checked_in_at' => 'datetime',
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

    public function programAccess(): BelongsTo
    {
        return $this->belongsTo(ProgramAccess::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('row_status', 1);
    }

    public function scopeForSessionBranch(Builder $query, ?int $branchId): Builder
    {
        return $query
            ->whereHas('user', fn (Builder $user) => $branchId === null
                ? $user->whereNull('branch_id')
                : $user->where('branch_id', $branchId))
            ->where(function (Builder $participants) use ($branchId) {
                $participants->whereNull('program_access_id')
                    ->orWhereHas('programAccess.batch', fn (Builder $batch) => $branchId === null
                        ? $batch->whereNull('branch_id')
                        : $batch->where('branch_id', $branchId));

                if ($branchId === null) {
                    $participants->orWhereHas('programAccess', fn (Builder $access) => $access->whereNull('program_batch_id'));
                }
            });
    }
}
