<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GamificationProfile extends Model
{
    protected $fillable = ['user_id', 'current_rank_id', 'exp', 'study_streak', 'last_streak_date'];

    protected function casts(): array
    {
        return [
            'exp' => 'integer',
            'study_streak' => 'integer',
            'last_streak_date' => 'date',
        ];
    }

    public function rank(): BelongsTo
    {
        return $this->belongsTo(GamificationRank::class, 'current_rank_id');
    }
}
