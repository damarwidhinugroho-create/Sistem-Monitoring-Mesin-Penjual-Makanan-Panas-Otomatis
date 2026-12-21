<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RestockLog extends Model
{
    protected $fillable = [
        'slot_code',
        'product_name',
        'quantity_added',
        'restocked_at',
        'operator_name',
    ];

    protected function casts(): array
    {
        return ['restocked_at' => 'datetime'];
    }
}
