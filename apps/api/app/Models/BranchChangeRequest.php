<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BranchChangeRequest extends Model
{
    protected $fillable = [
        'user_id',
        'from_branch_id',
        'to_branch_id',
        'from_mentor_branch_id',
        'to_mentor_branch_id',
        'reason',
        'status',
        'reviewed_by',
        'decision_note',
        'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fromBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'from_branch_id');
    }

    public function toBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'to_branch_id');
    }

    public function fromMentorBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'from_mentor_branch_id');
    }

    public function toMentorBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'to_mentor_branch_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
