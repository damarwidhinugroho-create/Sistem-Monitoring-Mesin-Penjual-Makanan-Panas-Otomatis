<?php

namespace App\Console\Commands;

use App\Models\AlertHistory;
use App\Models\TemperatureLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\MqttClient;

class ListenTemperatureMqtt extends Command
{
    protected $signature = 'mqtt:listen-temp';
    protected $description = 'Listen temperature telemetry from MQTT, record alerts, and send Telegram notifications';

    /** @var array<string, string> */
    private array $lastStatusByDevice = [];

    public function handle(): int
    {
        $host = config('mqtt.host', env('MQTT_HOST', '127.0.0.1'));
        $port = (int) config('mqtt.port', env('MQTT_PORT', 1883));
        $clientId = (config('mqtt.client_id', env('MQTT_CLIENT_ID', 'laravel-temp-listener'))) . '-' . getmypid();
        $topic = 'vending/temp/telemetry';
        $minThreshold = (float) config('mqtt.min_threshold', env('TEMP_MIN_THRESHOLD', 28.0));

        $connectionSettings = (new ConnectionSettings)
            ->setKeepAliveInterval(60)
            ->setLastWillTopic('vending/temp/listener-status')
            ->setLastWillMessage('offline')
            ->setLastWillQualityOfService(1);

        $mqtt = new MqttClient($host, $port, $clientId);

        $this->info("Menghubungkan ke MQTT Broker {$host}:{$port}...");
        $mqtt->connect($connectionSettings, true);
        $this->info("Terhubung! Mendengarkan topic: {$topic} (Batas minimal aman: {$minThreshold}°C)");

        $mqtt->subscribe($topic, function (string $receivedTopic, string $message) use ($minThreshold) {
            $this->info("Pesan masuk [{$receivedTopic}]: {$message}");

            $payload = json_decode($message, true);
            if (!is_array($payload) || !isset($payload['temperature']) || !is_numeric($payload['temperature'])) {
                $this->warn("Payload tidak valid / 'temperature' bukan angka.");
                return;
            }

            $deviceId = (string) ($payload['device_id'] ?? 'esp32-unknown');
            $temp = round((float) $payload['temperature'], 2);
            $now = now();

            $currentStatus = $temp < $minThreshold ? 'low' : 'normal';
            $previousStatus = $this->lastStatusByDevice[$deviceId] ?? null;

            // Jika belum ada di memori saat command baru start, cek alert 'open' terakhir di DB
            if ($previousStatus === null) {
                $hasOpenAlert = AlertHistory::where('device_id', $deviceId)
                    ->where('status', 'open')
                    ->exists();
                $previousStatus = $hasOpenAlert ? 'low' : 'normal';
            }

            // 1. Simpan log pembacaan suhu
            TemperatureLog::create([
                'device_id' => $deviceId,
                'temperature' => $temp,
                'status' => $currentStatus,
                'recorded_at' => $now,
            ]);

            // 2. Deteksi perubahan dari AMAN (normal) ke RENDAH (low)
            $changedToLow = ($previousStatus === 'normal' && $currentStatus === 'low');

            if ($currentStatus === 'low') {
                $openAlert = AlertHistory::where('device_id', $deviceId)
                    ->where('status', 'open')
                    ->latest('id')
                    ->first();

                if ($changedToLow || !$openAlert) {
                    $text = "⚠️ <b>ALERT SUHU RENDAH</b>\n"
                        . "Perubahan status: <b>AMAN → RENDAH</b>\n"
                        . "Device: <code>{$deviceId}</code>\n"
                        . "Suhu saat ini: <b>{$temp}°C</b>\n"
                        . "Batas minimal aman: <b>{$minThreshold}°C</b>\n"
                        . "Waktu: {$now->format('d-m-Y H:i:s')}";

                    $sent = $this->sendTelegramMessage($text);

                    if (!$openAlert) {
                        AlertHistory::create([
                            'device_id' => $deviceId,
                            'min_threshold' => $minThreshold,
                            'triggered_temperature' => $temp,
                            'status' => 'open',
                            'telegram_sent' => $sent,
                            'triggered_at' => $now,
                        ]);
                    } else {
                        $openAlert->update([
                            'triggered_temperature' => $temp,
                            'telegram_sent' => $sent || $openAlert->telegram_sent,
                        ]);
                    }

                    $this->warn("Alert suhu rendah untuk {$deviceId} ({$temp}°C < {$minThreshold}°C). Telegram terkirim: " . ($sent ? 'YA' : 'TIDAK'));
                }
            } else {
                // Suhu kembali aman (>= threshold): tutup alert yang masih 'open'
                $openAlert = AlertHistory::where('device_id', $deviceId)
                    ->where('status', 'open')
                    ->latest('id')
                    ->first();

                if ($openAlert) {
                    $openAlert->update([
                        'status' => 'resolved',
                        'resolved_at' => $now,
                    ]);

                    $this->info("Suhu kembali aman ({$temp}°C >= {$minThreshold}°C). Alert #{$openAlert->id} ditandai resolved.");
                }
            }

            // Perbarui status terakhir perangkat
            $this->lastStatusByDevice[$deviceId] = $currentStatus;
        }, 1);

        $mqtt->loop(true);

        return self::SUCCESS;
    }

    private function sendTelegramMessage(string $message): bool
    {
        $token = config('services.telegram.bot_token', env('TELEGRAM_BOT_TOKEN'));
        $chatId = config('services.telegram.chat_id', env('TELEGRAM_CHAT_ID'));

        if (empty($token) || empty($chatId)) {
            $this->warn("TELEGRAM_BOT_TOKEN atau TELEGRAM_CHAT_ID belum diisi di .env.");
            return false;
        }

        try {
            $response = Http::timeout(5)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $chatId,
                'text' => $message,
                'parse_mode' => 'HTML',
            ]);

            if (!$response->successful()) {
                $this->warn("Telegram API merespons gagal: " . $response->body());
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::error('Gagal kirim notifikasi Telegram: ' . $e->getMessage());
            $this->warn("Error kirim Telegram: " . $e->getMessage());
            return false;
        }
    }
}