<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LandingSection extends Model
{
    protected $fillable = [
        'section_key',
        'type',
        'name',
        'column_span',
        'sort_order',
        'is_enabled',
        'data',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'is_enabled' => 'boolean',
        ];
    }
}
