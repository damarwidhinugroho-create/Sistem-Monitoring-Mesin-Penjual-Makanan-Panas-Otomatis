<?php

namespace App\Http\Controllers;

use App\Enums\MachineStatus;
use App\Models\TemperatureLog;
use Illuminate\Contracts\View\View;

class MachineController extends Controller
{
    public function __invoke(ApiController $api): View
    {
        $machineData = $api->getMachineDetails();
        $machineStatus = $machineData['status'];
        $latestTemperature = TemperatureLog::query()->latest('recorded_at')->first();
        $sensorIsOnline = $latestTemperature !== null
            && $latestTemperature->recorded_at->gt(now('UTC')->subMinutes(TemperatureLog::STALE_AFTER_MINUTES));
        $sensorStatus = $sensorIsOnline ? MachineStatus::Online : MachineStatus::Offline;
        $temperatureUpdatedAt = $latestTemperature?->recorded_at
            ?->copy()
            ->timezone('Asia/Jakarta')
            ->locale('id')
            ->translatedFormat('d M Y, H:i:s');
        $temperatureUpdatedAt = $temperatureUpdatedAt !== null
            ? $temperatureUpdatedAt.' WIB'
            : null;

        return view('pages.detail_mesin', [
            'machineStatus' => $machineStatus,
            'machine' => [
                'status' => $machineStatus,
                'details' => [
                    'machine_id' => $machineData['id'],
                    'name' => $machineData['name'],
                    'location' => $machineData['location'],
                    'sensor_status' => $sensorStatus,
                    'temperature' => $latestTemperature?->temperature,
                    'temperature_updated_at' => $temperatureUpdatedAt ?? 'Belum ada data',
                    'updated_at' => $temperatureUpdatedAt ?? 'Belum ada data sensor IoT',
                    'cabinet_temperature' => 'Suhu Cabinet Sekarang Aman +60C',
                    'slots' => '3 slot aktif',
                    'payment' => 'Qris',
                    'machine_type' => 'Makanan panas',
                    'current_problem' => 'Masalah Saat Ini Slot A3 - Lewat 46 menit',
                    'maintenance_date' => '25 Sep 2026',
                    'technician' => 'Teknisi A',
                    'next_maintenance' => '2 Okt 2026',
                    'alerts' => [
                        ['time' => '10:48', 'message' => 'Stok Rendah - Luti Gendang', 'status' => 'Normal', 'tone' => 'warning'],
                        ['time' => '08:52', 'message' => 'Temp < 60C', 'status' => 'Normal', 'tone' => 'critical'],
                        ['time' => '27 Sep, 06:15', 'message' => 'Mesin Offline', 'status' => 'Normal', 'tone' => 'critical'],
                    ],
                ],
            ],
        ]);
    }
}
