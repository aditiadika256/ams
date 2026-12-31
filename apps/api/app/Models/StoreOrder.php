<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StoreOrder extends Model
{
    protected $fillable = [
        'user_id', 'order_number', 'status', 'total_points', 'total_cash',
        'payment_method', 'shipping_name', 'shipping_phone', 'shipping_address',
        'shipping_city', 'shipping_postal_code', 'tracking_number', 'notes',
        'cancelled_at', 'cancel_reason', 'confirmed_at', 'received_at',
        'refunded_at', 'refund_reason',
    ];

    protected $casts = [
        'total_points' => 'integer',
        'total_cash' => 'decimal:2',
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
}
