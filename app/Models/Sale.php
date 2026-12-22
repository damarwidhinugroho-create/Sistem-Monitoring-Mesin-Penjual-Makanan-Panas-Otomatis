<?php

namespace App\Models;

use App\Enums\SalesPeriod;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use UnexpectedValueException;

class Sale extends Model
{
    private const MACHINE_ID = 3;

    private const TOKEN_CACHE_KEY = 'vending.sales.token';

    private const ORDER_CACHE_FRESH_SECONDS = 60;

    private const ORDER_CACHE_STALE_SECONDS = 3600;

    private const ORDER_STALE_FALLBACK_HOURS = 24;

    private const API_TIMEOUT_SECONDS = 6;

    protected $fillable = ['machine_id', 'product_id', 'amount', 'payment_method', 'sold_at'];

    public static function fetchSalesData(SalesPeriod $period, ?string $orderCode = null): array
    {
        return self::fetchSalesDataForPeriods([$period], $orderCode)[$period->value];
    }

    public static function fetchDashboardHourlySales(): array
    {
        try {
            $orders = self::fetchOrders(null);
            $orders = self::filterByMachine($orders);
            $orders = self::filterByCompletedStatus($orders);
            $now = Carbon::now()->timezone('Asia/Jakarta');
            $weekStart = $now->copy()->startOfWeek(Carbon::MONDAY);
            $last24HoursStart = $now->copy()->subHours(24);
            $from = $weekStart->lessThan($last24HoursStart) ? $weekStart : $last24HoursStart;
            $ordersInWindow = array_values(array_filter(
                $orders,
                function (array $order) use ($from, $now): bool {
                    $createdAt = self::orderChartDate($order);

                    return $createdAt !== null
                        && $createdAt->greaterThanOrEqualTo($from)
                        && $createdAt->lessThanOrEqualTo($now);
                }
            ));
            $normalizedOrders = array_values(array_map(
                fn (array $order): array => self::normalizeOrder($order),
                $ordersInWindow
            ));
            $ordersLast24Hours = array_values(array_filter(
                $normalizedOrders,
                fn (array $order): bool => $order['created_at_carbon']?->greaterThanOrEqualTo($last24HoursStart) ?? false
            ));
            $todayOrders = array_values(array_filter(
                $normalizedOrders,
                fn (array $order): bool => $order['created_at_carbon']?->isSameDay($now) ?? false
            ));
            $chart = self::buildChart($normalizedOrders, SalesPeriod::Jam);
            $chartValues = data_get($chart, 'values', []);
            $workweekChart = self::buildWorkweekChart($normalizedOrders, $now);
            $currentHourRevenue = $chartValues === [] ? null : $chartValues[array_key_last($chartValues)];

            return [
                'metrics' => [
                    'transaction_count' => count($ordersLast24Hours),
                ],
                'chart' => $chart,
                'workweek_chart' => $workweekChart,
                'today' => [
                    'revenue' => array_sum(array_map(
                        fn (array $order): float => $order['total_amount'] ?? 0.0,
                        $todayOrders
                    )),
                ],
                'hour' => [
                    'revenue' => $currentHourRevenue,
                    'total_revenue' => array_sum($chartValues),
                ],
            ];
        } catch (ConnectionException) {
            return self::emptyDashboardHourlySales();
        } catch (RuntimeException|UnexpectedValueException) {
            return self::emptyDashboardHourlySales();
        }
    }

    public static function apiAccessToken(bool $forceRefresh = false): string
    {
        return self::authenticate($forceRefresh);
    }

