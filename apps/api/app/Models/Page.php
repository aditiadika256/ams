<?php

namespace App\Models;

use App\Traits\UserStamps;
use Illuminate\Database\Eloquent\Model;

class Page extends Model
{
    use UserStamps;

    protected $fillable = [
        'title',
        'slug',
        'content',
        'status',
        'meta_title',
        'meta_description',
        'excerpt',
        'editor_mode',
        'content_format',
        'template',
        'show_in_footer',
        'author_id',
    ];

    protected function casts(): array
    {
        return [
            'show_in_footer' => 'boolean',
        ];
    }

    public function scopePublished($query)
    {
        return $query->where('status', 'published');
    }
}
