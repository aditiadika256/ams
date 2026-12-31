<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GamificationStreakCheckin extends Model
{
    protected $fillable = ['user_id', 'checkin_date', 'bonus_exp'];

    protected function casts(): array
    {
        return [
            'checkin_date' => 'date',
            'bonus_exp' => 'integer',
        ];
    }
}