    public static function fetchSalesDataForPeriods(array $periods, ?string $orderCode = null): array
    {
        $error = null;

        try {
            $orders = self::fetchOrders($orderCode);
            $orders = self::filterByMachine($orders);
            $orders = self::filterByCompletedStatus($orders);
        } catch (ConnectionException) {
            $orders = [];
            $error = 'Tidak dapat terhubung ke API Vending.';
        } catch (RuntimeException|UnexpectedValueException $exception) {
            $orders = [];
            $error = $exception->getMessage();
        }

        $orders = array_merge($orders, self::localSimulationOrders($orderCode));

        if ($orders === []) {
            return self::emptyPeriodData($periods, $error ?? 'Data tidak ada/belum tersedia.');
        }

        $periodData = [];

        foreach ($periods as $period) {
            if (! $period instanceof SalesPeriod) {
                continue;
            }

            $periodData[$period->value] = self::buildSalesData(
                self::filterByPeriod($orders, $period),
                $period
            );

            if ($error !== null) {
                $periodData[$period->value]['error'] = $error;
            }
        }

        return $periodData;
    }

    private static function fetchOrders(?string $orderCode): array
    {
        $cacheKey = 'vending.sales.orders.'.hash('sha256', serialize([
            self::apiUrl(),
            self::MACHINE_ID,
            'completed',
            $orderCode,
        ]));
        $staleCacheKey = $cacheKey.'.last-known-good';

        try {
            return Cache::flexible(
                $cacheKey,
                [self::ORDER_CACHE_FRESH_SECONDS, self::ORDER_CACHE_STALE_SECONDS],
                function () use ($orderCode, $staleCacheKey): array {
                    $token = self::authenticate();
                    $response = self::ordersRequest($token, $orderCode);

                    if ($response->status() === 401) {
                        Cache::forget(self::TOKEN_CACHE_KEY);
                        $token = self::authenticate(true);
                        $response = self::ordersRequest($token, $orderCode);
                    }

                    if (! $response->successful()) {
                        throw new RuntimeException('Gagal mengambil data order dari API Vending.');
                    }

                    $orders = self::extractOrders($response->json());
                    Cache::put($staleCacheKey, $orders, now()->addHours(self::ORDER_STALE_FALLBACK_HOURS));

                    return $orders;
                }
            );
        } catch (ConnectionException|RuntimeException|UnexpectedValueException) {
            $staleOrders = Cache::get($staleCacheKey);

            return is_array($staleOrders) ? $staleOrders : [];
        }
    }

