<?php

namespace App\Http\Controllers;

use App\Enums\StockStatus;
use App\Http\Requests\UpdateSlotRequest;
use App\Models\DiscardedProduct;
use App\Models\RestockLog;
use App\Models\ShelfLife;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InventoryController extends Controller
{
    private const MAX_RESTOCK_HISTORY = 25;

    public function index(ApiController $api): Response
    {
        $machineData = $api->getMachineData();
        $apiRows = $machineData['inventory'];
        $updates = session('operator.slot_updates', []);
        $effectiveStocks = SalesController::effectiveStockMap($apiRows);

        $slots = array_map(function (array $row, int $index) use ($updates, $effectiveStocks): array {
            $number = $index + 1;
            $slot = $row['slot_code'] ?? 'A'.$number;
            $price = (int) ($row['product']['price'] ?? 0);
            $restockedAt = $row['last_restocked_at'] ?? null;
            $restockedAtDate = $restockedAt ? Carbon::parse($restockedAt) : null;
            $stock = $effectiveStocks[SalesController::normalizeSlotCode($slot)]
                ?? max(0, (int) ($updates[$slot]['stock'] ?? $row['quantity'] ?? 0));
            $capacity = (int) ($row['maximum_stock'] ?? 0);
            $minimumStock = (int) ($row['minimum_stock'] ?? 0);
            $status = $this->stockStatus($stock, $minimumStock);

            return [
                'slot' => $slot,
                'slot_number' => 'Slot '.$slot,
                'product' => $updates[$slot]['product'] ?? $row['product']['name'] ?? 'Produk Slot '.$number,
                'duration' => '—',
                'stock' => $stock,
                'capacity' => $capacity,
                'minimum_stock' => $minimumStock,
                'filled_at' => $updates[$slot]['filled_at'] ?? $restockedAtDate?->format('d/m/Y H:i') ?? '—',
                'filled_at_timestamp' => $updates[$slot]['filled_at_timestamp'] ?? $restockedAtDate?->timestamp,
                'price' => $updates[$slot]['price'] ?? 'Rp '.number_format($price, 0, ',', '.'),
                'price_value' => (int) ($updates[$slot]['price_value'] ?? $price),
                'status' => $status,
                'stock_percent' => $this->stockPercentage($stock, $capacity),
            ];
        }, $apiRows, array_keys($apiRows));

        $totalStock = array_sum(array_column($slots, 'stock'));
        $totalCapacity = array_sum(array_column($slots, 'capacity'));
        $availablePercent = $totalCapacity > 0 ? (int) round(($totalStock / $totalCapacity) * 100) : 0;
        $emptySlots = count(array_filter(
            $slots,
            fn (array $slot): bool => $slot['stock'] <= 0,
        ));
        $lowStock = count(array_filter(
            $slots,
            fn (array $slot): bool => $slot['stock'] < 3 || $slot['status'] === StockStatus::Rendah,
        ));
        $now = now('Asia/Jakarta');
        $shelfLifeRecords = ShelfLife::query()
            ->whereIn('slot_code', array_column($slots, 'slot'))
            ->get()
            ->keyBy('slot_code');
        $shelfLifeRows = array_map(function (array $slot) use ($shelfLifeRecords, $now): array {
            $record = $shelfLifeRecords->get($slot['slot']);
            $elapsedMinutes = null;
            $remainingMinutes = null;
            $shelfStatus = null;

            if ($record !== null) {
                $lastRestockedAt = Carbon::parse(
                    $record->getRawOriginal('last_restocked_at'),
                    'Asia/Jakarta',
                );
                $elapsedMinutes = max(
                    0,
                    intdiv($now->getTimestamp() - $lastRestockedAt->getTimestamp(), 60),
                );
                $remainingMinutes = ($record->shelf_life_hours * 60) - $elapsedMinutes;
                $shelfStatus = $this->shelfStatus($remainingMinutes);
            }

            return [
                'product' => $slot['product'],
                'temperature' => '61°C',
                'stock' => $slot['stock'],
                'capacity' => $slot['capacity'],
                'minimum_stock' => $slot['minimum_stock'],
                'duration' => $elapsedMinutes !== null ? $this->formatDuration($elapsedMinutes) : '—',
                'remaining' => $remainingMinutes !== null ? $this->formatDuration($remainingMinutes) : '—',
                'status' => $shelfStatus,
                'stock_status' => $slot['status'],
                'stock_percent' => $slot['stock_percent'],
                'duration_timestamp' => $record !== null
                    ? Carbon::parse(
                        $record->getRawOriginal('last_restocked_at'),
                        'Asia/Jakarta',
                    )->timestamp
                    : null,
            ];
        }, $slots);
        $needsReplacement = count(array_filter(
            $shelfLifeRows,
            fn (array $row): bool => ($row['status']['value'] ?? null) === 'rendah',
        ));
        $dangerous = count(array_filter(
            $shelfLifeRows,
            fn (array $row): bool => ($row['status']['value'] ?? null) === 'habis',
        ));
        $restockLogs = RestockLog::query()
            ->orderByDesc('restocked_at')
            ->orderByDesc('id')
            ->limit(self::MAX_RESTOCK_HISTORY)
            ->get();
        $discardedProducts = DiscardedProduct::query()
            ->whereIn('restocked_at', $restockLogs->pluck('restocked_at'))
            ->get()
            ->keyBy(fn (DiscardedProduct $discarded): string => $this->restockKey(
                $discarded->slot_code,
                $discarded->product_name,
                $discarded->restocked_at,
            ));
        $restockHistory = $restockLogs
            ->map(fn (RestockLog $log): array => [
                'date' => $log->restocked_at->format('d/m/Y H:i'),
                'slot' => $log->slot_code,
                'product' => $log->product_name,
                'quantity' => '+'.$log->quantity_added,
                'discarded_quantity' => $discardedProducts
                    ->get($this->restockKey($log->slot_code, $log->product_name, $log->restocked_at))
                    ?->quantity,
            ])
            ->all();

        return response()->view('pages.inventory_stok', [
            'machineStatus' => $machineData['machineStatus'],
            'inventory' => [
                'summary' => [
                    [
                        'label' => 'Stok tersedia',
                        'value' => $totalStock.'/'.$totalCapacity,
                        'detail' => $availablePercent.'% dari kapasitas mesin',
                    ],
                    [
                        'label' => 'Stok Rendah',
                        'value' => $lowStock.' Produk',
                        'detail' => 'Segera ditindaklanjuti',
                    ],
                    [
                        'label' => 'Segera Kadaluarsa',
                        'value' => $needsReplacement.' Produk',
                        'detail' => $dangerous > 0
                            ? $dangerous.' produk berstatus Bahaya'
                            : 'Perlu diganti dalam kurang dari 6 jam',
                    ],
                    [
                        'label' => 'Slot Kosong',
                        'value' => $emptySlots.' Slot',
                        'detail' => $emptySlots > 0
                            ? 'Siap untuk pengisian ulang'
                            : 'Semua slot memiliki stok',
                    ],
                ],
                'slots' => $slots,
                'shelfLifeRows' => $shelfLifeRows,
                'restockHistory' => $restockHistory,
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function update(UpdateSlotRequest $request, string $slot): RedirectResponse
    {
        $attributes = $request->validated();
        $updates = session('operator.slot_updates', []);
        $newStock = (int) $attributes['stock'];
        $now = now('Asia/Jakarta');

        $updates[$slot] = array_merge($updates[$slot] ?? [], [
            'stock' => $newStock,
            'filled_at' => $now->format('d/m/Y H:i'),
            'filled_at_timestamp' => $now->timestamp,
        ]);

        session(['operator.slot_updates' => $updates]);

        return redirect()->route('inventory');
    }

    public function restock(ApiController $api, string $slot): RedirectResponse
    {
        $apiRows = $api->getMachineData()['inventory'];
        $row = null;

        foreach ($apiRows as $apiRow) {
            if (($apiRow['slot_code'] ?? null) === $slot) {
                $row = $apiRow;
                break;
            }
        }

        abort_if($row === null, 404);

        $updates = session('operator.slot_updates', []);
        $now = now('Asia/Jakarta');
        $currentStock = (int) ($updates[$slot]['stock'] ?? $row['quantity'] ?? 0);
        $capacity = (int) ($row['maximum_stock'] ?? 0);
        $product = $updates[$slot]['product'] ?? $row['product']['name'] ?? 'Produk Slot '.$slot;
        $operatorName = Auth::guard('operator')->user()?->username;

        DB::transaction(function () use (
            $slot,
            $product,
            $currentStock,
            $capacity,
            $now,
            $operatorName,
        ): void {
            DiscardedProduct::query()->create([
                'slot_code' => $slot,
                'product_name' => $product,
                'quantity' => $currentStock,
                'restocked_at' => $now,
                'operator_name' => $operatorName,
            ]);

            RestockLog::query()->create([
                'slot_code' => $slot,
                'product_name' => $product,
                'quantity_added' => $capacity,
                'restocked_at' => $now,
                'operator_name' => $operatorName,
            ]);

            ShelfLife::query()->updateOrCreate(
                ['slot_code' => $slot],
                [
                    'product_name' => $product,
                    'last_restocked_at' => $now,
                ],
            );
        });

        $updates[$slot] = array_merge($updates[$slot] ?? [], [
            'stock' => $capacity,
            'filled_at' => $now->format('d/m/Y H:i'),
            'filled_at_timestamp' => $now->timestamp,
        ]);
        session(['operator.slot_updates' => $updates]);

        return redirect()->route('inventory');
    }

    private function stockStatus(int $stock, int $minimumStock): StockStatus
    {
        return StockStatus::fromStock($stock, $minimumStock);
    }

    private function stockPercentage(int $stock, int $capacity): int
    {
        return $capacity > 0 ? (int) round(($stock / $capacity) * 100) : 0;
    }

    private function formatDuration(int $minutes): string
    {
        $absoluteMinutes = abs($minutes);
        $hours = intdiv($absoluteMinutes, 60);
        $remainingMinutes = $absoluteMinutes % 60;

        return ($minutes < 0 ? '-' : '').$hours.'j '.$remainingMinutes.'m';
    }

    private function shelfStatus(int $remainingMinutes): array
    {
        if ($remainingMinutes < 0) {
            return ['label' => 'Bahaya', 'value' => 'habis'];
        }

        if ($remainingMinutes < 360) {
            return ['label' => 'Perlu diganti', 'value' => 'rendah'];
        }

        return ['label' => 'Aman', 'value' => 'aman'];
    }

    private function restockKey(string $slot, string $product, Carbon $restockedAt): string
    {
        return $slot.'|'.$product.'|'.$restockedAt->format('Y-m-d H:i:s');
    }
}
