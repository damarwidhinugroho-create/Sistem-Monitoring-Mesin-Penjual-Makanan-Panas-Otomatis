<?php

namespace App\Http\Controllers;

use App\Enums\StockStatus;
use App\Http\Requests\UpdateSlotRequest;
use App\Services\RestockHistoryStore;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class InventoryController extends Controller
{
    public function index(ApiController $api, RestockHistoryStore $restockHistoryStore): View
    {
        $machineData = $api->getMachineData();
        $apiRows = $machineData['inventory'];
        $updates = session('operator.slot_updates', []);

        $slots = array_map(function (array $row, int $index) use ($updates): array {
            $number = $index + 1;
            $slot = $row['slot_code'] ?? 'A'.$number;
            $price = (int) ($row['product']['price'] ?? 0);
            $restockedAt = $row['last_restocked_at'] ?? null;
            $stock = (int) ($updates[$slot]['stock'] ?? $row['quantity'] ?? 0);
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
                'filled_at' => $updates[$slot]['filled_at'] ?? ($restockedAt ? Carbon::parse($restockedAt)->format('d/m/Y H:i') : '—'),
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
        $shelfLifeRows = array_map(fn (array $slot): array => [
            'product' => $slot['product'],
            'temperature' => '61°C',
            'stock' => $slot['stock'],
            'capacity' => $slot['capacity'],
            'minimum_stock' => $slot['minimum_stock'],
            'duration' => $slot['duration'],
            'remaining' => '—',
            'status' => null,
            'stock_status' => $slot['status'],
            'stock_percent' => $slot['stock_percent'],
        ], $slots);

        return view('pages.inventory_stok', [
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
                        'value' => '—',
                        'detail' => 'Data kedaluwarsa belum tersedia dari API.',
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
                // TODO: Replace session-backed restockHistory below with the real API/database source.
                'restockHistory' => $restockHistoryStore->all(),
            ],
        ]);
    }

    public function update(UpdateSlotRequest $request, string $slot, RestockHistoryStore $restockHistoryStore): RedirectResponse
    {
        $attributes = $request->validated();
        $updates = session('operator.slot_updates', []);
        $previousStock = (int) ($updates[$slot]['stock'] ?? 0);
        $newStock = (int) $attributes['stock'];
        $now = now('Asia/Jakarta');
        $updates[$slot] = array_merge($updates[$slot] ?? [], [
            'stock' => $newStock,
            'filled_at' => $now->format('d/m/Y H:i'),
        ]);

        session(['operator.slot_updates' => $updates]);

        if ($newStock > $previousStock) {
            $restockHistoryStore->add([
                'date' => $now->format('d/m/Y H:i'),
                'occurred_at' => $now->format('Y-m-d').'T'.$now->format('H:i:sP'),
                'slot' => $slot,
                'product' => (string) ($updates[$slot]['product'] ?? 'Produk '.$slot),
                'quantity' => '+'.($newStock - $previousStock),
            ]);
        }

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
}
