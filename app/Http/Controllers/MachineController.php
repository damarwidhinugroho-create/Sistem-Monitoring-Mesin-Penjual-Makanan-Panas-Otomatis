<?php

namespace App\Http\Controllers;

use App\Enums\MachineStatus;
use App\Models\TemperatureLog;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MachineController extends Controller
{
    public function __invoke(ApiController $api): View
    {
        $machineData = $api->getMachineDetails();
        $machineStatus = $machineData['status'];
        $machineRecord = Schema::hasTable('machines')
            ? DB::table('machines')
                ->where('id', ApiController::MACHINE_ID)
                ->first(['machine_code', 'name', 'location'])
            : null;
        $machineCode = is_string($machineRecord?->machine_code) && trim($machineRecord->machine_code) !== ''
            ? trim($machineRecord->machine_code)
            : (is_string($machineData['machine_code'] ?? null) && trim($machineData['machine_code']) !== ''
                ? trim($machineData['machine_code'])
                : null);
        $machineName = is_string($machineRecord?->name) && trim($machineRecord->name) !== ''
            ? trim($machineRecord->name)
            : ($machineData['name'] ?? 'Mesin Vending');
        $machineLocation = is_string($machineRecord?->location) && trim($machineRecord->location) !== ''
            ? trim($machineRecord->location)
            : ($machineData['location'] ?? '—');
        $displayName = $machineCode !== null ? $machineCode.' - '.$machineName : $machineName;
        $inventoryRows = $api->getMachineData()['inventory'];
        $effectiveStocks = SalesController::effectiveStockMap($inventoryRows);
        $totalSlots = count($inventoryRows);
        $activeSlots = count(array_filter(
            $inventoryRows,
            fn (array $row): bool => ($effectiveStocks[SalesController::normalizeSlotCode((string) ($row['slot_code'] ?? ''))] ?? (int) ($row['quantity'] ?? 0)) > 0,
        ));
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
                    'machine_code' => $machineCode ?? '—',
                    'name' => $machineName,
                    'location' => $machineLocation,
                    'sensor_status' => $sensorStatus,
                    'temperature' => $latestTemperature?->temperature,
                    'temperature_updated_at' => $temperatureUpdatedAt ?? 'Belum ada data',
                    'updated_at' => $temperatureUpdatedAt ?? 'Belum ada data sensor IoT',
                    'cabinet_temperature' => 'Suhu Cabinet Sekarang Aman +60C',
                    'slots' => $activeSlots.'/'.$totalSlots.' slot aktif',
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
