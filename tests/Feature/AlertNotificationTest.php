<?php

namespace Tests\Feature;

use App\Http\Controllers\ApiController;
use App\Models\Alert;
use App\Models\AlertHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AlertNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_alert_notification_feed_uses_a_baseline_then_returns_new_temperature_alerts(): void
    {
        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        AlertHistory::create([
            'device_id' => 'esp32-1',
            'min_threshold' => 28,
            'triggered_temperature' => 25.5,
            'status' => 'open',
            'triggered_at' => now(),
        ]);

        $this->getJson('/alerts/notifications')
            ->assertOk()
            ->assertJsonPath('latest_id', 1)
            ->assertJsonPath('alerts', []);

        AlertHistory::create([
            'device_id' => 'esp32-2',
            'min_threshold' => 28,
            'triggered_temperature' => 26.4,
            'status' => 'open',
            'triggered_at' => now(),
        ]);

        $this->getJson('/alerts/notifications?after=1')
            ->assertOk()
            ->assertJsonPath('next_id', 2)
            ->assertJsonPath('alerts.0.id', '2')
            ->assertJsonPath('alerts.0.title', 'Peringatan suhu')
            ->assertJsonPath('alerts.0.type', 'Suhu rendah')
            ->assertJsonPath('alerts.0.message', 'Suhu 26.4°C di bawah batas 28.0°C pada perangkat esp32-2.');
    }

    public function test_alert_notification_feed_requires_operator_authentication(): void
    {
        $this->getJson('/alerts/notifications')->assertUnauthorized();
    }

    public function test_alert_notification_feed_baselines_and_returns_new_system_alerts(): void
    {
        config(['app.api_vending_url' => 'https://vending.example.test/api/inventory']);
        Http::fake(['*' => Http::response(['data' => []], 200)]);

        $this->post('/login', [
            'username' => 'Budi',
            'password' => 'budi123',
        ]);

        $baseline = $this->getJson('/alerts/notifications')->assertOk()
            ->assertJsonPath('system_alerts', []);
        $baselineAt = $baseline->json('latest_system_at');
        $baselineId = $baseline->json('latest_system_id');

        Alert::query()->create([
            'machine_id' => ApiController::MACHINE_ID,
            'slot_code' => 'A99',
            'type' => Alert::TYPE_LOW_STOCK,
            'priority' => Alert::PRIORITY_WARNING,
            'status' => Alert::STATUS_UNRESOLVED,
            'detail' => 'Produk pada slot A99 tersisa sedikit.',
            'fingerprint' => 'test:notification:new-system-alert',
            'triggered_at' => \Illuminate\Support\Carbon::parse($baselineAt)->addSecond(),
        ]);

        $this->getJson('/alerts/notifications?'.http_build_query([
            'after_system_at' => $baselineAt,
            'after_system_id' => $baselineId,
        ]))
            ->assertOk()
            ->assertJsonPath('system_alerts.0.source', 'system')
            ->assertJsonPath('system_alerts.0.title', 'Peringatan')
            ->assertJsonPath('system_alerts.0.type', 'Low Stock')
            ->assertJsonPath('system_alerts.0.message', 'Produk pada slot A99 tersisa sedikit.');
    }
}
