<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    protected $fillable = [
        'order_code',
        'status',
        'total_amount',
        'machine_id',
        'is_simulated',
        'source',
    ];

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'machine_id' => 'integer',
            'is_simulated' => 'boolean',
        ];
    }

    public function item(): HasOne
    {
        return $this->hasOne(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function dispenseConfirmations(): HasMany
    {
        return $this->hasMany(DispenseConfirmation::class);
    }

    public function toSalesOrder(): array
    {
        $item = $this->item;

        return [
            'id' => $this->id,
            'order_code' => $this->order_code,
            'machine_id' => $this->machine_id,
            'status' => $this->status,
            'total_amount' => $this->total_amount,
            'created_at' => Carbon::parse(
                $this->getRawOriginal('created_at'),
                (string) config('app.timezone', 'UTC'),
            )->timezone('Asia/Jakarta')->toIso8601String(),
            'is_simulated' => $this->is_simulated,
            'source' => $this->source,
            'order_items' => $item === null ? [] : [[
                'product_id' => $item->product_id,
                'product_name' => $item->product_name,
                'slot_id' => $item->slot_id,
                'qty' => $item->qty,
                'unit_price' => $item->unit_price,
                'subtotal' => $item->subtotal,
            ]],
            'payments' => $this->payments->map(fn (Payment $payment): array => [
                'payment_method' => $payment->payment_method,
                'amount' => $payment->amount,
                'status' => $payment->status,
                'created_at' => Carbon::parse(
                    $payment->getRawOriginal('created_at'),
                    (string) config('app.timezone', 'UTC'),
                )->timezone('Asia/Jakarta')->toIso8601String(),
            ])->all(),
        ];
    }
}
