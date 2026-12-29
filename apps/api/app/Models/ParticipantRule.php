<?php

namespace App\Models;

use App\Traits\UserStamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ParticipantRule extends Model
{
    use UserStamps;

    protected $fillable = ['program_batch_id', 'max_group_size', 'created_by', 'updated_by'];

    protected $attributes = ['row_status' => 1];

    protected $casts = ['max_group_size' => 'integer'];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ProgramBatch::class, 'program_batch_id');
    }

    public function groups(): HasMany
    {
        return $this->hasMany(CohortGroup::class)->orderBy('sort_order')->orderBy('id');
    }
}
