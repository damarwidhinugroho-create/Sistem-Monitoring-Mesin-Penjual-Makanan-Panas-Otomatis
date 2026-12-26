<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\QueryException;
use Tests\TestCase;

class SimulationOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_simulation_order_rejects_multiple_products(): void
    {
        $this->post('/login', [
            'username' => 'simulasiorder',
            'password' => 'password',
        ]);

        $this->post('/sales/simulate', [
            'machine_id' => 3,
            'slot_code' => 'A01',
            'qty' => 1,
            'payment_method' => 'qris',
            'items' => [
                ['slot_code' => 'A01', 'qty' => 1],
                ['slot_code' => 'A02', 'qty' => 1],
            ],
        ])->assertSessionHasErrors('items');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_simulation_order_rejects_multiple_order_items(): void
    {
        $this->post('/login', [
            'username' => 'simulasiorder',
            'password' => 'password',
        ]);

        $this->post('/sales/simulate', [
            'machine_id' => 3,
            'slot_code' => 'A01',
            'qty' => 1,
            'payment_method' => 'qris',
            'order_items' => [
                ['slot_code' => 'A01', 'qty' => 1],
                ['slot_code' => 'A02', 'qty' => 1],
            ],
        ])->assertSessionHasErrors('order_items');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_an_order_cannot_have_a_second_product_record(): void
    {
        $order = Order::query()->create([
            'order_code' => 'SIM-ONE-PRODUCT',
            'status' => 'completed',
            'total_amount' => 10000,
            'machine_id' => 3,
            'is_simulated' => true,
            'source' => 'simulation',
        ]);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_name' => 'Produk pertama',
            'slot_id' => 'A01',
            'qty' => 1,
            'unit_price' => 10000,
            'subtotal' => 10000,
        ]);

        $this->expectException(QueryException::class);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_name' => 'Produk kedua',
            'slot_id' => 'A02',
            'qty' => 1,
            'unit_price' => 10000,
            'subtotal' => 10000,
        ]);
    }
}
