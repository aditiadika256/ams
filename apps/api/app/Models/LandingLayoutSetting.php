<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LandingLayoutSetting extends Model
{
    protected $fillable = [
        'announcement_bar',
        'popups',
        'branding',
        'footer',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'announcement_bar' => 'array',
            'popups' => 'array',
            'branding' => 'array',
            'footer' => 'array',
        ];
    }
}
