<?php

namespace App\Http\Controllers;

use App\Enums\StockStatus;
use App\Http\Requests\UpdateSlotRequest;
use App\Models\DiscardedProduct;
use App\Models\RestockLog;
use App\Models\ShelfLife;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InventoryController extends Controller
{
    private const MAX_RESTOCK_HISTORY = 25;

    public function index(ApiController $api, Request $request): Response
    {
        $filters = $this->inventoryFilters($request);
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

        $this->sortSlots($slots);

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
                'slot' => $slot['slot'],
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
        $this->sortShelfLifeRows($shelfLifeRows, $filters);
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
            'inventoryState' => $machineData['inventoryState'] ?? ($machineData['machineStatus']->value === 'offline' ? 'offline' : 'ok'),
            'inventoryError' => $machineData['inventoryError'] ?? null,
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
                'filters' => $filters,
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

        return redirect()->route('inventory', $this->inventoryFilterQuery($request));
    }

    public function restock(ApiController $api, Request $request, string $slot): RedirectResponse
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

        return redirect()->route('inventory', $this->inventoryFilterQuery($request));
    }

    /**
     * @return array{slot_status: string, shelf_stock: string, shelf_duration: string}
     */
    private function inventoryFilters(Request $request): array
    {
        $allowedValues = [
            'slot_status' => ['all', StockStatus::Habis->value, StockStatus::Rendah->value, StockStatus::Aman->value],
            'shelf_stock' => ['all', 'ascending', 'descending'],
            'shelf_duration' => ['all', 'newest', 'oldest'],
        ];

        $filters = [];

        foreach ($allowedValues as $key => $allowed) {
            $value = $request->query($key);
            $filters[$key] = is_string($value) && in_array($value, $allowed, true)
                ? $value
                : 'all';
        }

        return $filters;
    }

    private function inventoryFilterQuery(Request $request): array
    {
        return array_filter(
            $this->inventoryFilters($request),
            static fn (string $value): bool => $value !== 'all',
        );
    }

    private function sortSlots(array &$slots): void
    {
        $statusPriority = [
            StockStatus::Habis->value => 0,
            StockStatus::Rendah->value => 1,
            StockStatus::Aman->value => 2,
        ];

        usort($slots, function (array $left, array $right) use ($statusPriority): int {
            $statusOrder = ($statusPriority[$left['status']->value] ?? 3)
                <=> ($statusPriority[$right['status']->value] ?? 3);
            if ($statusOrder !== 0) {
                return $statusOrder;
            }

            $stockOrder = $left['stock'] <=> $right['stock'];
            if ($stockOrder !== 0) {
                return $stockOrder;
            }

            preg_match('/\d+/', $left['slot'], $leftMatch);
            preg_match('/\d+/', $right['slot'], $rightMatch);

            return ((int) ($leftMatch[0] ?? 0) <=> (int) ($rightMatch[0] ?? 0))
                ?: strcmp($left['slot'], $right['slot']);
        });
    }

    private function sortShelfLifeRows(array &$rows, array $filters): void
    {
        $stockDirection = match ($filters['shelf_stock']) {
            'ascending' => 1,
            'descending' => -1,
            default => 0,
        };
        $durationDirection = match ($filters['shelf_duration']) {
            'newest' => -1,
            'oldest' => 1,
            default => 0,
        };

        if ($stockDirection === 0 && $durationDirection === 0) {
            usort($rows, function (array $left, array $right): int {
                $leftSlot = strtoupper(trim((string) ($left['slot'] ?? '')));
                $rightSlot = strtoupper(trim((string) ($right['slot'] ?? '')));

                preg_match('/^([A-Z]+)(\d+)$/', $leftSlot, $leftParts);
                preg_match('/^([A-Z]+)(\d+)$/', $rightSlot, $rightParts);

                if ($leftParts !== [] && $rightParts !== []) {
                    $prefixOrder = strcmp($leftParts[1], $rightParts[1]);
                    if ($prefixOrder !== 0) {
                        return $prefixOrder;
                    }

                    return ((int) $leftParts[2] <=> (int) $rightParts[2])
                        ?: strnatcasecmp($leftSlot, $rightSlot);
                }

                return strnatcasecmp($leftSlot, $rightSlot);
            });

            return;
        }

        usort($rows, function (array $left, array $right) use ($stockDirection, $durationDirection): int {
            if ($stockDirection !== 0) {
                $stockOrder = ($left['stock'] <=> $right['stock']) * $stockDirection;
                if ($stockOrder !== 0) {
                    return $stockOrder;
                }
            }

            if ($durationDirection !== 0) {
                $leftTimestamp = $left['duration_timestamp'];
                $rightTimestamp = $right['duration_timestamp'];
                $leftMissing = ! is_int($leftTimestamp) || $leftTimestamp <= 0;
                $rightMissing = ! is_int($rightTimestamp) || $rightTimestamp <= 0;

                if ($leftMissing !== $rightMissing) {
                    return $leftMissing ? 1 : -1;
                }

                return (($leftTimestamp ?? 0) <=> ($rightTimestamp ?? 0)) * $durationDirection;
            }

            return 0;
        });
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
