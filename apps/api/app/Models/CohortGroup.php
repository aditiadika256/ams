<?php

namespace App\Models;

use App\Traits\UserStamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CohortGroup extends Model
{
    use UserStamps;

    protected $fillable = [
        'participant_rule_id', 'name', 'leader_program_access_id', 'sort_order',
        'created_by', 'updated_by',
    ];

    protected $attributes = ['row_status' => 1, 'sort_order' => 0];

    protected $casts = ['sort_order' => 'integer'];

    public function rule(): BelongsTo
    {
        return $this->belongsTo(ParticipantRule::class, 'participant_rule_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(CohortGroupMember::class)->orderBy('id');
    }

    public function leader(): BelongsTo
    {
        return $this->belongsTo(ProgramAccess::class, 'leader_program_access_id');
    }
}
