<?php

namespace App\Http\Controllers;

use App\Enums\StockStatus;
use App\Models\Sale;
use App\Models\TemperatureLog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    public function temperature(): JsonResponse
    {
        return response()
            ->json($this->temperatureData())
            ->header('Cache-Control', 'no-store, private');
    }

    public function index(ApiController $api): View
    {
        $machineData = $api->getMachineData();
        $slotUpdates = session('operator.slot_updates', []);
        $slots = array_map(function (array $row, int $index) use ($slotUpdates): array {
            $code = $row['slot_code'] ?? 'A'.($index + 1);
            $stock = max(0, (int) ($slotUpdates[$code]['stock'] ?? $row['quantity'] ?? 0));
            $minimumStock = max(0, (int) ($row['minimum_stock'] ?? 0));
            $productName = $row['product']['name'] ?? null;
            $stockStatus = StockStatus::fromStock($stock, $minimumStock);

            return [
                'code' => $code,
                'product' => is_string($productName) ? $productName : null,
                'stock' => $stock,
                'capacity' => max(0, (int) ($row['maximum_stock'] ?? 0)),
                'status' => $stockStatus->value,
                'stock_status' => $stockStatus,
            ];
        }, $machineData['inventory'], array_keys($machineData['inventory']));

        $inventoryRows = array_map(function (array $slot, int $index): array {
            return [
                'code' => $slot['code'] ?? 'Slot '.($index + 1),
                'product' => $slot['product'] ?? 'Nama menu tidak tersedia',
                'stock' => $slot['stock'],
                'capacity' => $slot['capacity'],
                'status' => $slot['stock_status'],
            ];
        }, $slots, array_keys($slots));

        usort($inventoryRows, fn (array $left, array $right): int => $left['stock'] <=> $right['stock']);

        $totalSlots = count($slots);
        $filledSlots = count(array_filter($slots, fn (array $slot): bool => $slot['stock'] > 0));
        $emptySlots = $totalSlots - $filledSlots;
        $totalCapacity = array_sum(array_column($slots, 'capacity'));
        $totalStock = array_sum(array_column($slots, 'stock'));
        $availablePercent = $totalCapacity > 0
            ? (int) round(($totalStock / $totalCapacity) * 100)
            : 0;
        $slotStatusCounts = array_count_values(array_column($slots, 'status'));
        $lowStockSlots = $slotStatusCounts['rendah'] ?? 0;
        $emptyStockSlots = $slotStatusCounts['habis'] ?? 0;
        $overviewStatus = $totalSlots === 0
            ? 'tidak-tersedia'
            : ($emptyStockSlots > 0 ? 'habis' : ($lowStockSlots > 0 ? 'rendah' : 'aman'));

        $temperature = $this->temperatureData();
        $hourlySales = Sale::fetchDashboardHourlySales();
        $hourlyChart = data_get($hourlySales, 'chart', [
            'labels' => [],
            'values' => [],
        ]);
        $hourlyValues = array_values(array_map(
            fn (mixed $value): float => is_numeric($value) ? (float) $value : 0.0,
            data_get($hourlyChart, 'values', [])
        ));
        $weekdayChart = data_get($hourlySales, 'weekday_chart', [
            'labels' => ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'],
            'values' => [0.0, 0.0, 0.0, 0.0, 0.0],
        ]);
        $weekdayValues = array_values(array_map(
            fn (mixed $value): float => is_numeric($value) ? (float) $value : 0.0,
            data_get($weekdayChart, 'values', [])
        ));
        $hourlyRevenue = data_get($hourlySales, 'hour.revenue', 0.0);
        $hourlyOrderCount = (int) data_get($hourlySales, 'metrics.transaction_count', 0);

        return view('pages.monitoring_dashboard', [
            'machineStatus' => $machineData['machineStatus'],
            'dashboard' => [
                'rendered_at' => now('Asia/Jakarta'),
                'sales' => [
                    'today' => [
                        'revenue' => $hourlyRevenue,
                        'change_label' => null,
                        'orders' => $hourlyOrderCount,
                        'average_order' => null,
                    ],
                    'temperature' => $temperature,
                    'chart' => [
                        'hour' => [
                            'labels' => data_get($hourlyChart, 'labels', []),
                            'values' => $hourlyValues,
                        ],
                        'day' => [
                            'labels' => data_get($weekdayChart, 'labels', ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat']),
                            'values' => $weekdayValues,
                        ],
                        'week' => [
                            'labels' => [],
                            'values' => [],
                        ],
                    ],
                    'hour' => [
                        'revenue' => $hourlyRevenue,
                        'total_revenue' => (float) data_get($hourlySales, 'hour.total_revenue', 0.0),
                    ],
                ],
                'slots' => $slots,
                'inventory_preview' => array_slice($inventoryRows, 0, 4),
                'inventory_count' => count($inventoryRows),
                'slot_summary' => [
                    'filled' => $filledSlots,
                    'total' => $totalSlots,
                    'empty' => $emptySlots,
                    'percent' => $totalCapacity > 0 ? $availablePercent : null,
                    'total_capacity' => $totalCapacity,
                    'total_stock' => $totalStock,
                    'product_count' => count(array_unique(array_filter(array_column($slots, 'product')))),
                    'status_counts' => [
                        'aman' => $slotStatusCounts['aman'] ?? 0,
                        'rendah' => $lowStockSlots,
                        'habis' => $emptyStockSlots,
                    ],
                    'overview_status' => $overviewStatus,
                ],
            ],
        ]);
    }

    /**
     * @return array{
     *     value: float|null,
     *     status: string,
     *     device_id: string|null,
     *     recorded_at: string|null,
     *     is_stale: bool,
     *     chart: array{labels: array<int, string>, values: array<int, float|null>}
     * }
     */
    private function temperatureData(): array
    {
        $latestTemperature = TemperatureLog::query()
            ->latest('recorded_at')
            ->first();
        $now = now('UTC');
        $recordedAt = $latestTemperature?->recorded_at?->copy()->timezone('Asia/Jakarta')->locale('id');
        $isStale = $latestTemperature !== null
            && $latestTemperature->recorded_at->lte($now->copy()->subMinutes(TemperatureLog::STALE_AFTER_MINUTES));
        $chartStart = $now->copy()->startOfHour()->subHours(23);
        $temperatureByHour = collect();

        if ($latestTemperature !== null) {
            $temperatureByHour = TemperatureLog::query()
                ->where('device_id', $latestTemperature->device_id)
                ->whereBetween('recorded_at', [$chartStart, $now])
                ->selectRaw('SUBSTR(recorded_at, 1, 13) as hour_bucket, AVG(temperature) as average_temperature')
                ->groupBy('hour_bucket')
                ->get()
                ->mapWithKeys(function (object $row): array {
                    $localHour = Carbon::createFromFormat('Y-m-d H', $row->hour_bucket, 'UTC')
                        ->timezone('Asia/Jakarta')
                        ->format('Y-m-d H');

                    return [$localHour => round((float) $row->average_temperature, 1)];
                });
        }

        $chartStart = $chartStart->timezone('Asia/Jakarta');
        $hours = collect(range(0, 23))
            ->map(fn (int $hoursAgo) => $chartStart->copy()->addHours($hoursAgo));

        return [
            'value' => $isStale ? null : $latestTemperature?->temperature,
            'status' => $isStale
                ? 'Sensor tidak mengirim data selama '.TemperatureLog::STALE_AFTER_MINUTES.' menit'
                : match ($latestTemperature?->status) {
                    'normal' => 'Normal',
                    'low' => 'Peringatan · Suhu rendah',
                    default => 'Belum ada data sensor',
                },
            'device_id' => $latestTemperature?->device_id,
            'recorded_at' => $recordedAt !== null
                ? $recordedAt->translatedFormat('d M, H.i').' WIB'
                : null,
            'is_stale' => $isStale,
            'chart' => [
                'labels' => $hours->map(fn ($hour): string => $hour->format('H:i'))->all(),
                'values' => $hours
                    ->map(fn ($hour): ?float => $temperatureByHour->get($hour->format('Y-m-d H')))
                    ->all(),
            ],
        ];
    }
}