    private static function authenticate(bool $forceLogin = false): string
    {
        if (! $forceLogin) {
            $cachedToken = Cache::get(self::TOKEN_CACHE_KEY);

            if (is_string($cachedToken) && trim($cachedToken) !== '') {
                return $cachedToken;
            }
        }

        $email = config('app.api_vending_email');
        $password = config('app.api_vending_password');

        if (! is_string($email) || trim($email) === '' || ! is_string($password) || trim($password) === '') {
            throw new RuntimeException('Konfigurasi API Vending belum lengkap. Isi API_VENDING_EMAIL dan API_VENDING_PASSWORD pada file .env.');
        }

        $apiUrl = self::apiUrl();
        $response = Http::acceptJson()
            ->timeout(self::API_TIMEOUT_SECONDS)
            ->post(rtrim($apiUrl, '/').'/auth/login', [
                'email' => $email,
                'password' => $password,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Gagal login ke API Vending. Periksa API_VENDING_EMAIL dan API_VENDING_PASSWORD.');
        }

        $payload = $response->json();
        $token = data_get($payload, 'data.token')
            ?? data_get($payload, 'data.access_token')
            ?? data_get($payload, 'token')
            ?? data_get($payload, 'access_token');

        if (! is_string($token) || trim($token) === '') {
            throw new UnexpectedValueException('Respons login API Vending tidak memuat token.');
        }

        Cache::put(self::TOKEN_CACHE_KEY, $token, now()->addMinutes(55));

        return $token;
    }

    private static function ordersRequest(string $token, ?string $orderCode): Response
    {
        $query = [
            'machine_id' => self::MACHINE_ID,
            'status' => 'completed',
        ];

        if (is_string($orderCode) && trim($orderCode) !== '') {
            $query['order_code'] = $orderCode;
        }

        return Http::acceptJson()
            ->withToken($token)
            ->timeout(self::API_TIMEOUT_SECONDS)
            ->get(rtrim(self::apiUrl(), '/').'/orders', $query);
    }

    private static function apiUrl(): string
    {
        $apiUrl = config('app.api_vending_url');

        if (! is_string($apiUrl) || trim($apiUrl) === '') {
            throw new RuntimeException('API_VENDING_URL belum diatur pada file .env.');
        }

        return rtrim($apiUrl, '/');
    }

    private static function extractOrders(mixed $payload): array
    {
        if (! is_array($payload)) {
            throw new UnexpectedValueException('Respons API order harus berbentuk JSON object atau array.');
        }

        $candidates = [
            data_get($payload, 'data.orders'),
            data_get($payload, 'orders'),
            data_get($payload, 'data.data'),
            data_get($payload, 'data'),
            $payload,
        ];

        foreach ($candidates as $candidate) {
            if (! is_array($candidate)) {
                continue;
            }

            if (array_is_list($candidate)) {
                return array_values(array_filter($candidate, fn (mixed $row): bool => is_array($row)));
            }

            if (self::looksLikeOrder($candidate)) {
                return [$candidate];
            }
        }

        return [];
    }

    private static function looksLikeOrder(array $row): bool
    {
        return array_key_exists('id', $row)
            || array_key_exists('order_code', $row)
            || array_key_exists('machine_id', $row)
            || array_key_exists('total_amount', $row)
            || array_key_exists('order_items', $row)
            || array_key_exists('items', $row);
    }

    private static function filterByMachine(array $orders): array
    {
        return array_values(array_filter($orders, function (array $order): bool {
            $machineId = data_get($order, 'machine_id') ?? data_get($order, 'machine.id');

            return is_numeric($machineId) && (int) $machineId === self::MACHINE_ID;
        }));
    }

    private static function filterByCompletedStatus(array $orders): array
    {
        return array_values(array_filter($orders, function (array $order): bool {
            $status = data_get($order, 'status') ?? data_get($order, 'order_status');

            return is_string($status)
                && strtolower(trim($status)) === 'completed';
        }));
    }

    private static function filterByPeriod(array $orders, SalesPeriod $period): array
    {
        $window = self::chartWindow($period);
        $from = $window[0]['start'];
        $to = $window[4]['end'];

        return array_values(array_filter($orders, function (array $order) use ($from, $to): bool {
            $createdAt = self::orderChartDate($order);

            return $createdAt !== null
                && $createdAt->greaterThanOrEqualTo($from)
                && $createdAt->lessThanOrEqualTo($to);
        }));
    }

    private static function buildSalesData(array $orders, SalesPeriod $period): array
    {
        $normalizedOrders = array_values(array_map(
            fn (array $order): array => self::normalizeOrder($order),
            $orders
        ));

        $transactionCount = $normalizedOrders === [] ? null : count($normalizedOrders);
        $totalRevenue = self::sumAmounts($normalizedOrders, 'total_amount');
        $soldQuantity = 0.0;
        $wastedQuantity = 0.0;
        $wasteKnown = false;

        foreach ($normalizedOrders as $order) {
            foreach ($order['items'] as $item) {
                if ($item['qty'] !== null) {
                    $soldQuantity += $item['qty'];
                }

                if ($item['wasted_qty'] !== null) {
                    $wastedQuantity += $item['wasted_qty'];
                    $wasteKnown = true;
                }
            }
        }

        $window = self::chartWindow($period);
        $windowStart = $window[0]['start'] ?? null;
        $windowEnd = $window !== [] ? $window[array_key_last($window)]['end'] : null;
        $productPerformanceData = self::buildProductPerformanceWithTotals($normalizedOrders, $windowStart, $windowEnd);

        $wastePercentage = $productPerformanceData['total_products'] > 0
            ? ($productPerformanceData['total_wasted'] / $productPerformanceData['total_products']) * 100
            : ($wasteKnown && $soldQuantity > 0
                ? ($wastedQuantity / $soldQuantity) * 100
                : 0.0);

        return [
            'period' => $period,
            'error' => null,
            'metrics' => [
                'transaction_count' => $transactionCount,
                'total_revenue' => $totalRevenue,
                'waste_percentage' => $wastePercentage,
            ],
            'chart' => self::buildChart($normalizedOrders, $period),
            'product_performance' => $productPerformanceData['rows'],
            'transactions' => self::buildTransactions($normalizedOrders),
        ];
    }

    private static function normalizeOrder(array $order): array
    {
        $items = array_values(array_map(
            fn (array $item): array => self::normalizeItem($item),
            self::extractRowsFromValue(data_get($order, 'order_items'))
                ?: self::extractRowsFromValue(data_get($order, 'items'))
                ?: self::extractRowsFromValue(data_get($order, 'products'))
        ));

        $itemSubtotal = 0.0;

        foreach ($items as $item) {
            if ($item['subtotal'] !== null) {
                $itemSubtotal += $item['subtotal'];
            }
        }

        $payments = self::normalizePayments($order);
        $successfulPaymentAmount = 0.0;
        $paymentChartDate = null;

        foreach ($payments as $payment) {
            if (! $payment['is_successful']) {
                continue;
            }

            if ($payment['amount'] !== null) {
                $successfulPaymentAmount += $payment['amount'];
            }

            if ($paymentChartDate === null && $payment['created_at_carbon'] !== null) {
                $paymentChartDate = $payment['created_at_carbon'];
            }
        }

        $orderTotal = self::numeric(
            data_get($order, 'total_amount')
                ?? data_get($order, 'total')
                ?? data_get($order, 'total_price')
        );

        $revenueAmount = $orderTotal
            ?? ($successfulPaymentAmount > 0 ? $successfulPaymentAmount : null)
            ?? ($itemSubtotal > 0 ? $itemSubtotal : null);
        $refundAmount = self::refundAmount($order);

        if ($revenueAmount !== null) {
            $revenueAmount = max(0.0, $revenueAmount - $refundAmount);
        }

        $orderChartDate = self::orderChartDate($order);

        return [
            'id' => data_get($order, 'id'),
            'order_code' => data_get($order, 'order_code'),
            'machine_id' => data_get($order, 'machine_id') ?? data_get($order, 'machine.id'),
            'status' => data_get($order, 'status') ?? data_get($order, 'order_status'),
            'total_amount' => $revenueAmount,
            'created_at' => data_get($order, 'created_at'),
            'created_at_carbon' => $orderChartDate ?? $paymentChartDate,
            'is_simulated' => (bool) data_get($order, 'is_simulated', false),
            'items' => $items,
            'payments' => $payments,
        ];
    }

    private static function normalizeItem(array $item): array
    {
        $qty = self::numeric(data_get($item, 'qty') ?? data_get($item, 'quantity'));
        $unitPrice = self::numeric(
            data_get($item, 'unit_price')
                ?? data_get($item, 'price')
                ?? data_get($item, 'product.price')
        );
        $subtotal = self::numeric(
            data_get($item, 'subtotal')
                ?? data_get($item, 'total')
                ?? data_get($item, 'total_price')
        );

        if ($subtotal === null && $qty !== null && $unitPrice !== null) {
            $subtotal = $qty * $unitPrice;
        }

        return [
            'product_id' => data_get($item, 'product_id') ?? data_get($item, 'product.id'),
            'product_name' => data_get($item, 'product.name')
                ?? data_get($item, 'product_name')
                ?? data_get($item, 'name')
                ?? data_get($item, 'product.product_name'),
            'slot_id' => data_get($item, 'slot_id') ?? data_get($item, 'slot.id'),
            'qty' => $qty,
            'unit_price' => $unitPrice,
            'subtotal' => $subtotal,
            'wasted_qty' => self::numeric(
                data_get($item, 'wasted_qty')
                    ?? data_get($item, 'waste_qty')
                    ?? data_get($item, 'discarded_qty')
            ),
        ];
    }

    private static function normalizePayments(array $order): array
    {
        $payments = self::extractRowsFromValue(
            data_get($order, 'payments') ?? data_get($order, 'payment')
        );

        return array_values(array_map(function (array $payment): array {
            $status = data_get($payment, 'status');
            $createdAt = data_get($payment, 'created_at');

            return [
                'payment_method' => data_get($payment, 'payment_method')
                    ?? data_get($payment, 'method'),
                'status' => $status,
                'is_successful' => is_string($status)
                    && in_array(strtolower(trim($status)), [
                        'completed',
                        'paid',
                        'success',
                        'succeeded',
                        'successful',
                    ], true),
                'amount' => self::numeric(data_get($payment, 'amount')),
                'created_at' => $createdAt,
                'created_at_carbon' => self::parseDate($createdAt),
            ];
        }, $payments));
    }

    private static function refundAmount(array $order): float
    {
        $refundRows = self::extractRowsFromValue(
            data_get($order, 'payment_refunds')
                ?? data_get($order, 'refunds')
        );

        $payments = self::extractRowsFromValue(
            data_get($order, 'payments') ?? data_get($order, 'payment')
        );

        foreach ($payments as $payment) {
            $paymentRefunds = self::extractRowsFromValue(
                data_get($payment, 'payment_refunds')
                    ?? data_get($payment, 'refunds')
            );
            $refundRows = [...$refundRows, ...$paymentRefunds];
        }

        $refundAmount = 0.0;

        foreach ($refundRows as $refund) {
            $amount = self::numeric(
                data_get($refund, 'refund_amount')
                    ?? data_get($refund, 'amount')
            );

            if ($amount !== null) {
                $refundAmount += $amount;
            }
        }

        return $refundAmount;
    }

    private static function extractRowsFromValue(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        if (array_is_list($value)) {
            return array_values(array_filter($value, fn (mixed $row): bool => is_array($row)));
        }

        if (is_array(data_get($value, 'data'))) {
            return self::extractRowsFromValue(data_get($value, 'data'));
        }

        return [$value];
    }

    /**
     * @return array{rows: array<int, array<string, string>>, total_products: float, total_wasted: float}
     */
    private static function buildProductPerformanceWithTotals(array $orders, ?Carbon $windowStart, ?Carbon $windowEnd): array
    {
        $performance = [];

        $ensureProduct = function (string $key, ?string $name) use (&$performance): void {
            if (! isset($performance[$key])) {
                $performance[$key] = [
                    'product' => $name ?? '-',
                    'sold' => 0.0,
                    'total_products' => 0.0,
                    'wasted' => 0.0,
                    'latest_timestamp' => 0,
                ];
            } elseif (($performance[$key]['product'] === '-' || $performance[$key]['product'] === '') && $name !== null) {
                $performance[$key]['product'] = $name;
            }
        };

        $normalizeProductKey = function (?string $name): string {
            $trimmed = trim((string) $name);

            return $trimmed === '' ? '' : mb_strtolower($trimmed);
        };

        foreach ($orders as $order) {
            $orderTimestamp = $order['created_at_carbon']?->getTimestamp() ?? 0;

            foreach ($order['items'] as $item) {
                $name = is_string($item['product_name']) && trim($item['product_name']) !== ''
                    ? trim($item['product_name'])
                    : null;
                $key = $normalizeProductKey($name);

                if ($key === '') {
                    $key = 'unknown:'.($item['product_id'] ?? 'item');
                }

                $ensureProduct($key, $name);

                if ($orderTimestamp > $performance[$key]['latest_timestamp']) {
                    $performance[$key]['latest_timestamp'] = $orderTimestamp;
                }

                if ($item['qty'] !== null) {
                    $performance[$key]['sold'] += $item['qty'];
                }

                if ($item['wasted_qty'] !== null) {
                    $performance[$key]['wasted'] += $item['wasted_qty'];
                }
            }
        }

        if ($windowStart !== null && $windowEnd !== null) {
            foreach (RestockLog::query()->get(['product_name', 'quantity_added', 'restocked_at']) as $log) {
                $rawRestockedAt = $log->getRawOriginal('restocked_at');

                if (! $rawRestockedAt) {
                    continue;
                }

                $restockedAt = Carbon::parse((string) $rawRestockedAt, 'Asia/Jakarta');

                if ($restockedAt->lessThan($windowStart) || $restockedAt->greaterThan($windowEnd)) {
                    continue;
                }

                $name = is_string($log->product_name) && trim($log->product_name) !== ''
                    ? trim($log->product_name)
                    : null;
                $key = $normalizeProductKey($name);

                if ($key === '') {
                    continue;
                }

                $ensureProduct($key, $name);
                $performance[$key]['total_products'] += (float) $log->quantity_added;
                if ($restockedAt->getTimestamp() > $performance[$key]['latest_timestamp']) {
                    $performance[$key]['latest_timestamp'] = $restockedAt->getTimestamp();
                }
            }

            foreach (DiscardedProduct::query()->get(['product_name', 'quantity', 'restocked_at']) as $discarded) {
                $rawRestockedAt = $discarded->getRawOriginal('restocked_at');

                if (! $rawRestockedAt) {
                    continue;
                }

                $restockedAt = Carbon::parse((string) $rawRestockedAt, 'Asia/Jakarta');

                if ($restockedAt->lessThan($windowStart) || $restockedAt->greaterThan($windowEnd)) {
                    continue;
                }

                $name = is_string($discarded->product_name) && trim($discarded->product_name) !== ''
                    ? trim($discarded->product_name)
                    : null;
                $key = $normalizeProductKey($name);

                if ($key === '') {
                    continue;
                }

                $ensureProduct($key, $name);
                $performance[$key]['wasted'] += (float) $discarded->quantity;
                if ($restockedAt->getTimestamp() > $performance[$key]['latest_timestamp']) {
                    $performance[$key]['latest_timestamp'] = $restockedAt->getTimestamp();
                }
            }
        }

        $totalProductsAll = 0.0;
        $totalWastedAll = 0.0;

        $rows = array_map(function (array $product) use (&$totalProductsAll, &$totalWastedAll): array {
            $totalProducts = (float) $product['total_products'];
            $wasted = (float) $product['wasted'];
            $wasteRate = $totalProducts > 0 ? ($wasted / $totalProducts) * 100 : 0.0;

            $totalProductsAll += $totalProducts;
            $totalWastedAll += $wasted;

            return [
                'product' => $product['product'] ?: '-',
                'sold' => number_format((float) $product['sold'], 0, ',', '.'),
                'total_products' => number_format($totalProducts, 0, ',', '.'),
                'wasted' => number_format($wasted, 0, ',', '.'),
                'waste_rate' => number_format($wasteRate, 1, ',', '.').'%',
                'waste_rate_value' => round($wasteRate, 4),
                'latest_timestamp' => (int) $product['latest_timestamp'],
                '_sold_raw' => (float) $product['sold'],
            ];
        }, array_values($performance));

        usort($rows, function (array $left, array $right): int {
            $byTime = $right['latest_timestamp'] <=> $left['latest_timestamp'];

            if ($byTime !== 0) {
                return $byTime;
            }

            return $right['_sold_raw'] <=> $left['_sold_raw'];
        });

        $rows = array_map(function (array $row): array {
            unset($row['_sold_raw']);

            return $row;
        }, $rows);

        return [
            'rows' => $rows,
            'total_products' => $totalProductsAll,
            'total_wasted' => $totalWastedAll,
        ];
    }

    private static function buildTransactions(array $orders): array
    {
        usort(
            $orders,
            fn (array $left, array $right): int => ($right['created_at_carbon']?->getTimestamp() ?? 0)
                <=> ($left['created_at_carbon']?->getTimestamp() ?? 0)
        );

        $transactions = [];

        foreach ($orders as $order) {
            $time = $order['created_at_carbon']?->format('d M Y, H:i') ?? '-';
            $items = $order['items'];

            if ($items === []) {
                $transactions[] = [
                    'time' => $time,
                    'product' => '-',
                    'unit_price' => '-',
                    'qty' => '-',
                    'is_simulated' => (bool) $order['is_simulated'],
                    'amount' => $order['total_amount'] !== null
                        ? 'Rp'.number_format($order['total_amount'], 0, ',', '.')
                        : '-',
                ];

                continue;
            }

            foreach ($items as $item) {
                $amount = $item['subtotal'] ?? $order['total_amount'];
                $unitPrice = $item['unit_price'];

                if ($unitPrice === null && $amount !== null && $item['qty'] !== null && $item['qty'] > 0) {
                    $unitPrice = $amount / $item['qty'];
                }

                $transactions[] = [
                    'time' => $time,
                    'product' => is_string($item['product_name']) && trim($item['product_name']) !== ''
                        ? $item['product_name']
                        : '-',
                    'unit_price' => $unitPrice !== null
                        ? 'Rp'.number_format($unitPrice, 0, ',', '.')
                        : '-',
                    'qty' => $item['qty'] !== null
                        ? number_format($item['qty'], 0, ',', '.')
                        : '-',
                    'is_simulated' => (bool) $order['is_simulated'],
                    'amount' => $amount !== null
                        ? 'Rp'.number_format($amount, 0, ',', '.')
                        : '-',
                ];
            }
        }

        return $transactions;
    }

    private static function localSimulationOrders(?string $orderCode): array
    {
        $query = Order::query()
            ->where('is_simulated', true)
            ->where('status', 'completed')
            ->with(['items', 'payments'])
            ->orderBy('created_at');

        if ($orderCode !== null && trim($orderCode) !== '') {
            $query->where('order_code', $orderCode);
        }

        return $query->get()
            ->map(fn (Order $order): array => $order->toSalesOrder())
            ->all();
    }

    private static function buildChart(array $orders, SalesPeriod $period): array
    {
        $window = self::chartWindow($period);
        $bucketValues = [];

        foreach ($window as $bucket) {
            $bucketValues[$bucket['key']] = 0.0;
        }

        foreach ($orders as $order) {
            $createdAt = $order['created_at_carbon'];

            if ($createdAt === null) {
                continue;
            }

            $bucketKey = match ($period) {
                SalesPeriod::Jam => $createdAt->copy()->startOfHour()->getTimestamp(),
                SalesPeriod::Hari => $createdAt->copy()->startOfDay()->getTimestamp(),
                SalesPeriod::Minggu => $createdAt->copy()->startOfWeek()->getTimestamp(),
            };

            if (
                array_key_exists($bucketKey, $bucketValues)
                && $order['total_amount'] !== null
            ) {
                $bucketValues[$bucketKey] += $order['total_amount'];
            }
        }

        return [
            'labels' => array_column($window, 'label'),
            'values' => array_values($bucketValues),
        ];
    }

    private static function buildWorkweekChart(array $orders, Carbon $now): array
    {
        $weekStart = $now->copy()->startOfWeek(Carbon::MONDAY);
        $bucketValues = [];
        $labels = [];

        for ($offset = 0; $offset < 5; $offset++) {
            $day = $weekStart->copy()->addDays($offset);
            $key = $day->toDateString();
            $labels[] = $day->locale('id')->translatedFormat('l');
            $bucketValues[$key] = 0.0;
        }

        foreach ($orders as $order) {
            $createdAt = $order['created_at_carbon'];
            $key = $createdAt?->toDateString();

            if ($key !== null && array_key_exists($key, $bucketValues) && $order['total_amount'] !== null) {
                $bucketValues[$key] += $order['total_amount'];
            }
        }

        return [
            'labels' => $labels,
            'values' => array_values($bucketValues),
        ];
    }

    private static function chartWindow(SalesPeriod $period): array
    {
        $now = Carbon::now()->timezone('Asia/Jakarta');
        $currentStart = match ($period) {
            SalesPeriod::Jam => $now->copy()->startOfHour(),
            SalesPeriod::Hari => $now->copy()->startOfDay(),
            SalesPeriod::Minggu => $now->copy()->startOfWeek(),
        };
        $step = match ($period) {
            SalesPeriod::Jam => 'hour',
            SalesPeriod::Hari => 'day',
            SalesPeriod::Minggu => 'week',
        };
        $buckets = [];

        for ($index = 4; $index >= 0; $index--) {
            $start = match ($step) {
                'hour' => $currentStart->copy()->subHours($index),
                'day' => $currentStart->copy()->subDays($index),
                'week' => $currentStart->copy()->subWeeks($index),
            };
            $end = match ($step) {
                'hour' => $start->copy()->addHour()->subSecond(),
                'day' => $start->copy()->addDay()->subSecond(),
                'week' => $start->copy()->addWeek()->subSecond(),
            };

            $label = match ($period) {
                SalesPeriod::Jam => $start->format('H:00'),
                SalesPeriod::Hari => $start->locale('id')->translatedFormat('D, d M'),
                SalesPeriod::Minggu => $start->locale('id')->translatedFormat('d M')
                    .' - '.$end->locale('id')->translatedFormat('d M'),
            };

            $buckets[] = [
                'key' => $start->getTimestamp(),
                'label' => $label,
                'start' => $start,
                'end' => $end,
            ];
        }

        return $buckets;
    }

    private static function sumAmounts(array $orders, string $key): ?float
    {
        $amounts = array_values(array_filter(
            array_column($orders, $key),
            fn (?float $amount): bool => $amount !== null
        ));

        return $amounts === [] ? null : (float) array_sum($amounts);
    }

    private static function numeric(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        if (is_string($value) && is_numeric(trim($value))) {
            return (float) trim($value);
        }

        return null;
    }

    private static function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (InvalidFormatException) {
            return null;
        }
    }

