<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkspaceSchedulePreference extends Model
{
    protected $fillable = ['user_id', 'week_start', 'hidden_program_ids', 'program_colors'];

    protected function casts(): array
    {
        return [
            'week_start' => 'date',
            'hidden_program_ids' => 'array',
            'program_colors' => 'array',
        ];
    }
}
