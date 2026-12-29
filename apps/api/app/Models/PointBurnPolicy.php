<?php

namespace App\Models;

use App\Traits\UserStamps;
use Illuminate\Database\Eloquent\Model;

class PointBurnPolicy extends Model
{
    use UserStamps;

    protected $fillable = ['scope', 'expiry_days', 'created_by', 'updated_by'];

    protected $casts = [
        'expiry_days' => 'integer',
    ];

    public static function global(): self
    {
        return static::query()->firstOrCreate(
            ['scope' => 'global'],
            ['expiry_days' => 180]
        );
    }
}
