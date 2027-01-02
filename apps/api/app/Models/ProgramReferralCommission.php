<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProgramReferralCommission extends Model
{
    protected $fillable = [
        'voucher_redemption_id',
        'mentor_id',
        'payment_key',
        'payment_type',
        'payment_reference',
        'received_amount',
        'commission_rate',
        'commission_amount',
        'status',
        'reviewed_by',
        'reviewed_at',
        'review_note',
    ];

    protected function casts(): array
    {
        return [
            'received_amount' => 'decimal:2',
            'commission_rate' => 'decimal:2',
            'commission_amount' => 'decimal:2',
            'reviewed_at' => 'datetime',
        ];
    }

    public function voucherRedemption(): BelongsTo
    {
        return $this->belongsTo(CheckoutVoucherRedemption::class, 'voucher_redemption_id');
    }

    public function mentor(): BelongsTo
    {
        return $this->belongsTo(Mentor::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
