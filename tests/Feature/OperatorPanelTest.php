<?php

namespace Tests\Feature;

use App\Enums\StockStatus;
use App\Http\Controllers\ApiController;
use App\Models\Alert;
use App\Models\TemperatureLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OperatorPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_login_authenticates_the_demo_operator(): void
    {
        $this->fakeInventoryApi();

        $response = $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertSame('1', auth('operator')->id());
        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Dashboard')
            ->assertSee('<div class="dashboard__filter">', false)
            ->assertDontSee('<label class="dashboard__filter">', false);
    }

    public function test_dashboard_groups_critical_alerts_when_three_are_unresolved(): void
    {
        $this->fakeInventoryApi();
        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        foreach (['A01', 'A02'] as $slotCode) {
            Alert::create([
                'machine_id' => ApiController::MACHINE_ID,
                'slot_code' => $slotCode,
                'type' => Alert::TYPE_OUT_OF_STOCK,
                'priority' => Alert::PRIORITY_CRITICAL,
                'status' => Alert::STATUS_UNRESOLVED,
                'detail' => "Stok habis pada Slot {$slotCode}.",
                'fingerprint' => "test:out-of-stock:{$slotCode}",
                'triggered_at' => now(),
            ]);
        }

        $twoAlertResponse = $this->get('/dashboard')->assertOk();
        $this->assertSame(2, substr_count($twoAlertResponse->getContent(), 'class="critical-alert-banner"'));
        $twoAlertResponse->assertSee('Slot A01, segera lakukan restok!', false)
            ->assertSee('Slot A02, segera lakukan restok!', false);

        Alert::create([
            'machine_id' => ApiController::MACHINE_ID,
            'slot_code' => 'A03',
            'type' => Alert::TYPE_OUT_OF_STOCK,
            'priority' => Alert::PRIORITY_CRITICAL,
            'status' => Alert::STATUS_UNRESOLVED,
            'detail' => 'Stok habis pada Slot A03.',
            'fingerprint' => 'test:out-of-stock:A03',
            'triggered_at' => now(),
        ]);

        $threeAlertResponse = $this->get('/dashboard')->assertOk()
            ->assertSee('Ada 3 alert critical yang belum terselesaikan.', false)
            ->assertSee('Segera lakukan pemeriksaan dan tindakan pencegahan.', false);
        $this->assertSame(1, substr_count($threeAlertResponse->getContent(), 'class="critical-alert-banner"'));
    }

    public function test_ajax_operator_login_returns_a_destination_without_redirecting_to_dashboard(): void
    {
        $response = $this->withHeader('X-Requested-With', 'XMLHttpRequest')->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        $response->assertOk()
            ->assertJsonPath('redirect', route('dashboard'));
        $this->assertSame('1', auth('operator')->id());
    }

    public function test_login_page_uses_the_saji_vending_machine_without_prefilled_credentials(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Welcome back!')
            ->assertSee('MASUK KE DASHBOARD')
            ->assertSee('pageMotion-', false)
            ->assertSee('data-login-transition hidden', false)
            ->assertSee('data-vending-machine', false)
            ->assertSee('SAJI!')
            ->assertDontSee('SMART WARM FOOD')
            ->assertDontSee('OPEN 24/7')
            ->assertDontSee('OPERATOR')
            ->assertDontSee('Akses khusus untuk operator mesin.')
            ->assertDontSee('PUSH')
            ->assertSee('name="username"', false)
            ->assertSee('name="password"', false)
            ->assertDontSee('value="Budi"', false)
            ->assertDontSee('value="budi123"', false)
            ->assertDontSee('Lupa password?');

        $this->get('/forgot-password')->assertNotFound();
    }

    public function test_operator_pages_require_a_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/inventory')->assertRedirect('/login');
        $this->get('/reports')->assertRedirect('/login');
    }

    public function test_operator_pages_use_skeleton_navigation_custom_date_picker_and_light_theme(): void
    {
        $this->fakeInventoryApi();
        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('data-page-loading', false)
            ->assertSee('<div class="page-loading" data-page-loading aria-hidden="false">', false)
            ->assertSee('skeleton skeleton--card', false)
            ->assertDontSee('data-page-enter-gate', false)
            ->assertDontSee('data-initial-page-loader', false)
            ->assertDontSee('data-theme-choice', false);

        $this->get('/reports')
            ->assertOk()
            ->assertSee('role="grid"', false)
            ->assertSee('data-calendar-days', false)
            ->assertSee('data-range-preset="today"', false)
            ->assertSee('data-range-preset="7"', false)
            ->assertDontSee('data-theme-choice', false);
    }

    public function test_dashboard_and_inventory_keep_the_shared_shell_while_reports_render_export_controls(): void
    {
        $this->fakeInventoryApi();

        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        foreach (['/dashboard', '/inventory'] as $path) {
            $this->get($path)
                ->assertOk()
                ->assertSee('id="operator-sidebar"', false)
                ->assertSee(route('dashboard'), false)
                ->assertSee(route('inventory'), false)
                ->assertSee(route('reports'), false)
                ->assertDontSee('VENDING MANAGEMENT')
                ->assertDontSee('Administrator')
                ->assertDontSee('TAMPILAN')
                ->assertDontSee('WORKSPACE')
                ->assertDontSee('sidebar__bottom-status', false)
                ->assertDontSee('data-dashboard-stage', false)
                ->assertDontSee('data-slot-card', false)
                ->assertDontSee('data-open-export', false)
                ->assertDontSee('Mie Tarempa');
        }

        $this->get('/dashboard')->assertOk()->assertSee('pageMotion-', false);

        $this->get('/reports')
            ->assertOk()
            ->assertSee('Laporan Penjualan')
            ->assertSee('data-open-export', false)
            ->assertSee('data-report-history-table', false)
            ->assertSee('TANGGAL EKSPOR')
            ->assertDontSee('data-report-tab', false)
            ->assertSee('History Alert')
            ->assertSee('data-export-empty-note', false);

        foreach (['jam', 'hari', 'minggu'] as $period) {
            $this->get('/sales?period='.$period)
                ->assertOk()
                ->assertSee('Data tidak ada/belum tersedia.')
                ->assertDontSee('Rp. 120.000')
                ->assertDontSee('Mie Tarempa')
                ->assertSee('Online');
        }
        $this->get('/temperature')->assertNotFound();
        $this->fakeMachineApi();
        $this->get('/machine')
            ->assertOk()
            ->assertSee('Vending Machine Ptr')
            ->assertSee('Sonoan Sikit')
            ->assertSee('3')
            ->assertSee('Online')
            ->assertSee('pageMotion-', false);
        Cache::forget('vending.sales.token');
        $this->get('/alerts')
            ->assertOk()
            ->assertSee('History Alert')
            ->assertSee('Online')
            ->assertSee('pageMotion-', false)
            ->assertSee('data-alert-date-picker', false)
            ->assertSee('data-alert-calendar-next', false)
            ->assertSee('data-filter="Resolved"', false)
            ->assertDontSee('data-alert-view-all', false);
    }

    public function test_alert_page_uses_current_date_calendar_and_resolved_filter(): void
    {
        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        $this->get('/alerts')
            ->assertOk()
            ->assertSee('data-alert-date-picker', false)
            ->assertSee('data-today="'.now()->toDateString().'"', false)
            ->assertSee('data-alert-filter-group="priority"', false)
            ->assertSee('data-alert-filter-group="status"', false)
            ->assertSee('data-filter="Resolved"', false)
            ->assertDontSee('data-alert-view-all', false);
    }

    public function test_dashboard_displays_latest_sensor_reading_and_hourly_temperature_averages(): void
    {
        $this->fakeInventoryApi();
        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        try {
            Carbon::setTestNow(Carbon::parse('2026-11-25 08:00:00', 'Asia/Jakarta'));
            $recordedAt = fn (string $dateTime): Carbon => Carbon::parse($dateTime, 'Asia/Jakarta')->utc();
            $this->get('/dashboard')
                ->assertOk()
                ->assertSee('Data tidak ada/belum tersedia.')
                ->assertDontSee('Data simulasi')
                ->assertDontSee('Rp1.250.000')
                ->assertSee('Belum ada pembacaan suhu dari perangkat IoT.')
                ->assertSee('Belum ada data sensor')
                ->assertSee('data-dashboard-clock', false)
                ->assertSee('Waktu saat ini')
                ->assertSee('data-temperature-refresh-interval="5000"', false);

            TemperatureLog::create([
                'device_id' => 'esp32-test',
                'temperature' => 80.0,
                'status' => 'normal',
                'recorded_at' => $recordedAt('2026-11-24 08:59:00'),
            ]);
            TemperatureLog::create([
                'device_id' => 'esp32-test',
                'temperature' => 31.2,
                'status' => 'low',
                'recorded_at' => $recordedAt('2026-11-25 07:10:00'),
            ]);
            TemperatureLog::create([
                'device_id' => 'esp32-test',
                'temperature' => 32.8,
                'status' => 'low',
                'recorded_at' => $recordedAt('2026-11-25 07:50:00'),
            ]);
            TemperatureLog::create([
                'device_id' => 'esp32-test',
                'temperature' => 29.5,
                'status' => 'normal',
                'recorded_at' => $recordedAt('2026-11-25 08:00:00'),
            ]);
            TemperatureLog::create([
                'device_id' => 'esp32-other',
                'temperature' => 100.0,
                'status' => 'normal',
                'recorded_at' => $recordedAt('2026-11-25 07:30:00'),
            ]);

            $response = $this->get('/dashboard')->assertOk();
            $response->assertSee('29,5 °C')
                ->assertSee('esp32-test')
                ->assertSee('data-temperature-last-reading="25 Nov, 08.00 WIB"', false)
                ->assertSee('Suhu perangkat IoT · 24 jam terakhir')
                ->assertDontSee('Belum ada pembacaan suhu dari perangkat IoT.');

            preg_match('/<canvas\b(?=[^>]*\bid="dashboard-temperature-chart")([^>]*)>/s', $response->getContent(), $canvas);
            $this->assertNotEmpty($canvas, 'Dashboard should render its temperature chart canvas.');

            preg_match("/data-chart-labels='([^']+)'/", $canvas[1], $labelAttribute);
            preg_match("/data-chart-values='([^']+)'/", $canvas[1], $valueAttribute);
            $labels = json_decode(html_entity_decode($labelAttribute[1], ENT_QUOTES), true);
            $values = json_decode(html_entity_decode($valueAttribute[1], ENT_QUOTES), true);

            $this->assertCount(24, $labels);
            $this->assertCount(24, $values);
            $this->assertSame('08:00', $labels[23]);
            $this->assertEquals(32.0, $values[22]);
            $this->assertEquals(29.5, $values[23]);

            Carbon::setTestNow(Carbon::parse('2026-11-25 08:05:00', 'Asia/Jakarta'));
            TemperatureLog::create([
                'device_id' => 'esp32-test',
                'temperature' => 30.1,
                'status' => 'normal',
                'recorded_at' => $recordedAt('2026-11-25 08:05:00'),
            ]);

            $this->getJson('/dashboard/temperature')
                ->assertOk()
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertJsonPath('value', 30.1)
                ->assertJsonPath('status', 'Normal')
                ->assertJsonPath('is_stale', false)
                ->assertJsonPath('device_id', 'esp32-test')
                ->assertJsonPath('recorded_at', '25 Nov, 08.05 WIB')
                ->assertJsonPath('chart.values.23', 29.8)
                ->assertJsonCount(24, 'chart.labels')
                ->assertJsonCount(24, 'chart.values');

            Carbon::setTestNow(Carbon::parse('2026-11-25 08:08:00', 'Asia/Jakarta'));
            $this->getJson('/dashboard/temperature')
                ->assertOk()
                ->assertJsonPath('value', null)
                ->assertJsonPath('status', 'Sensor tidak mengirim data selama 3 menit')
                ->assertJsonPath('is_stale', true)
                ->assertJsonPath('recorded_at', '25 Nov, 08.05 WIB');

            $this->get('/dashboard')
                ->assertOk()
                ->assertSee('data-temperature-is-stale="true"', false)
                ->assertSee('data-temperature-last-reading="25 Nov, 08.05 WIB"', false)
                ->assertSee('data-temperature-alert', false);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_sales_page_shows_empty_api_states_instead_of_simulated_sales_data(): void
    {
        $this->fakeInventoryApi();
        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        $this->get('/sales?period=jam')
            ->assertOk()
            ->assertSee('Data tidak ada/belum tersedia.')
            ->assertSee('Data tidak ada/belum tersedia.')
            ->assertDontSee('Rp. 120.000')
            ->assertDontSee('Mie Tarempa');
    }

    public function test_dashboard_overview_warns_when_stock_is_below_three(): void
    {
        $this->fakeInventoryApi();
        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('dashboard__overview--rendah', false)
            ->assertDontSee('Dashboard Overview')
            ->assertDontSee('Selamat datang');
    }

    public function test_dashboard_overview_is_critical_when_any_slot_is_empty(): void
    {
        config(['app.api_vending_url' => 'https://vending.example.test/api/inventory']);
        Http::fake([
            '*' => Http::response([
                'data' => [
                    [
                        'machine_id' => ApiController::MACHINE_ID,
                        'status' => 'ONLINE',
                        'quantity' => 0,
                    ],
                    [
                        'machine_id' => ApiController::MACHINE_ID,
                        'status' => 'ONLINE',
                        'quantity' => 2,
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
            ->assertSee('dashboard__overview--habis', false)
            ->assertDontSee('Ada 1 slot dengan stok habis.');
    }

    public function test_inventory_data_is_shared_with_the_dashboard(): void
    {
        $this->fakeInventoryApi();

        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        $this->get('/inventory')->assertOk();
        $this->get('/dashboard')->assertOk();

        $inventory = app(ApiController::class)->getInventory();
        $products = array_column(array_column($inventory, 'product'), 'name');
        $this->assertContains('Mie Tarempa Original', $products);
        $this->assertContains('Luti Gendang Abon', $products);
        $this->assertNotContains('Produk Mesin Lain', $products);
    }

    public function test_vending_api_response_is_cached_between_page_requests(): void
    {
        $this->fakeInventoryApi();

        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        $this->get('/inventory')->assertOk();
        $this->get('/dashboard')->assertOk();
        $this->get('/sales')->assertOk();

        Http::assertSentCount(1);
    }

    public function test_last_known_inventory_is_used_when_vending_api_is_unavailable(): void
    {
        $apiUrl = 'https://vending.example.test/api/inventory';
        config(['app.api_vending_url' => $apiUrl]);
        Cache::put('vending.inventory.'.hash('sha256', $apiUrl).'.last-known-good', [
            [
                'machine_id' => ApiController::MACHINE_ID,
                'status' => 'ONLINE',
                'quantity' => 4,
                'product' => ['name' => 'Produk Cache'],
            ],
        ], now()->addMinutes(15));
        Http::fake(['*' => Http::failedConnection()]);

        $inventory = app(ApiController::class)->getInventory();

        $this->assertSame('Produk Cache', $inventory[0]['product']['name']);
    }

    public function test_stock_status_logic_still_classifies_inventory_levels(): void
    {
        $this->assertSame(StockStatus::Rendah, StockStatus::fromStock(3, 0));
        $this->assertSame(StockStatus::Habis, StockStatus::fromStock(0, 0));
        $this->assertSame(StockStatus::Aman, StockStatus::fromStock(4, 0));
    }

    public function test_nested_inventory_api_data_is_normalized_for_each_slot(): void
    {
        config(['app.api_vending_url' => 'https://vending.example.test/api/inventory']);
        Http::fake([
            '*' => Http::response([
                'success' => true,
                'message' => 'Inventory retrieved successfully',
                'data' => [
                    [
                        'machine' => ['id' => ApiController::MACHINE_ID, 'name' => 'Vending Machine Ptr', 'status' => 'ONLINE'],
                        'slot' => ['id' => 3, 'slot_code' => 'A03', 'capacity' => 10],
                        'product' => ['id' => 1, 'name' => 'Mie Lendir', 'price' => '15000.00'],
                        'current_qty' => 7,
                        'hold_qty' => 2,
                        'available_qty' => 5,
                    ],
                    [
                        'machine' => ['id' => ApiController::MACHINE_ID, 'name' => 'Vending Machine Ptr', 'status' => 'ONLINE'],
                        'slot' => ['id' => 5, 'slot_code' => 'A04', 'capacity' => 1],
                        'product' => ['id' => 12, 'name' => 'Ayam Bakar Taliwang', 'price' => '17100.00'],
                        'current_qty' => 1,
                        'hold_qty' => 0,
                        'available_qty' => 1,
                    ],
                    [
                        'machine' => ['id' => ApiController::MACHINE_ID, 'name' => 'Vending Machine Ptr', 'status' => 'ONLINE'],
                        'slot' => ['id' => 7, 'slot_code' => 'A05', 'capacity' => 7],
                        'product' => ['id' => 11, 'name' => 'Ayam Geprek', 'price' => '22500.00'],
                        'current_qty' => 6,
                        'hold_qty' => 0,
                        'available_qty' => 6,
                    ],
                    [
                        'machine' => ['id' => ApiController::MACHINE_ID, 'name' => 'Vending Machine Ptr', 'status' => 'ONLINE'],
                        'slot' => ['id' => 8, 'slot_code' => 'A06', 'capacity' => 5],
                        'product' => ['id' => 1, 'name' => 'Mie Lendir', 'price' => '15000.00'],
                        'current_qty' => 5,
                        'hold_qty' => 0,
                        'available_qty' => 5,
                    ],
                    [
                        'machine' => ['id' => ApiController::MACHINE_ID, 'name' => 'Vending Machine Ptr', 'status' => 'ONLINE'],
                        'slot' => ['id' => 9, 'slot_code' => 'A07', 'capacity' => 2],
                        'product' => ['id' => 6, 'name' => 'Lemper Ayam', 'price' => '9000.00'],
                        'current_qty' => 2,
                        'hold_qty' => 0,
                        'available_qty' => 2,
                    ],
                ],
            ], 200),
        ]);

        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        $this->get('/inventory')->assertOk();
        $inventory = app(ApiController::class)->getInventory();

        $this->assertSame(['A03', 'A04', 'A05', 'A06', 'A07'], array_column($inventory, 'slot_code'));
        $this->assertSame(['5', '1', '6', '5', '2'], array_map(
            fn (array $row): string => (string) $row['quantity'],
            $inventory,
        ));
        $this->assertSame('Mie Lendir', $inventory[0]['product']['name']);
        $this->assertSame('Ayam Bakar Taliwang', $inventory[1]['product']['name']);
    }

    public function test_empty_page_views_do_not_render_page_specific_inventory_content(): void
    {
        config(['app.api_vending_url' => 'https://vending.example.test/api/inventory']);
        Http::fake(['*' => Http::response(['data' => []], 200)]);

        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        $this->get('/inventory')
            ->assertOk()
            ->assertSee('id="operator-sidebar"', false)
            ->assertDontSee('data-slot-card', false)
            ->assertDontSee('Data masih belum ada');

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('id="operator-sidebar"', false)
            ->assertDontSee('data-dashboard-stage', false)
            ->assertDontSee('Data masih belum ada')
            ->assertSee('dashboard__overview--tidak-tersedia', false);

        $this->assertSame([], app(ApiController::class)->getInventory());
    }

    public function test_offline_machine_inventory_is_not_displayed(): void
    {
        $apiUrl = 'https://offline-machine.example.test/api/v1';
        config([
            'app.api_vending_url' => $apiUrl,
            'app.api_vending_email' => 'machine-test@example.test',
            'app.api_vending_password' => 'machine-test-password',
        ]);
        Http::fake([
            $apiUrl.'/auth/login' => Http::response([
                'data' => ['token' => 'offline-machine-test-token'],
            ], 200),
            $apiUrl.'/machines' => Http::response([
                'data' => [
                    ['id' => 3, 'name' => 'Vending Machine Ptr', 'location' => 'Sonoan Sikit', 'status' => 'OFFLINE'],
                ],
            ], 200),
            $apiUrl.'/inventory' => Http::response([
                'data' => [
                    [
                        'machine' => [
                            'id' => ApiController::MACHINE_ID,
                            'status' => 'OFFLINE',
                        ],
                        'slot' => ['slot_code' => 'A1', 'capacity' => 10],
                        'product' => ['name' => 'Produk Offline'],
                        'available_qty' => 8,
                    ],
                    [
                        'machine' => [
                            'id' => ApiController::MACHINE_ID,
                            'status' => 'UNKNOWN',
                        ],
                        'slot' => ['slot_code' => 'A2', 'capacity' => 10],
                        'product' => ['name' => 'Produk Status Tidak Diketahui'],
                        'available_qty' => 5,
                    ],
                ],
            ], 200),
            '*' => Http::response(['data' => []], 200),
        ]);

        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        $this->get('/inventory')->assertOk()->assertDontSee('Produk Offline');
        $this->get('/dashboard')->assertOk()->assertDontSee('Produk Offline');

        TemperatureLog::create([
            'device_id' => 'ESP32-vending-politeknik',
            'temperature' => 29.5,
            'status' => 'low',
            'recorded_at' => now('UTC')->subMinutes(4),
        ]);
        $this->get('/machine')
            ->assertOk()
            ->assertSee('operator-header__live--offline', false)
            ->assertSee('badge--critical', false)
            ->assertSee('29,5 °C')
            ->assertSee('Offline');
        Cache::forget('vending.sales.token');
    }

    public function test_machine_page_uses_machine_three_details_and_reuses_the_cached_api_session(): void
    {
        $this->fakeMachineApi('ONLINE', 'machine-details.example.test');
        TemperatureLog::create([
            'device_id' => 'ESP32-vending-politeknik',
            'temperature' => 36.5,
            'status' => 'normal',
            'recorded_at' => now('UTC')->subMinute(),
        ]);
        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        foreach (range(1, 2) as $_) {
            $this->get('/machine')
                ->assertOk()
                ->assertSee('Vending Machine Ptr')
                ->assertSee('Sonoan Sikit')
                ->assertSee('3')
                ->assertSee('operator-header__live--online', false)
                ->assertSee('badge--safe', false)
                ->assertSee('36,5 °C')
                ->assertSee('Online');
        }

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/machines')
            && $request->hasHeader('Authorization', 'Bearer machine-test-token'));
        Cache::forget('vending.sales.token');
    }

    public function test_api_controller_uses_the_configured_vending_url(): void
    {
        $url = 'https://vending.example.test/api/inventory';
        config(['app.api_vending_url' => $url]);
        Http::fake(['*' => Http::response(['data' => []], 200)]);

        app(ApiController::class)->getInventory();

        Http::assertSent(fn (Request $request): bool => $request->url() === $url);
    }

    public function test_api_controller_appends_inventory_to_vending_base_url(): void
    {
        $baseUrl = 'https://vending.example.test/api/v1';
        config(['app.api_vending_url' => $baseUrl]);
        Http::fake(['*' => Http::response(['data' => []], 200)]);

        app(ApiController::class)->getInventory();

        Http::assertSent(fn (Request $request): bool => $request->url() === $baseUrl.'/inventory');
    }

    public function test_dashboard_opens_when_vending_url_is_the_api_base_url(): void
    {
        config(['app.api_vending_url' => 'https://vending.example.test/api/v1']);
        Http::fake([
            '*' => Http::response([
                'data' => [
                    [
                        'machine_id' => ApiController::MACHINE_ID,
                        'status' => 'ONLINE',
                        'quantity' => 8,
                    ],
                ],
            ], 200),
        ]);

        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        $this->get('/dashboard')->assertOk()->assertSee('Dashboard');
    }

    public function test_sales_period_must_be_one_of_the_supported_values(): void
    {
        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        $this->getJson('/sales?period=year')->assertUnprocessable();
    }

    public function test_editing_a_slot_updates_the_session_override(): void
    {
        $this->fakeInventoryApi();

        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        Carbon::setTestNow(Carbon::parse('2026-09-10 09:00:00', 'Asia/Jakarta'));

        try {
            $this->patch('/inventory/slots/A1', [
                'stock' => 7,
            ])->assertRedirect('/inventory')
                ->assertSessionHas('operator.slot_updates.A1.stock', 7)
                ->assertSessionHas('operator.slot_updates.A1.filled_at', '10/09/2026 09:00')
                ->assertSessionMissing('operator.slot_updates.A1.product')
                ->assertSessionMissing('operator.slot_updates.A1.price');

            $this->get('/inventory')
                ->assertOk()
                ->assertSee('7/10')
                ->assertSee('10/09/2026 09:00')
                ->assertDontSee('name="filled_at"', false);
            $this->get('/dashboard')
                ->assertOk()
                ->assertSee('title="Slot A1 · Mie Tarempa Original · 7 porsi · Aman"', false);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_inventory_page_renders_stock_and_duration_filters(): void
    {
        $this->fakeInventoryApi();

        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        $this->get('/inventory')
            ->assertOk()
            ->assertSee('data-shelf-stock-filter', false)
            ->assertSee('data-stock-quantity=', false)
            ->assertSee('value="ascending"', false)
            ->assertSee('value="descending"', false)
            ->assertSee('data-shelf-duration-sort', false)
            ->assertSee('data-slot-status-filter', false)
            ->assertSee('data-slot-stock-quantity=', false)
            ->assertSee('data-duration-timestamp=', false);
    }

    public function test_inventory_filters_are_restored_from_the_url_and_invalid_values_use_defaults(): void
    {
        $this->fakeInventoryApi();
        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        $response = $this->get('/inventory?slot_status=habis&shelf_stock=ascending&shelf_duration=oldest');
        $response->assertOk()
            ->assertSee('value="habis" selected', false)
            ->assertSee('value="ascending" selected', false)
            ->assertSee('value="oldest" selected', false)
            ->assertSeeInOrder([
                'Luti Gendang Abon',
                'Mie Tarempa Original',
                'Luti Gendang Cokelat',
                'Mie Sagu',
            ]);
        $this->assertSame(
            1,
            preg_match('/<article class="slot-card"[^>]*data-slot-code="A2"[^>]*\shidden\s*>/', $response->getContent()),
        );

        $this->get('/inventory?slot_status=invalid&shelf_stock=invalid&shelf_duration=invalid')
            ->assertOk()
            ->assertSee('value="all" selected', false);
    }

    public function test_restock_redirect_preserves_inventory_filter_query_parameters(): void
    {
        config([
            'app.api_vending_url' => 'https://vending.example.test/api/inventory',
            'app.api_vending_email' => null,
            'app.api_vending_password' => null,
        ]);
        Http::fake([
            '*' => Http::response([
                'data' => [[
                    'machine_id' => ApiController::MACHINE_ID,
                    'slot_code' => 'A1',
                    'status' => 'ONLINE',
                    'quantity' => 4,
                    'maximum_stock' => 10,
                    'product' => ['name' => 'Mie Tarempa Original', 'price' => '25000.00'],
                ]],
            ], 200),
        ]);
        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        $this->post('/inventory/slots/A1/restock?slot_status=habis&shelf_stock=ascending&shelf_duration=oldest')
            ->assertRedirect('/inventory?slot_status=habis&shelf_stock=ascending&shelf_duration=oldest');
    }

    public function test_inventory_slots_default_to_status_stock_and_slot_priority(): void
    {
        $this->fakeInventoryApi();
        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);
        $this->patch('/inventory/slots/A1', ['stock' => 0])->assertRedirect('/inventory');

        $response = $this->get('/inventory')->assertOk();
        preg_match_all('/<article class="slot-card"[^>]*aria-label="Slot ([^:]+):/', $response->getContent(), $matches);

        $this->assertSame(['A1', 'A2', 'A4', 'A3'], array_slice($matches[1], 0, 4));
    }

    public function test_inventory_summary_uses_current_empty_slot_count_and_does_not_invent_expiry_data(): void
    {
        $this->fakeInventoryApi();
        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        $this->patch('/inventory/slots/A1', [
            'stock' => 0,
        ])->assertRedirect('/inventory');

        $this->get('/inventory')
            ->assertOk()
            ->assertSee('1 Slot')
            ->assertSee('Data kedaluwarsa belum tersedia dari API.')
            ->assertDontSee('12 Slot')
            ->assertDontSee('3 Slot');
    }

    private function fakeInventoryApi(): void
    {
        config([
            'app.api_vending_url' => 'https://vending.example.test/api/inventory',
            'app.api_vending_email' => null,
            'app.api_vending_password' => null,
        ]);

        Http::fake([
            '*' => Http::response([
                'data' => [
                    [
                        'machine_id' => ApiController::MACHINE_ID,
                        'status' => 'ONLINE',
                        'quantity' => 8,
                        'minimum_stock' => 2,
                        'maximum_stock' => 10,
                        'last_restocked_at' => '2026-10-30T06:00:00.000000Z',
                        'product' => ['name' => 'Mie Tarempa Original', 'price' => '25000.00'],
                    ],
                    [
                        'machine_id' => ApiController::MACHINE_ID,
                        'status' => 'ONLINE',
                        'quantity' => 2,
                        'minimum_stock' => 2,
                        'maximum_stock' => 10,
                        'last_restocked_at' => '2026-10-29T06:00:00.000000Z',
                        'product' => ['name' => 'Luti Gendang Abon', 'price' => '12000.00'],
                    ],
                    [
                        'machine_id' => ApiController::MACHINE_ID,
                        'status' => 'ONLINE',
                        'quantity' => 20,
                        'minimum_stock' => 3,
                        'maximum_stock' => 20,
                        'last_restocked_at' => '2026-10-28T06:00:00.000000Z',
                        'product' => ['name' => 'Mie Sagu', 'price' => '13000.00'],
                    ],
                    [
                        'machine_id' => ApiController::MACHINE_ID,
                        'status' => 'ONLINE',
                        'quantity' => 10,
                        'minimum_stock' => 2,
                        'maximum_stock' => 10,
                        'last_restocked_at' => '2026-10-27T06:00:00.000000Z',
                        'product' => ['name' => 'Luti Gendang Cokelat', 'price' => '11000.00'],
                    ],
                    [
                        'machine_id' => ApiController::MACHINE_ID + 1,
                        'status' => 'ONLINE',
                        'quantity' => 100,
                        'minimum_stock' => 1,
                        'maximum_stock' => 100,
                        'last_restocked_at' => '2026-10-27T06:00:00.000000Z',
                        'product' => ['name' => 'Produk Mesin Lain', 'price' => '1000.00'],
                    ],
                ],
            ], 200),
        ]);
    }

    private function fakeMachineApi(string $status = 'ONLINE', string $host = 'vending.example.test'): void
    {
        $apiUrl = 'https://'.$host.'/api/v1';
        $machinesUrl = $apiUrl.'/machines';
        $machineCacheKey = 'vending.machine.'.hash('sha256', $machinesUrl);

        config([
            'app.api_vending_url' => $apiUrl,
            'app.api_vending_email' => 'machine-test@example.test',
            'app.api_vending_password' => 'machine-test-password',
        ]);
        Cache::forget('vending.sales.token');
        Cache::forget($machineCacheKey);
        Cache::forget($machineCacheKey.'.last-known-good');

        Http::fake([
            $apiUrl.'/auth/login' => Http::response([
                'data' => ['token' => 'machine-test-token'],
            ], 200),
            $machinesUrl => Http::response([
                'success' => true,
                'data' => [
                    ['id' => 2, 'name' => 'Mesin lain', 'location' => 'Lokasi lain', 'status' => 'ONLINE'],
                    ['id' => 3, 'name' => 'Vending Machine Ptr', 'location' => 'Sonoan Sikit', 'status' => $status],
                ],
            ], 200),
        ]);
    }
}
