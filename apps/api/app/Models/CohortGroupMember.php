<?php

namespace App\Models;

use App\Traits\UserStamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CohortGroupMember extends Model
{
    use UserStamps;

    protected $fillable = [
        'cohort_group_id', 'program_access_id', 'created_by', 'updated_by',
    ];

    protected $attributes = ['row_status' => 1];

    public function group(): BelongsTo
    {
        return $this->belongsTo(CohortGroup::class, 'cohort_group_id');
    }

    public function programAccess(): BelongsTo
    {
        return $this->belongsTo(ProgramAccess::class);
    }
}
