<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DatabaseBackup extends Model
{
    protected $fillable = [
        'type',
        'status',
        'storage_disk',
        'object_key',
        'file_name',
        'database_driver',
        'size_bytes',
        'sha256',
        'verified_at',
        'deleted_at',
        'created_by',
        'source_backup_id',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'verified_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function sourceBackup(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_backup_id');
    }
}
