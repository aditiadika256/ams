<?php

namespace App\Models;

use App\Traits\UserStamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProgramBatchInstallmentOverride extends Model
{
    use UserStamps;

    protected $fillable = [
        'program_batch_id',
        'program_installment_id',
        'amount_mode',
        'amount',
        'amount_percentage',
        'due_days_offset',
        'session_quota_unlock',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'amount_percentage' => 'decimal:4',
        'due_days_offset' => 'integer',
        'session_quota_unlock' => 'integer',
    ];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ProgramBatch::class, 'program_batch_id');
    }

    public function installment(): BelongsTo
    {
        return $this->belongsTo(ProgramInstallment::class);
    }
}
