<?php

namespace App\Http\Controllers;

use App\Enums\StockStatus;
use App\Models\Order;
use App\Models\RestockLog;
use App\Models\ShelfLife;
use App\Models\TemperatureLog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    public function temperature(Request $request): JsonResponse
    {
        $payload = $this->temperatureData();

        if ($request->query('include') === 'sales') {
            $sales = $this->localSalesData(now('Asia/Jakarta'));
            $payload['sales'] = [
                'hour' => [
                    'labels' => $sales['hour_chart']['labels'],
                    'values' => $sales['hour_chart']['values'],
                    'total' => $sales['hour_total_revenue'],
                ],
                'day' => [
                    'labels' => $sales['day_chart']['labels'],
                    'values' => $sales['day_chart']['values'],
                    'total' => array_sum($sales['day_chart']['values']),
                ],
            ];
        }

        return response()
            ->json($payload)
            ->header('Cache-Control', 'no-store, private');
    }

    public function index(ApiController $api): View
    {
        $machineData = $api->getMachineData();
        $slotUpdates = session('operator.slot_updates', []);
        $effectiveStocks = SalesController::effectiveStockMap($machineData['inventory']);
        $slots = array_map(function (array $row, int $index) use ($slotUpdates, $effectiveStocks): array {
            $code = $row['slot_code'] ?? 'A'.($index + 1);
            $stock = $effectiveStocks[SalesController::normalizeSlotCode($code)]
                ?? max(0, (int) ($slotUpdates[$code]['stock'] ?? $row['quantity'] ?? 0));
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

        $nowWib = now('Asia/Jakarta');
        $shelfLifeBySlot = $this->shelfLifeByNormalizedSlot();
        $latestRestockBySlot = $this->latestRestockByNormalizedSlot();

        $inventoryRows = array_map(function (array $slot, int $index) use ($shelfLifeBySlot, $latestRestockBySlot, $slotUpdates, $nowWib): array {
            $code = (string) ($slot['code'] ?? 'Slot '.($index + 1));
            $normalizedCode = SalesController::normalizeSlotCode($code);
            $expiry = $this->resolveExpiryData(
                $shelfLifeBySlot[$normalizedCode] ?? null,
                $latestRestockBySlot[$normalizedCode] ?? null,
                $nowWib,
            );
            $sessionFilledAt = 0;

            foreach ($slotUpdates as $key => $update) {
                if (
                    is_array($update)
                    && isset($update['filled_at_timestamp'])
                    && SalesController::normalizeSlotCode((string) $key) === $normalizedCode
                ) {
                    $sessionFilledAt = max($sessionFilledAt, (int) $update['filled_at_timestamp']);
                }
            }

            $restockTimestamp = $expiry['updated_at_timestamp'] ?? 0;

            return [
                'code' => $code,
                'product' => $slot['product'] ?? 'Nama menu tidak tersedia',
                'stock' => $slot['stock'],
                'capacity' => $slot['capacity'],
                'status' => $slot['stock_status'],
                'expiry' => $expiry,
                'sort_timestamp' => max($restockTimestamp, $sessionFilledAt),
            ];
        }, $slots, array_keys($slots));

        usort($inventoryRows, function (array $left, array $right): int {
            $byStock = $left['stock'] <=> $right['stock'];

            if ($byStock !== 0) {
                return $byStock;
            }

            return $right['sort_timestamp'] <=> $left['sort_timestamp'];
        });

        $totalSlots = count($slots);
        $filledSlots = count(array_filter($slots, fn (array $slot): bool => $slot['stock'] > 0));
        $emptySlots = $totalSlots - $filledSlots;
        $slotStatusCounts = array_count_values(array_column($slots, 'status'));
        $lowStockSlots = $slotStatusCounts['rendah'] ?? 0;
        $emptyStockSlots = $slotStatusCounts['habis'] ?? 0;
        $overviewStatus = $totalSlots === 0
            ? 'tidak-tersedia'
            : ($emptyStockSlots > 0 ? 'habis' : ($lowStockSlots > 0 ? 'rendah' : 'aman'));

        $temperature = $this->temperatureData();
        $localSales = $this->localSalesData($nowWib);

        $machineRecord = Schema::hasTable('machines')
            ? DB::table('machines')
                ->where('id', ApiController::MACHINE_ID)
                ->first(['machine_code', 'name', 'location'])
            : null;
        $machineDetails = null;
        if (! $machineRecord) {
            try {
                $machineDetails = $api->getMachineDetails();
            } catch (\Throwable) {
                $machineDetails = null;
            }
        }
        $machineCode = is_string($machineRecord?->machine_code) && trim($machineRecord->machine_code) !== ''
            ? trim($machineRecord->machine_code)
            : (is_string($machineDetails['machine_code'] ?? null) && trim($machineDetails['machine_code']) !== ''
                ? trim($machineDetails['machine_code'])
                : 'SJI-001');
        $machineLocation = is_string($machineRecord?->location) && trim($machineRecord->location) !== ''
            ? trim($machineRecord->location)
            : (is_string($machineDetails['location'] ?? null) && trim($machineDetails['location']) !== ''
                ? trim($machineDetails['location'])
                : 'Grand Indonesia');

        return view('pages.monitoring_dashboard', [
            'machineStatus' => $machineData['machineStatus'],
            'machineHeaderSubtitle' => $machineCode.' - '.$machineLocation.' / Pantau sajian, jaga kualitas',
            'dashboard' => [
                'rendered_at' => $nowWib,
                'sales' => [
                    'today' => [
                        'revenue' => $localSales['today_revenue'],
                        'orders' => $localSales['today_orders'],
                        'average_order' => $localSales['today_orders'] > 0
                            ? $localSales['today_revenue'] / $localSales['today_orders']
                            : null,
                    ],
                    'temperature' => $temperature,
                    'chart' => [
                        'hour' => $localSales['hour_chart'],
                        'day' => $localSales['day_chart'],
                        'week' => [
                            'labels' => [],
                            'values' => [],
                        ],
                    ],
                    'hour' => [
                        'revenue' => $localSales['current_hour_revenue'],
                        'total_revenue' => $localSales['hour_total_revenue'],
                    ],
                ],
                'slots' => $slots,
                'inventory_preview' => $inventoryRows,
                'inventory_count' => count($inventoryRows),
                'slot_summary' => [
                    'filled' => $filledSlots,
                    'total' => $totalSlots,
                    'empty' => $emptySlots,
                    'percent' => $totalSlots > 0 ? (int) round(($filledSlots / $totalSlots) * 100) : null,
                    'total_stock' => array_sum(array_column($slots, 'stock')),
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
     *     today_revenue: float,
     *     today_orders: int,
     *     current_hour_revenue: float,
     *     hour_total_revenue: float,
     *     hour_chart: array{labels: array<int, string>, values: array<int, float>},
     *     day_chart: array{labels: array<int, string>, values: array<int, float>}
     * }
     */
    private function localSalesData(Carbon $nowWib): array
    {
        $appTimezone = (string) config('app.timezone', 'UTC');
        $orders = Order::query()
            ->where('machine_id', ApiController::MACHINE_ID)
            ->where('status', 'completed')
            ->get(['total_amount', 'created_at']);

        $hourlyTotals = [];
        $dailyTotals = [];
        $todayRevenue = 0.0;
        $todayOrders = 0;

        foreach ($orders as $order) {
            $rawCreatedAt = $order->getRawOriginal('created_at');

            if (! $rawCreatedAt) {
                continue;
            }

            $createdAtWib = Carbon::parse((string) $rawCreatedAt, $appTimezone)->timezone('Asia/Jakarta');
            $amount = (float) $order->total_amount;
            $hourKey = $createdAtWib->format('Y-m-d H');
            $dayKey = $createdAtWib->format('Y-m-d');

            $hourlyTotals[$hourKey] = ($hourlyTotals[$hourKey] ?? 0.0) + $amount;
            $dailyTotals[$dayKey] = ($dailyTotals[$dayKey] ?? 0.0) + $amount;

            if ($createdAtWib->isSameDay($nowWib)) {
                $todayRevenue += $amount;
                $todayOrders += 1;
            }
        }

        // 5 jam terakhir termasuk jam saat ini (WIB).
        $hourStart = $nowWib->copy()->startOfHour()->subHours(4);
        $hourLabels = [];
        $hourValues = [];

        for ($i = 0; $i < 5; $i++) {
            $bucket = $hourStart->copy()->addHours($i);
            $hourLabels[] = $bucket->format('H:i');
            $hourValues[] = (float) ($hourlyTotals[$bucket->format('Y-m-d H')] ?? 0.0);
        }

        // Hari ini sampai 5 hari ke belakang (6 hari, WIB).
        $dayStart = $nowWib->copy()->startOfDay()->subDays(5);
        $dayLabels = [];
        $dayValues = [];

        for ($i = 0; $i <= 5; $i++) {
            $bucket = $dayStart->copy()->addDays($i);
            $dayLabels[] = $bucket->copy()->locale('id')->translatedFormat('d M');
            $dayValues[] = (float) ($dailyTotals[$bucket->format('Y-m-d')] ?? 0.0);
        }

        return [
            'today_revenue' => $todayRevenue,
            'today_orders' => $todayOrders,
            'current_hour_revenue' => $hourValues === [] ? 0.0 : $hourValues[array_key_last($hourValues)],
            'hour_total_revenue' => array_sum($hourValues),
            'hour_chart' => [
                'labels' => $hourLabels,
                'values' => $hourValues,
            ],
            'day_chart' => [
                'labels' => $dayLabels,
                'values' => $dayValues,
            ],
        ];
    }

    /**
     * @return array<string, ShelfLife>
     */
    private function shelfLifeByNormalizedSlot(): array
    {
        $map = [];

        foreach (ShelfLife::query()->get() as $record) {
            $key = SalesController::normalizeSlotCode($record->slot_code);

            if ($key !== '') {
                $map[$key] = $record;
            }
        }

        return $map;
    }

    /**
     * @return array<string, RestockLog>
     */
    private function latestRestockByNormalizedSlot(): array
    {
        $map = [];
        $logs = RestockLog::query()
            ->orderByDesc('restocked_at')
            ->orderByDesc('id')
            ->get(['slot_code', 'restocked_at']);

        foreach ($logs as $log) {
            $key = SalesController::normalizeSlotCode($log->slot_code);

            if ($key !== '' && ! array_key_exists($key, $map)) {
                $map[$key] = $log;
            }
        }

        return $map;
    }

    /**
     * @return array{remaining: string, status: array{label: string, value: string}, updated_at_timestamp: int}|null
     */
    private function resolveExpiryData(?ShelfLife $record, ?RestockLog $restockLog, Carbon $nowWib): ?array
    {
        $rawRestockedAt = null;
        $shelfLifeHours = 12;

        if ($record !== null) {
            $rawRestockedAt = $record->getRawOriginal('last_restocked_at');
            $shelfLifeHours = (int) ($record->shelf_life_hours ?: 12);
        } elseif ($restockLog !== null) {
            $rawRestockedAt = $restockLog->getRawOriginal('restocked_at');
        }

        if (! $rawRestockedAt) {
            return null;
        }

        $lastRestockedAt = Carbon::parse((string) $rawRestockedAt, 'Asia/Jakarta');
        $elapsedMinutes = max(0, intdiv($nowWib->getTimestamp() - $lastRestockedAt->getTimestamp(), 60));
        $remainingMinutes = ($shelfLifeHours * 60) - $elapsedMinutes;

        $status = $remainingMinutes < 0
            ? ['label' => 'Bahaya', 'value' => 'habis']
            : ($remainingMinutes < 360
                ? ['label' => 'Perlu diganti', 'value' => 'rendah']
                : ['label' => 'Aman', 'value' => 'aman']);

        $absMinutes = abs($remainingMinutes);
        $hours = intdiv($absMinutes, 60);
        $minutes = $absMinutes % 60;

        return [
            'remaining' => ($remainingMinutes < 0 ? '-' : '').$hours.'j '.$minutes.'m',
            'status' => $status,
            'updated_at_timestamp' => $lastRestockedAt->getTimestamp(),
        ];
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
            ->first(['device_id', 'temperature', 'status', 'recorded_at']);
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
                ->orderBy('hour_bucket')
                ->limit(24)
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