    private static function orderChartDate(array $order): ?Carbon
    {
        $createdAt = self::parseDate(data_get($order, 'created_at'));

        if ($createdAt !== null) {
            return $createdAt->timezone('Asia/Jakarta');
        }

        $payments = self::extractRowsFromValue(
            data_get($order, 'payments') ?? data_get($order, 'payment')
        );

        foreach ($payments as $payment) {
            $paymentDate = self::parseDate(data_get($payment, 'created_at'));

            if ($paymentDate !== null) {
                return $paymentDate->timezone('Asia/Jakarta');
            }
        }

        return null;
    }

    private static function emptySalesData(SalesPeriod $period, string $error): array
    {
        return [
            'period' => $period,
            'error' => $error,
            'metrics' => [
                'transaction_count' => null,
                'total_revenue' => null,
                'waste_percentage' => null,
            ],
            'chart' => [
                'labels' => [],
                'values' => [],
            ],
            'product_performance' => [],
            'transactions' => [],
        ];
    }

    private static function emptyPeriodData(array $periods, string $error): array
    {
        $periodData = [];

        foreach ($periods as $period) {
            if ($period instanceof SalesPeriod) {
                $periodData[$period->value] = self::emptySalesData($period, $error);
            }
        }

        return $periodData;
    }

    private static function emptyDashboardHourlySales(): array
    {
        $now = Carbon::now()->timezone('Asia/Jakarta');
        $chart = self::buildChart([], SalesPeriod::Jam);

        return [
            'metrics' => [
                'transaction_count' => 0,
            ],
            'chart' => $chart,
            'workweek_chart' => self::buildWorkweekChart([], $now),
            'today' => [
                'revenue' => 0.0,
            ],
            'hour' => [
                'revenue' => 0.0,
                'total_revenue' => 0.0,
            ],
        ];
    }
}
