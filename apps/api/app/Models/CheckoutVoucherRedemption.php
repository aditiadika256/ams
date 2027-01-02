<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CheckoutVoucherRedemption extends Model
{
    protected $fillable = [
        'checkout_voucher_id',
        'order_id',
        'store_order_id',
        'referral_mentor_id',
        'code_snapshot',
        'discount_amount',
        'commission_rate',
        'status',
        'consumed_at',
        'released_at',
    ];

    protected function casts(): array
    {
        return [
            'discount_amount' => 'decimal:2',
            'commission_rate' => 'decimal:2',
            'consumed_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(CheckoutVoucher::class, 'checkout_voucher_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function storeOrder(): BelongsTo
    {
        return $this->belongsTo(StoreOrder::class);
    }

    public function referralMentor(): BelongsTo
    {
        return $this->belongsTo(Mentor::class, 'referral_mentor_id');
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(ProgramReferralCommission::class, 'voucher_redemption_id');
    }
}
