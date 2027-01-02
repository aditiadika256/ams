<?php

namespace App\Models;

use App\Traits\HasBranchScope;
use App\Traits\UserStamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Order extends Model
{
    use HasBranchScope, HasFactory, UserStamps;

    protected $fillable = [
        'branch_id',
        'user_id',
        'status',
        'total',
        'currency',
        'payment_provider',
        'payment_reference',
        'payment_account_id',
        'payment_account_snapshot',
        'payment_received_by',
        'payment_received_at',
        'snap_token',
        'meta',
        'paid_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'total' => 'decimal:2',
        'meta' => 'array',
        'payment_account_snapshot' => 'array',
        'payment_received_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function paymentAccount(): BelongsTo
    {
        return $this->belongsTo(PaymentAccount::class);
    }

    public function paymentReceivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payment_received_by');
    }

    public function paymentAttempts(): MorphMany
    {
        return $this->morphMany(PaymentAttempt::class, 'payable');
    }

    public function programs(): BelongsToMany
    {
        return $this->belongsToMany(Program::class, 'order_items')
            ->withPivot(['program_batch_id', 'unit_price', 'currency', 'quantity'])
            ->withTimestamps();
    }

    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }
}
