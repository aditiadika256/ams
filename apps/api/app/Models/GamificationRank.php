<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GamificationRank extends Model
{
    protected $fillable = ['key', 'title', 'min_exp', 'description'];

    protected function casts(): array
    {
        return ['min_exp' => 'integer'];
    }
}
