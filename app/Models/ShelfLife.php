<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShelfLife extends Model
{
    protected $fillable = [
        'slot_code',
        'product_name',
        'last_restocked_at',
        'shelf_life_hours',
    ];

    protected function casts(): array
    {
        return [
            'last_restocked_at' => 'datetime',
            'shelf_life_hours' => 'integer',
        ];
    }
}
