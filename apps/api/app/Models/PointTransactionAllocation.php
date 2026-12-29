<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PointTransactionAllocation extends Model
{
    protected $fillable = ['transaction_id', 'earned_transaction_id', 'amount'];

    protected $casts = [
        'amount' => 'integer',
    ];

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(PointTransaction::class);
    }

    public function earnedTransaction(): BelongsTo
    {
        return $this->belongsTo(PointTransaction::class, 'earned_transaction_id');
    }
}
