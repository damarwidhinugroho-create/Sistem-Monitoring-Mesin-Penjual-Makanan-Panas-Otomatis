<?php

namespace Tests\Feature;

use App\Enums\SalesPeriod;
use App\Models\Sale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SaleApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config([
            'app.api_vending_url' => 'https://vending.example.test/api/v1',
            'app.api_vending_email' => 'operator@example.test',
            'app.api_vending_password' => 'password',
        ]);
    }

    public function test_sale_model_filters_machine_3_and_keeps_old_api_orders(): void
    {
        Carbon::setTestNow(Carbon::parse('2025-01-01 10:00:00Z'));

        Http::fake([
            'https://vending.example.test/api/v1/inventory' => Http::response([
                'data' => [
                    [
                        'machine_id' => 3,
                        'status' => 'ONLINE',
                        'quantity' => 8,
                    ],
                ],
            ], 200),
            'https://vending.example.test/api/v1/auth/login' => Http::response([
                'data' => ['token' => 'sales-token'],
            ], 200),
            'https://vending.example.test/api/v1/orders*' => Http::response([
                'data' => [
                    'orders' => [
                        [
                            'id' => 41,
                            'order_code' => 'ORD-MACHINE-3',
                            'machine_id' => 3,
                            'status' => 'completed',
                            'total_amount' => '25000.00',
                            'created_at' => '2025-01-01T10:00:00Z',
                            'order_items' => [
                                [
                                    'product_id' => 7,
                                    'product' => ['name' => 'Mie Tarempa'],
                                    'qty' => 2,
                                    'unit_price' => '12000.00',
                                    'subtotal' => '24000.00',
                                ],
                            ],
                        ],
                        [
                            'id' => 42,
                            'order_code' => 'ORD-MACHINE-4',
                            'machine_id' => 4,
                            'status' => 'completed',
                            'total_amount' => '90000.00',
                            'created_at' => '2025-01-01T11:00:00Z',
                            'order_items' => [
                                [
                                    'product_id' => 8,
                                    'product' => ['name' => 'Produk Mesin 4'],
                                    'qty' => 1,
                                    'unit_price' => '90000.00',
                                ],
                            ],
                        ],
                        [
                            'id' => 43,
                            'order_code' => 'ORD-PENDING',
                            'machine_id' => 3,
                            'status' => 'pending',
                            'total_amount' => '50000.00',
                            'created_at' => '2025-01-01T11:30:00Z',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $sales = Sale::fetchSalesData(SalesPeriod::Jam);

        $this->assertNull($sales['error']);
        $this->assertSame(1, $sales['metrics']['transaction_count']);
        $this->assertSame(25000.0, $sales['metrics']['total_revenue']);
        $this->assertSame('Mie Tarempa', $sales['product_performance'][0]['product']);
        $this->assertSame('Mie Tarempa', $sales['transactions'][0]['product']);
        $this->assertStringContainsString('Rp24.000', $sales['transactions'][0]['amount']);
        $this->assertSame(['13:00', '14:00', '15:00', '16:00', '17:00'], $sales['chart']['labels']);
        $this->assertSame([0.0, 0.0, 0.0, 0.0, 25000.0], $sales['chart']['values']);

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/api/v1/orders')
            && $request->data()['machine_id'] === 3
            && $request->data()['status'] === 'completed');

        Carbon::setTestNow();
    }

    public function test_sale_model_uses_payment_amount_and_refund_for_chart(): void
    {
        Carbon::setTestNow(Carbon::parse('2025-01-01 13:00:00Z'));

        Http::fake([
            'https://vending.example.test/api/v1/auth/login' => Http::response([
                'data' => ['token' => 'payment-token'],
            ], 200),
            'https://vending.example.test/api/v1/orders*' => Http::response([
                'data' => [
                    [
                        'id' => 44,
                        'machine_id' => 3,
                        'status' => 'completed',
                        'created_at' => null,
                        'payments' => [
                            [
                                'status' => 'completed',
                                'amount' => '30000',
                                'created_at' => '2025-01-01T12:30:00Z',
                            ],
                        ],
                        'payment_refunds' => [
                            [
                                'refund_amount' => '5000',
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $sales = Sale::fetchSalesData(SalesPeriod::Hari);

        $this->assertSame(25000.0, $sales['metrics']['total_revenue']);
        $this->assertSame([
            'Sab, 28 Des',
            'Min, 29 Des',
            'Sen, 30 Des',
            'Sel, 31 Des',
            'Rab, 01 Jan',
        ], $sales['chart']['labels']);
        $this->assertCount(5, $sales['chart']['values']);
        $this->assertSame(25000.0, $sales['chart']['values'][4]);

        Carbon::setTestNow();
    }

    public function test_sale_model_relogs_in_once_after_a_401_and_retries_orders(): void
    {
        Http::fake([
            'https://vending.example.test/api/v1/auth/login' => Http::sequence()
                ->push(['data' => ['token' => 'expired-token']], 200)
                ->push(['data' => ['token' => 'fresh-token']], 200),
            'https://vending.example.test/api/v1/orders*' => Http::sequence()
                ->push(['message' => 'Unauthorized'], 401)
                ->push(['data' => []], 200),
        ]);

        $sales = Sale::fetchSalesData(SalesPeriod::Hari);

        $this->assertNull($sales['error']);
        $this->assertSame([], $sales['transactions']);
        Http::assertSentCount(4);
    }

    public function test_sale_model_fetches_all_periods_with_one_orders_request(): void
    {
        Http::fake([
            'https://vending.example.test/api/v1/auth/login' => Http::response([
                'data' => ['token' => 'period-token'],
            ], 200),
            'https://vending.example.test/api/v1/orders*' => Http::response([
                'data' => [],
            ], 200),
        ]);

        $sales = Sale::fetchSalesDataForPeriods(SalesPeriod::cases());

        $this->assertSame(
            ['jam', 'hari', 'minggu'],
            array_keys($sales)
        );
        Http::assertSentCount(2);
    }

    public function test_order_snapshot_is_shared_between_dashboard_and_sales_requests(): void
    {
        Http::fake([
            'https://vending.example.test/api/v1/auth/login' => Http::response([
                'data' => ['token' => 'shared-token'],
            ], 200),
            'https://vending.example.test/api/v1/orders*' => Http::response([
                'data' => [],
            ], 200),
        ]);

        Sale::fetchDashboardHourlySales();
        Sale::fetchSalesDataForPeriods(SalesPeriod::cases());

        Http::assertSentCount(2);
    }

    public function test_sales_period_aliases_and_default_daily_are_supported(): void
    {
        Http::fake([
            'https://vending.example.test/api/v1/inventory' => Http::response([
                'data' => [
                    [
                        'machine_id' => 3,
                        'status' => 'ONLINE',
                        'quantity' => 8,
                    ],
                ],
            ], 200),
            'https://vending.example.test/api/v1/auth/login' => Http::response([
                'data' => ['token' => 'alias-token'],
            ], 200),
            'https://vending.example.test/api/v1/orders*' => Http::response([
                'data' => [],
            ], 200),
        ]);

        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        $this->get('/sales?period=hourly')
            ->assertOk()
            ->assertSee('data-sales-period="hari"', false)
            ->assertSee('data-sales-period="minggu"', false)
            ->assertDontSee('data-sales-period="jam"', false);

        $this->get('/sales')
            ->assertOk()
            ->assertSee('data-sales-period="hari"', false)
            ->assertSee('data-sales-period="minggu"', false)
            ->assertDontSee('data-sales-period="jam"', false);
    }

    public function test_sale_model_builds_weekly_chart_buckets(): void
    {
        Carbon::setTestNow(Carbon::parse('2025-01-03 12:00:00Z'));

        Http::fake([
            'https://vending.example.test/api/v1/auth/login' => Http::response([
                'data' => ['token' => 'weekly-token'],
            ], 200),
            'https://vending.example.test/api/v1/orders*' => Http::response([
                'data' => [
                    [
                        'id' => 45,
                        'machine_id' => 3,
                        'status' => 'completed',
                        'total_amount' => '10000',
                        'created_at' => '2025-01-01T10:00:00Z',
                    ],
                    [
                        'id' => 46,
                        'machine_id' => 3,
                        'status' => 'completed',
                        'total_amount' => '15000',
                        'created_at' => '2025-01-02T11:00:00Z',
                    ],
                    [
                        'id' => 47,
                        'machine_id' => 3,
                        'status' => 'completed',
                        'total_amount' => '20000',
                        'created_at' => '2025-01-03T12:00:00Z',
                    ],
                ],
            ], 200),
        ]);

        $sales = Sale::fetchSalesData(SalesPeriod::Minggu);

        $this->assertSame([
            '02 Des - 08 Des',
            '09 Des - 15 Des',
            '16 Des - 22 Des',
            '23 Des - 29 Des',
            '30 Des - 05 Jan',
        ], $sales['chart']['labels']);
        $this->assertCount(5, $sales['chart']['values']);
        $this->assertSame(45000.0, $sales['chart']['values'][4]);

        Carbon::setTestNow();
    }

    public function test_sale_model_returns_clear_error_when_credentials_are_missing(): void
    {
        config([
            'app.api_vending_email' => null,
            'app.api_vending_password' => null,
        ]);

        $sales = Sale::fetchSalesData(SalesPeriod::Minggu);

        $this->assertStringContainsString('API_VENDING_EMAIL', $sales['error']);
        $this->assertStringContainsString('API_VENDING_PASSWORD', $sales['error']);
        $this->assertSame([], $sales['transactions']);
    }

    public function test_sales_page_renders_machine_3_api_data_without_dummy_rows(): void
    {
        Carbon::setTestNow(Carbon::parse('2025-03-15 09:00:00Z'));

        Http::fake([
            'https://vending.example.test/api/v1/inventory' => Http::response([
                'data' => [
                    [
                        'machine_id' => 3,
                        'status' => 'ONLINE',
                        'quantity' => 8,
                    ],
                ],
            ], 200),
            'https://vending.example.test/api/v1/auth/login' => Http::response([
                'data' => ['token' => 'page-token'],
            ], 200),
            'https://vending.example.test/api/v1/orders*' => Http::response([
                'data' => [
                    [
                        'id' => 51,
                        'order_code' => 'ORD-PAGE',
                        'machine_id' => 3,
                        'status' => 'completed',
                        'total_amount' => '19000.00',
                        'created_at' => '2025-03-15T08:30:00Z',
                        'items' => [
                            [
                                'product_id' => 9,
                                'product_name' => 'Mie API',
                                'qty' => 1,
                                'unit_price' => '19000.00',
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        $this->get('/sales?period=hari')
            ->assertOk()
            ->assertSee('Mie API')
            ->assertSee('Rp19.000')
            ->assertSee('HARGA SATUAN')
            ->assertDontSee('JUMLAH', false)
            ->assertSee('data-chart-type="bar"', false)
            ->assertDontSee('Mie Tarempa');

        Carbon::setTestNow();
    }

    public function test_dashboard_uses_today_revenue_and_workweek_chart(): void
    {
        Carbon::setTestNow(Carbon::parse('2025-03-15 09:00:00Z'));

        Http::fake([
            'https://vending.example.test/api/v1/inventory' => Http::response([
                'data' => [
                    [
                        'machine_id' => 3,
                        'status' => 'ONLINE',
                        'quantity' => 8,
                    ],
                ],
            ], 200),
            'https://vending.example.test/api/v1/auth/login' => Http::response([
                'data' => ['token' => 'dashboard-token'],
            ], 200),
            'https://vending.example.test/api/v1/orders*' => Http::response([
                'data' => [
                    [
                        'id' => 52,
                        'machine_id' => 3,
                        'status' => 'completed',
                        'total_amount' => '19000',
                        'created_at' => '2025-03-15T09:00:00Z',
                    ],
                    [
                        'id' => 57,
                        'machine_id' => 3,
                        'status' => 'completed',
                        'total_amount' => '12000',
                        'created_at' => '2025-03-15T07:00:00Z',
                    ],
                    [
                        'id' => 58,
                        'machine_id' => 3,
                        'status' => 'completed',
                        'total_amount' => '7000',
                        'created_at' => '2025-03-14T12:30:00Z',
                    ],
                ],
            ], 200),
        ]);

        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Pendapatan hari ini')
            ->assertSeeInOrder(['Pendapatan hari ini', 'Rp31.000'])
            ->assertSee('Grafik pendapatan')
            ->assertSee('Per Jam')
            ->assertSee('Per Hari')
            ->assertSee('data-chart-alt-labels=\'["Senin","Selasa","Rabu","Kamis","Jumat"]\'', false)
            ->assertSee('data-chart-alt-values=\'[0,0,0,0,7000]\'', false)
            ->assertDontSee('Perubahan vs periode sebelumnya')
            ->assertSee('Transaksi Hari Ini')
            ->assertDontSee('Pesanan hari ini')
            ->assertSee('>1<', false)
            ->assertSee('data-chart-type="bar"', false)
            ->assertSee('dashboard-sales-hour-chart', false);

        Carbon::setTestNow();
    }

    public function test_dashboard_hourly_order_count_uses_last_24_hours(): void
    {
        Carbon::setTestNow(Carbon::parse('2025-03-15 09:00:00Z'));

        Http::fake([
            'https://vending.example.test/api/v1/auth/login' => Http::response([
                'data' => ['token' => 'count-token'],
            ], 200),
            'https://vending.example.test/api/v1/orders*' => Http::response([
                'data' => [
                    [
                        'id' => 53,
                        'machine_id' => 3,
                        'status' => 'completed',
                        'total_amount' => '10000',
                        'created_at' => '2025-03-15T08:00:00Z',
                    ],
                    [
                        'id' => 54,
                        'machine_id' => 3,
                        'status' => 'completed',
                        'total_amount' => '12000',
                        'created_at' => '2025-03-14T09:00:00Z',
                    ],
                    [
                        'id' => 55,
                        'machine_id' => 3,
                        'status' => 'completed',
                        'total_amount' => '13000',
                        'created_at' => '2025-03-14T08:59:59Z',
                    ],
                    [
                        'id' => 56,
                        'machine_id' => 3,
                        'status' => 'pending',
                        'total_amount' => '14000',
                        'created_at' => '2025-03-15T08:30:00Z',
                    ],
                ],
            ], 200),
        ]);

        $hourlySales = Sale::fetchDashboardHourlySales();

        $this->assertSame(2, $hourlySales['metrics']['transaction_count']);

        Carbon::setTestNow();
    }
}
