<?php

namespace App\Models;

use App\Traits\UserStamps;
use Illuminate\Database\Eloquent\Model;

class LearningTopic extends Model
{
    use UserStamps;

    protected $fillable = [
        'code',
        'name',
        'group',
        'description',
        'sort_order',
        'is_active',
        'row_status',
    ];

    protected $attributes = [
        'sort_order' => 0,
        'is_active' => true,
        'row_status' => 1,
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
        'row_status' => 'integer',
    ];
}
