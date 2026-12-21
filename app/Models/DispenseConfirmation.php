<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DispenseConfirmation extends Model
{
    protected $fillable = [
        'order_id',
        'slot_code',
        'status',
        'confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'confirmed_at' => 'datetime',
        ];
    }
}
