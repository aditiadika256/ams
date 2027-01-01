<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class PaymentAttempt extends Model
{
    protected $attributes = [
        'currency' => 'IDR',
        'status' => 'pending',
    ];

    protected $fillable = [
        'provider',
        'channel',
        'amount',
        'currency',
        'local_reference',
        'provider_reference',
        'status',
        'payment_url',
        'expires_at',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }
}
