<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GamificationMission extends Model
{
    protected $fillable = [
        'key',
        'title',
        'description',
        'category',
        'target',
        'exp_reward',
        'point_reward',
        'starts_at',
        'expires_at',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'target' => 'integer',
            'exp_reward' => 'integer',
            'point_reward' => 'integer',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function progress(): HasMany
    {
        return $this->hasMany(GamificationMissionProgress::class, 'mission_id');
    }
}
