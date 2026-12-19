<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AlertHistory extends Model
{
    protected $fillable = [
        'device_id',
        'min_threshold',
        'triggered_temperature',
        'status',
        'telegram_sent',
        'triggered_at',
        'resolved_at',
    ];

    protected $casts = [
        'min_threshold' => 'float',
        'triggered_temperature' => 'float',
        'telegram_sent' => 'boolean',
        'triggered_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::created(function (AlertHistory $alert): void {
            $excessCount = max(0, static::count() - 50);

            if ($excessCount > 0) {
                static::query()
                    ->orderBy('id')
                    ->limit($excessCount)
                    ->delete();
            }
        });
    }
}
