<?php

namespace App\Models;

use App\Traits\UserStamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProgramForumLink extends Model
{
    use UserStamps;

    protected $fillable = [
        'program_id',
        'student_id',
        'title',
        'whatsapp_group_link',
        'status',
        'row_status',
    ];

    protected $attributes = [
        'status' => 'pending_link',
        'row_status' => 1,
    ];

    protected $casts = [
        'row_status' => 'integer',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }
}
