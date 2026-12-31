<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkspaceScheduleQuota extends Model
{
    protected $fillable = ['user_id', 'total', 'used'];

    protected function casts(): array
    {
        return [
            'total' => 'integer',
            'used' => 'integer',
        ];
    }
}
