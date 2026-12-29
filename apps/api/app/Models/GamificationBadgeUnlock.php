<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GamificationBadgeUnlock extends Model
{
    protected $fillable = ['user_id', 'badge_id', 'unlocked_at'];

    public function badge(): BelongsTo
    {
        return $this->belongsTo(GamificationBadge::class, 'badge_id');
    }

    protected function casts(): array
    {
        return ['unlocked_at' => 'datetime'];
    }
}
