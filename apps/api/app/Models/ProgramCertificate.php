<?php

namespace App\Models;

use App\Traits\UserStamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProgramCertificate extends Model
{
    use UserStamps;

    protected $fillable = [
        'program_access_id',
        'certificate_template_id',
        'certificate_number',
        'snapshot',
        'approval_status',
        'issued_at',
        'approved_at',
        'approved_by',
        'revoked_at',
        'revoked_reason',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'snapshot' => 'array',
        'issued_at' => 'datetime',
        'approved_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function programAccess(): BelongsTo
    {
        return $this->belongsTo(ProgramAccess::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(CertificateTemplate::class, 'certificate_template_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
