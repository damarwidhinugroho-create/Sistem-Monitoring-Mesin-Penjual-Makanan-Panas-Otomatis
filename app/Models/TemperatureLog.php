<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TemperatureLog extends Model
{
    public const STALE_AFTER_MINUTES = 3;

    protected $fillable = [
        'device_id',
        'temperature',
        'status',
        'recorded_at',
    ];

    protected $casts = [
        'temperature' => 'float',
        'recorded_at' => 'datetime',
    ];
}
