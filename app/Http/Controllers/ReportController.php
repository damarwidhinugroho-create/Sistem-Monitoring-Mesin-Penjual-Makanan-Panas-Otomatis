<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Models\DiscardedProduct;
use App\Models\Order;
use App\Models\RestockLog;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class ReportController extends Controller
{
    public function __invoke(ApiController $api): View
    {
        return view('pages.laporan', ['machineStatus' => $api->getMachineStatus()]);
    }

    public function data(Request $request): JsonResponse
    {
        $todayKey = now('Asia/Jakarta')->toDateString();

        $validator = Validator::make($request->all(), [
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d'],
        ], [
            'start_date.required' => 'Tanggal mulai wajib dipilih.',
            'start_date.date_format' => 'Format tanggal mulai tidak valid.',
            'end_date.required' => 'Tanggal akhir wajib dipilih.',
            'end_date.date_format' => 'Format tanggal akhir tidak valid.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $startKey = (string) $request->query('start_date');
        $endKey = (string) $request->query('end_date');

        // Normalisasi agar start <= end
        if ($endKey < $startKey) {
            [$startKey, $endKey] = [$endKey, $startKey];
        }

        if ($endKey > $todayKey || $startKey > $todayKey) {
            return response()->json([
                'message' => 'Rentang tanggal tidak boleh melewati hari ini ('.Carbon::parse($todayKey)->format('d/m/Y').' WIB).',
            ], 422);
        }

        $startWib = Carbon::createFromFormat('Y-m-d', $startKey, 'Asia/Jakarta')->startOfDay();
        $endWib = Carbon::createFromFormat('Y-m-d', $endKey, 'Asia/Jakarta')->endOfDay();
        $appTimezone = (string) config('app.timezone', 'UTC');

        $sales = [];
        try {
            if (Schema::hasTable('orders') && Schema::hasTable('order_items')) {
                $orders = Order::query()
                    ->with('items')
                    ->where('machine_id', ApiController::MACHINE_ID)
                    ->where('status', 'completed')
                    ->orderBy('created_at')
                    ->get();

                foreach ($orders as $order) {
                    $rawCreated = $order->getRawOriginal('created_at');
                    if (! $rawCreated) {
                        continue;
                    }
                    $occurredWib = Carbon::parse((string) $rawCreated, $appTimezone)->timezone('Asia/Jakarta');
                    if ($occurredWib->lt($startWib) || $occurredWib->gt($endWib)) {
                        continue;
                    }

                    if ($order->items->isEmpty()) {
                        $sales[] = [
                            'id' => (string) ($order->order_code ?: 'ORD-'.$order->id),
                            'occurredAt' => $occurredWib->toIso8601String(),
                            'slot' => '—',
                            'product' => '—',
                            'quantity' => 0,
                            'unitPrice' => 0,
                            'total' => (float) $order->total_amount,
                        ];
                        continue;
                    }

                    foreach ($order->items as $item) {
                        $sales[] = [
                            'id' => (string) ($order->order_code ?: 'ORD-'.$order->id),
                            'occurredAt' => $occurredWib->toIso8601String(),
                            'slot' => (string) ($item->slot_id ?: '—'),
                            'product' => (string) ($item->product_name ?: '—'),
                            'quantity' => (int) $item->qty,
                            'unitPrice' => (float) $item->unit_price,
                            'total' => (float) $item->subtotal,
                        ];
                    }
                }
            }
        } catch (\Throwable) {
            $sales = [];
        }

        $restocks = [];
        try {
            if (Schema::hasTable('restock_logs')) {
                $discardedMap = [];
                if (Schema::hasTable('discarded_products')) {
                    foreach (DiscardedProduct::query()->get(['slot_code', 'product_name', 'quantity', 'restocked_at']) as $discarded) {
                        $rawRestockedAt = $discarded->getRawOriginal('restocked_at');
                        $timeKey = $rawRestockedAt ? Carbon::parse((string) $rawRestockedAt, 'Asia/Jakarta')->format('Y-m-d H:i:s') : '';
                        $key = SalesController::normalizeSlotCode($discarded->slot_code).'|'.mb_strtolower(trim((string) $discarded->product_name)).'|'.$timeKey;
                        $discardedMap[$key] = ($discardedMap[$key] ?? 0) + (int) $discarded->quantity;
                    }
                }

                $logs = RestockLog::query()
                    ->orderBy('restocked_at')
                    ->orderBy('id')
                    ->get();

                foreach ($logs as $log) {
                    $rawRestockedAt = $log->getRawOriginal('restocked_at');
                    if (! $rawRestockedAt) {
                        continue;
                    }
                    $occurredWib = Carbon::parse((string) $rawRestockedAt, 'Asia/Jakarta');
                    if ($occurredWib->lt($startWib) || $occurredWib->gt($endWib)) {
                        continue;
                    }

                    $timeKey = $occurredWib->format('Y-m-d H:i:s');
                    $matchKey = SalesController::normalizeSlotCode($log->slot_code).'|'.mb_strtolower(trim((string) $log->product_name)).'|'.$timeKey;

                    $restocks[] = [
                        'id' => 'RST-'.str_pad((string) $log->id, 3, '0', STR_PAD_LEFT),
                        'occurredAt' => $occurredWib->toIso8601String(),
                        'slot' => (string) ($log->slot_code ?: '—'),
                        'product' => (string) ($log->product_name ?: '—'),
                        'quantity' => (int) $log->quantity_added,
                        'discardedQuantity' => (int) ($discardedMap[$matchKey] ?? 0),
                    ];
                }
            }
        } catch (\Throwable) {
            $restocks = [];
        }

        $alerts = [];
        try {
            if (Schema::hasTable('alerts')) {
                $alertRows = Alert::query()
                    ->orderBy('triggered_at')
                    ->orderBy('id')
                    ->get();

                foreach ($alertRows as $alert) {
                    $rawTriggered = $alert->getRawOriginal('triggered_at');
                    if (! $rawTriggered) {
                        continue;
                    }
                    $occurredWib = Carbon::parse((string) $rawTriggered, $appTimezone)->timezone('Asia/Jakarta');
                    if ($occurredWib->lt($startWib) || $occurredWib->gt($endWib)) {
                        continue;
                    }

                    $alerts[] = $alert->toFrontendArray();
                }
            }
        } catch (\Throwable) {
            $alerts = [];
        }

        return response()->json([
            'start_date' => $startKey,
            'end_date' => $endKey,
            'sales' => $sales,
            'restocks' => $restocks,
            'alerts' => $alerts,
        ])->header('Cache-Control', 'no-store, private');
    }
}
