<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\UserStamps;

class Branch extends Model
{
    use HasFactory, UserStamps;

    protected $fillable = [
        'name',
        'code',
        'type',
        'province',
        'city',
        'address',
        'phone',
        'email',
        'maps_url',
        'front_photo_url',
        'operational_whatsapp',
        'operational_email',
        'pj_name',
        'pj_phone',
        'pj_email',
        'expires_at',
        'manager_id',
        'row_status',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'row_status' => 'integer',
        'expires_at' => 'datetime',
        'point_to_cash_ratio' => 'decimal:2',
        'point_expiry_days' => 'integer',
    ];

    public function manager()
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }
}
