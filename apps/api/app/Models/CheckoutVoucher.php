<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CheckoutVoucher extends Model
{
    protected $fillable = [
        'code',
        'scope',
        'discount_type',
        'discount_value',
        'minimum_subtotal',
        'maximum_discount',
        'usage_limit',
        'used_count',
        'starts_at',
        'expires_at',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:2',
            'minimum_subtotal' => 'decimal:2',
            'maximum_discount' => 'decimal:2',
            'used_count' => 'integer',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }
}
