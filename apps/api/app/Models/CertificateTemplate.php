<?php

namespace App\Models;

use App\Traits\UserStamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CertificateTemplate extends Model
{
    use HasFactory, UserStamps;

    protected $fillable = [
        'program_id',
        'name',
        'serial_prefix',
        'signer_name',
        'signer_title',
        'background_image_url',
        'layout_config',
        'min_cbt_score',
        'min_attendance_percentage',
        'requires_manual_approval',
        'is_active',
        'row_status',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'layout_config' => 'array',
        'min_cbt_score' => 'decimal:2',
        'min_attendance_percentage' => 'decimal:2',
        'requires_manual_approval' => 'boolean',
        'is_active' => 'boolean',
        'row_status' => 'integer',
    ];

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(ProgramCertificate::class);
    }

    /**
     * Generate a URL-safe single-segment certificate serial number.
     */
    public static function formatSerial(?self $template): string
    {
        $rawPrefix = $template?->serial_prefix ?: 'ARK-PRG';
        $safePrefix = strtoupper(trim((string) preg_replace('/[^A-Za-z0-9-]+/', '-', $rawPrefix), '-'));
        if ($safePrefix === '') {
            $safePrefix = 'ARK-PRG';
        }

        return $safePrefix . '-' . date('Ym') . '-' . strtoupper(Str::random(6));
    }
}
