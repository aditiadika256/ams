<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
        'reserved_count',
        'starts_at',
        'expires_at',
        'is_active',
        'referral_mentor_id',
        'commission_rate',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:2',
            'minimum_subtotal' => 'decimal:2',
            'maximum_discount' => 'decimal:2',
            'used_count' => 'integer',
            'reserved_count' => 'integer',
            'commission_rate' => 'decimal:2',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function referralMentor(): BelongsTo
    {
        return $this->belongsTo(Mentor::class, 'referral_mentor_id');
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(CheckoutVoucherRedemption::class);
    }
}
