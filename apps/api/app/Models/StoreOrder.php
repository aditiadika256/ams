<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class StoreOrder extends Model
{
    protected $fillable = [
        'user_id', 'order_number', 'status', 'total_points', 'total_cash',
        'payment_method', 'shipping_name', 'shipping_phone', 'shipping_address',
        'shipping_city', 'shipping_postal_code', 'tracking_number', 'notes',
        'payment_account_id', 'payment_account_snapshot', 'payment_status',
        'cash_received_by', 'cash_received_at', 'cash_received_branch_id',
        'shipping_method', 'subtotal_cash', 'shipping_cost', 'discount_cash',
        'shipping_discount_cash', 'promo_code', 'shipping_voucher_code',
        'payment_provider', 'payment_channel',
        'cancelled_at', 'cancel_reason', 'confirmed_at', 'received_at',
        'refunded_at', 'refund_reason',
    ];

    protected $casts = [
        'total_points' => 'integer',
        'total_cash' => 'decimal:2',
        'subtotal_cash' => 'decimal:2',
        'shipping_cost' => 'decimal:2',
        'discount_cash' => 'decimal:2',
        'shipping_discount_cash' => 'decimal:2',
        'payment_account_snapshot' => 'array',
        'cash_received_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'received_at' => 'datetime',
        'refunded_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(StoreOrderItem::class);
    }

    public function paymentAccount(): BelongsTo
    {
        return $this->belongsTo(PaymentAccount::class);
    }

    public function paymentAttempts(): MorphMany
    {
        return $this->morphMany(PaymentAttempt::class, 'payable');
    }
}
