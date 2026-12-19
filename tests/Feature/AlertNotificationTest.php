<?php

namespace Tests\Feature;

use App\Models\AlertHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_alert_history_keeps_only_the_latest_50_records(): void
    {
        for ($index = 1; $index <= 51; $index++) {
            AlertHistory::create([
                'device_id' => "esp32-{$index}",
                'min_threshold' => 28,
                'triggered_temperature' => 25,
                'status' => 'open',
                'triggered_at' => now()->subMinute(),
            ]);
        }

        $this->assertSame(50, AlertHistory::count());
        $this->assertFalse(AlertHistory::where('device_id', 'esp32-1')->exists());
        $this->assertTrue(AlertHistory::where('device_id', 'esp32-51')->exists());
    }
}
