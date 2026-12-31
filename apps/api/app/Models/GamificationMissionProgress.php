<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GamificationMissionProgress extends Model
{
    protected $fillable = ['user_id', 'mission_id', 'progress', 'claimed_at'];

    protected function casts(): array
    {
        return [
            'progress' => 'integer',
            'claimed_at' => 'datetime',
        ];
    }
}
