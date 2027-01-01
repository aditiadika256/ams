<?php

namespace App\Models;

use App\Traits\UserStamps;
use App\Traits\HasBranchScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuestionBank extends Model
{
    use HasBranchScope, HasFactory, UserStamps;

    protected $fillable = [
        'branch_id',
        'name',
        'level',
        'subject',
        'classes',
        'row_status',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'classes' => 'array',
        'row_status' => 'integer',
    ];

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class, 'bank_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('row_status', 1);
    }
}
