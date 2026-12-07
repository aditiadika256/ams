<?php

namespace App\Models;

use App\Traits\UserStamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProgramExternalLink extends Model
{
    use HasFactory, UserStamps;

    protected $fillable = [
        'program_id',
        'program_section_id',
        'title',
        'target_url',
        'description',
        'is_open_new_tab',
        'sort_order',
        'is_locked_by_installment',
        'row_status',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_open_new_tab' => 'boolean',
        'sort_order' => 'integer',
        'is_locked_by_installment' => 'boolean',
        'row_status' => 'integer',
    ];

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function scopeActive($query)
    {
        return $query->where('row_status', 1);
    }
}
