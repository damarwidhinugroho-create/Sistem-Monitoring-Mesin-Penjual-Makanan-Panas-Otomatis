<?php

namespace App\Http\Controllers;

use App\Enums\SalesPeriod;
use App\Http\Requests\SalesPeriodRequest;
use App\Models\DispenseConfirmation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\RestockLog;
use App\Models\Sale;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SalesController extends Controller
{
    public function __invoke(SalesPeriodRequest $request, ApiController $api): View
    {
        $period = SalesPeriod::from($request->validated('period'));
        $orderCode = $request->validated('order_code');
        $machineData = $api->getMachineData();
        $salesPeriods = Sale::fetchSalesDataForPeriods(
            SalesPeriod::cases(),
            is_string($orderCode) ? $orderCode : null
        );

        return view('pages.monitoring_penjualan', [
            'machineStatus' => $machineData['machineStatus'],
            'sales' => $salesPeriods[$period->value],
            'salesPeriods' => $salesPeriods,
        ]);
    }

    public function simulationPage(ApiController $api): View
    {
        $simulationOrders = Order::query()
            ->with(['item', 'payments'])
            ->where('is_simulated', true)
            ->latest('id')
            ->limit(15)
            ->get();

        return view('pages.simulasi_order', [
            'simulationInventory' => $this->localInventory($api->getMachineData()['inventory']),
            'simulationOrders' => $simulationOrders,
        ]);
    }

    public function simulate(Request $request, ApiController $api): RedirectResponse
    {
        $attributes = $request->validate([
            'machine_id' => ['required', 'integer', Rule::in([ApiController::MACHINE_ID])],
            'slot_code' => ['required', 'string', 'max:20'],
            'qty' => ['required', 'integer', 'min:1'],
            'payment_method' => ['required', 'string', Rule::in(['cash', 'qris', 'card'])],
            'items' => ['prohibited'],
            'order_items' => ['prohibited'],
            'products' => ['prohibited'],
            'product_ids' => ['prohibited'],
        ], [
            'slot_code.string' => 'Satu order hanya boleh berisi satu produk.',
            'items.prohibited' => 'Satu order hanya boleh berisi satu produk.',
            'order_items.prohibited' => 'Satu order hanya boleh berisi satu produk.',
            'products.prohibited' => 'Satu order hanya boleh berisi satu produk.',
            'product_ids.prohibited' => 'Satu order hanya boleh berisi satu produk.',
        ]);

        $slotCode = (string) $attributes['slot_code'];
        $normalizedSlotCode = $this->normalizeSlotCode($slotCode);
        $qty = (int) $attributes['qty'];
        $slot = collect($this->localInventory($api->getMachineData()['inventory']))
            ->first(fn (array $item): bool => $this->normalizeSlotCode((string) ($item['slot_code'] ?? '')) === $normalizedSlotCode);

        if ($slot === null) {
            throw ValidationException::withMessages([
                'slot_code' => 'Slot produk tidak ditemukan pada inventory lokal.',
            ]);
        }

        $resolvedSlotCode = (string) $slot['slot_code'];
        $lock = Cache::lock('simulation.inventory.stock.'.$normalizedSlotCode, 10);

        if (! $lock->get()) {
            throw ValidationException::withMessages([
                'qty' => 'Stok lokal sedang diproses. Silakan coba lagi.',
            ]);
        }

        try {
            $freshSlot = collect($this->localInventory($api->getMachineData()['inventory']))
                ->first(fn (array $item): bool => $this->normalizeSlotCode((string) ($item['slot_code'] ?? '')) === $normalizedSlotCode);
            $activeSlot = $freshSlot ?? $slot;
            $currentStock = (int) $activeSlot['stock'];

            if ($qty > $currentStock) {
                throw ValidationException::withMessages([
                    'qty' => 'Jumlah pembelian melebihi stok lokal yang tersedia ('.$currentStock.')',
                ]);
            }

            $now = now('Asia/Jakarta');
            $orderCode = 'SIM-'.Str::uuid()->toString();
            $unitPrice = (float) $activeSlot['price_value'];
            $subtotal = $unitPrice * $qty;

            $createdOrderId = DB::transaction(function () use (
                $resolvedSlotCode,
                $activeSlot,
                $qty,
                $unitPrice,
                $subtotal,
                $orderCode,
                $now,
                $attributes,
            ): int {
                $order = Order::query()->create([
                    'order_code' => $orderCode,
                    'status' => 'completed',
                    'total_amount' => $subtotal,
                    'machine_id' => ApiController::MACHINE_ID,
                    'is_simulated' => true,
                    'source' => 'simulation',
                ]);

                OrderItem::query()->create([
                    'order_id' => $order->id,
                    'product_id' => $activeSlot['product_id'],
                    'product_name' => $activeSlot['product'],
                    'slot_id' => $resolvedSlotCode,
                    'qty' => $qty,
                    'unit_price' => $unitPrice,
                    'subtotal' => $subtotal,
                ]);

                Payment::query()->create([
                    'order_id' => $order->id,
                    'payment_method' => $attributes['payment_method'],
                    'amount' => $subtotal,
                    'status' => 'paid',
                    'idempotency_key' => 'simulation-'.$orderCode,
                ]);

                DispenseConfirmation::query()->create([
                    'order_id' => $order->id,
                    'slot_code' => $resolvedSlotCode,
                    'status' => 'confirmed',
                    'confirmed_at' => $now,
                ]);

                return (int) $order->id;
            });

            $updates = session('operator.slot_updates', []);
            $existingUpdate = is_array($updates[$resolvedSlotCode] ?? null) ? $updates[$resolvedSlotCode] : [];

            foreach ($updates as $key => $value) {
                if ($key !== $resolvedSlotCode && $this->normalizeSlotCode((string) $key) === $normalizedSlotCode) {
                    if (is_array($value)) {
                        $existingUpdate = array_merge($value, $existingUpdate);
                    }
                    unset($updates[$key]);
                }
            }

            $sessionFillTimestamp = isset($existingUpdate['filled_at_timestamp'])
                ? (int) $existingUpdate['filled_at_timestamp']
                : null;

            $updates[$resolvedSlotCode] = array_merge($existingUpdate, [
                'stock' => max(0, $currentStock - $qty),
                'last_sim_synced_order_id' => $createdOrderId,
                'last_sim_synced_for_fill' => $sessionFillTimestamp,
            ]);
            session(['operator.slot_updates' => $updates]);
        } finally {
            $lock->release();
        }

        return redirect()
            ->route('simulation.order')
            ->with('success', 'Simulasi order '.$orderCode.' berhasil.');
    }

    /**
     * @return array<string, int>
     */
    public static function effectiveStockMap(array $apiRows): array
    {
        $map = [];

        foreach (self::resolveLocalInventory($apiRows) as $item) {
            $normalizedKey = self::normalizeSlotCode((string) ($item['slot_code'] ?? ''));

            if ($normalizedKey !== '') {
                $map[$normalizedKey] = (int) $item['stock'];
            }
        }

        return $map;
    }

    private function localInventory(array $apiRows): array
    {
        return self::resolveLocalInventory($apiRows);
    }

    private static function resolveLocalInventory(array $apiRows): array
    {
        $updates = session('operator.slot_updates', []);
        $normalizedUpdates = [];

        foreach ($updates as $key => $value) {
            if (! is_array($value)) {
                continue;
            }

            $normalizedKey = self::normalizeSlotCode((string) $key);

            if ($normalizedKey !== '') {
                $normalizedUpdates[$normalizedKey] = $value;
            }
        }

        $latestRestocks = self::latestRestocksByNormalizedSlot();
        $simulatedItems = self::simulatedOrderItemsByNormalizedSlot();

        return array_values(array_map(function (array $row, int $index) use (
            $normalizedUpdates,
            $latestRestocks,
            $simulatedItems,
        ): array {
            $slotCode = (string) ($row['slot_code'] ?? 'A'.($index + 1));
            $normalizedKey = self::normalizeSlotCode($slotCode);
            $slotUpdate = $normalizedUpdates[$normalizedKey] ?? [];
            $latestRestock = $latestRestocks[$normalizedKey] ?? null;
            $slotOrders = $simulatedItems[$normalizedKey] ?? [];

            $apiStock = max(0, (int) ($row['quantity'] ?? 0));
            $restockTimestamp = $latestRestock['timestamp'] ?? null;
            $sessionHasStock = array_key_exists('stock', $slotUpdate);
            $sessionFillTimestamp = isset($slotUpdate['filled_at_timestamp'])
                ? (int) $slotUpdate['filled_at_timestamp']
                : null;

            if (
                $sessionHasStock
                && $sessionFillTimestamp !== null
                && ($restockTimestamp === null || $sessionFillTimestamp > $restockTimestamp)
            ) {
                $baseStock = (int) $slotUpdate['stock'];

                if (
                    isset($slotUpdate['last_sim_synced_for_fill'], $slotUpdate['last_sim_synced_order_id'])
                    && (int) $slotUpdate['last_sim_synced_for_fill'] === $sessionFillTimestamp
                ) {
                    $deducted = self::sumSimulatedQty($slotOrders, null, (int) $slotUpdate['last_sim_synced_order_id']);
                } else {
                    $deducted = self::sumSimulatedQty($slotOrders, $sessionFillTimestamp, null);
                }
            } elseif ($latestRestock !== null) {
                $baseStock = $latestRestock['stock'];
                $deducted = self::sumSimulatedQty($slotOrders, $restockTimestamp, null);
            } elseif ($sessionHasStock && $sessionFillTimestamp === null) {
                $baseStock = (int) $slotUpdate['stock'];
                $deducted = isset($slotUpdate['last_sim_synced_order_id'])
                    ? self::sumSimulatedQty($slotOrders, null, (int) $slotUpdate['last_sim_synced_order_id'])
                    : 0;
            } else {
                $baseStock = $apiStock;
                $deducted = self::sumSimulatedQty($slotOrders, null, null);
            }

            $priceValue = (int) ($slotUpdate['price_value'] ?? $row['product']['price'] ?? 0);

            return [
                'slot_code' => $slotCode,
                'product_id' => $row['product']['id'] ?? $row['product_id'] ?? null,
                'product' => $slotUpdate['product'] ?? $row['product']['name'] ?? 'Produk Slot '.$slotCode,
                'stock' => max(0, $baseStock - $deducted),
                'capacity' => max(0, (int) ($row['maximum_stock'] ?? 0)),
                'price_value' => $priceValue,
                'price' => $slotUpdate['price'] ?? 'Rp '.number_format($priceValue, 0, ',', '.'),
            ];
        }, $apiRows, array_keys($apiRows)));
    }

    /**
     * @return array<string, array{stock: int, timestamp: int|null}>
     */
    private static function latestRestocksByNormalizedSlot(): array
    {
        $logs = RestockLog::query()
            ->orderByDesc('restocked_at')
            ->orderByDesc('id')
            ->get(['id', 'slot_code', 'quantity_added', 'restocked_at', 'created_at']);

        $latest = [];
        $appTimezone = (string) config('app.timezone', 'UTC');

        foreach ($logs as $log) {
            $normalizedKey = self::normalizeSlotCode($log->slot_code);

            if ($normalizedKey === '' || array_key_exists($normalizedKey, $latest)) {
                continue;
            }

            $rawCreatedAt = $log->getRawOriginal('created_at');
            $rawRestockedAt = $log->getRawOriginal('restocked_at');
            $timestamp = $rawCreatedAt
                ? Carbon::parse((string) $rawCreatedAt, $appTimezone)->getTimestamp()
                : ($rawRestockedAt
                    ? Carbon::parse((string) $rawRestockedAt, 'Asia/Jakarta')->getTimestamp()
                    : null);

            $latest[$normalizedKey] = [
                'stock' => max(0, (int) $log->quantity_added),
                'timestamp' => $timestamp,
            ];
        }

        return $latest;
    }

    /**
     * @return array<string, array<int, array{order_id: int, qty: int, timestamp: int}>>
     */
    private static function simulatedOrderItemsByNormalizedSlot(): array
    {
        $rows = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.is_simulated', true)
            ->where('orders.machine_id', ApiController::MACHINE_ID)
            ->where('orders.status', 'completed')
            ->get([
                'order_items.slot_id',
                'order_items.qty',
                'orders.id as order_id',
                'orders.created_at as order_created_at',
            ]);

        $grouped = [];
        $appTimezone = (string) config('app.timezone', 'UTC');

        foreach ($rows as $row) {
            $normalizedKey = self::normalizeSlotCode($row->slot_id);

            if ($normalizedKey === '') {
                continue;
            }

            $rawCreatedAt = $row->getRawOriginal('order_created_at') ?? $row->order_created_at;
            $timestamp = $rawCreatedAt
                ? Carbon::parse((string) $rawCreatedAt, $appTimezone)->getTimestamp()
                : 0;

            $grouped[$normalizedKey][] = [
                'order_id' => (int) $row->order_id,
                'qty' => (int) $row->qty,
                'timestamp' => $timestamp,
            ];
        }

        return $grouped;
    }

    /**
     * @param  array<int, array{order_id: int, qty: int, timestamp: int}>  $orders
     */
    private static function sumSimulatedQty(array $orders, ?int $sinceTimestamp, ?int $afterOrderId): int
    {
        $total = 0;

        foreach ($orders as $order) {
            if ($afterOrderId !== null && $order['order_id'] <= $afterOrderId) {
                continue;
            }

            if ($sinceTimestamp !== null && $order['timestamp'] < $sinceTimestamp) {
                continue;
            }

            $total += $order['qty'];
        }

        return $total;
    }

    public static function normalizeSlotCode(?string $slotCode): string
    {
        $normalized = strtoupper(trim((string) $slotCode));

        if ($normalized === '') {
            return '';
        }

        if (preg_match('/^([A-Z]+)0*(\d+)$/', $normalized, $matches) === 1) {
            return $matches[1].(string) ((int) $matches[2]);
        }

        return $normalized;
    }
}
