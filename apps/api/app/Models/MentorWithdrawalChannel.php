<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MentorWithdrawalChannel extends Model
{
    protected $fillable = [
        'bank_name',
        'bank_account_number',
        'bank_account_name',
    ];

    protected $hidden = [
        'bank_account_number',
        'bank_account_name',
    ];

    protected function casts(): array
    {
        return [
            'bank_account_number' => 'encrypted',
            'bank_account_name' => 'encrypted',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
