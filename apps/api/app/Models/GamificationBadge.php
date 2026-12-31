<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GamificationBadge extends Model
{
    protected $fillable = ['key', 'title', 'description', 'icon', 'exp_bonus'];

    protected function casts(): array
    {
        return ['exp_bonus' => 'integer'];
    }
}
