<?php

namespace App\Models;

use App\Enums\QuestionType;
use App\Traits\HasBranchScope;
use App\Traits\UserStamps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Question extends Model
{
    use HasBranchScope, HasFactory, UserStamps;

    protected $hidden = [
        'answer_key',
    ];

    protected $fillable = [
        'branch_id',
        'context_id',
        'bank_id',
        'type',
        'stem',
        'options',
        'answer_key',
        'difficulty',
        'estimated_seconds',
        'tags',
        'status',
        'review_notes',
        'reviewed_by',
        'reviewed_at',
        'points_rewarded',
        'points_awarded_at',
        'row_status',
        'score_weight',
        'explanation',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'type' => QuestionType::class,
        'options' => 'array',
        'answer_key' => 'array',
        'tags' => 'array',
        'score_weight' => 'decimal:2',
        'estimated_seconds' => 'integer',
        'points_rewarded' => 'integer',
        'reviewed_at' => 'datetime',
        'points_awarded_at' => 'datetime',
        'row_status' => 'integer',
    ];

    /**
     * Wacana induk tempat butir soal ini bernaung.
     */
    public function context(): BelongsTo
    {
        return $this->belongsTo(AssessmentContext::class, 'context_id');
    }

    /**
     * Reviewer yang menyetujui atau menolak butir soal.
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Bank soal tempat butir soal ini dikelompokkan.
     */
    public function bank(): BelongsTo
    {
        return $this->belongsTo(QuestionBank::class, 'bank_id');
    }

    /**
     * Scope: Hanya butir soal aktif.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('row_status', 1);
    }
}
