<?php

namespace App\Http\Controllers;

use App\Enums\MachineStatus;
use App\Models\Sale;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use UnexpectedValueException;

class ApiController extends Controller
{
    public const MACHINE_ID = 6;

    private const API_TIMEOUT_SECONDS = 10;

    private const CACHE_FRESH_SECONDS = 60;

    private const CACHE_STALE_SECONDS = 3600;

    private const STALE_FALLBACK_HOURS = 24;

    /**
     * @throws ConnectionException
     */
    public function getInventory(): array
    {
        return $this->normalizeInventory($this->fetchRows());
    }

    /**
     * @return array{inventory: array, machineStatus: MachineStatus}
     *
     * @throws ConnectionException
     */
    public function getMachineData(): array
    {
        $rows = $this->fetchRows();

        return [
            'inventory' => $this->normalizeInventory($rows),
            'machineStatus' => $this->machineStatusFromRows($rows),
        ];
    }

    /**
     * @throws ConnectionException
     */
    public function getMachineStatus(): MachineStatus
    {
        return $this->machineStatusFromRows($this->fetchRows());
    }

    /**
     * @return array{id: int, name: string, location: string, status: MachineStatus}
     *
     * @throws ConnectionException
     */
    public function getMachineDetails(): array
    {
        $apiUrl = $this->machinesApiUrl();
        $cacheKey = 'vending.machine.'.hash('sha256', $apiUrl);
        $staleCacheKey = $cacheKey.'.last-known-good';

        try {
            return Cache::flexible($cacheKey, [self::CACHE_FRESH_SECONDS, self::CACHE_STALE_SECONDS], function () use ($apiUrl, $staleCacheKey): array {
                $response = Http::acceptJson()
                    ->withToken(Sale::apiAccessToken())
                    ->timeout(self::API_TIMEOUT_SECONDS)
                    ->get($apiUrl);

                if ($response->status() === 401) {
                    $response = Http::acceptJson()
                        ->withToken(Sale::apiAccessToken(true))
                        ->timeout(self::API_TIMEOUT_SECONDS)
                        ->get($apiUrl);
                }

                $machine = $this->machineDetailsFromPayload($response->throw()->json());
                Cache::put($staleCacheKey, $machine, now()->addHours(self::STALE_FALLBACK_HOURS));

                return $machine;
            });
        } catch (ConnectionException|RequestException|RuntimeException|UnexpectedValueException $exception) {
            $lastKnownMachine = Cache::get($staleCacheKey);

            if (is_array($lastKnownMachine)) {
                return $lastKnownMachine;
            }

            throw $exception;
        }
    }

    /**
     * @throws ConnectionException
     */
    private function fetchRows(): array
    {
        $apiUrl = $this->inventoryApiUrl();

        $cacheKey = 'vending.inventory.'.hash('sha256', $apiUrl);
        $staleCacheKey = $cacheKey.'.last-known-good';

        try {
            return Cache::flexible($cacheKey, [self::CACHE_FRESH_SECONDS, self::CACHE_STALE_SECONDS], function () use ($apiUrl, $staleCacheKey): array {
                $response = Http::acceptJson()
                    ->timeout(self::API_TIMEOUT_SECONDS)
                    ->get($apiUrl);

                Log::info('Inventory API response', [
                    'host' => parse_url($apiUrl, PHP_URL_HOST),
                    'path' => parse_url($apiUrl, PHP_URL_PATH),
                    'status' => $response->status(),
                ]);

                $payload = $response->throw()->json();
                $rows = $this->extractInventoryRows($payload);

        if ($rows !== []) {
                    Cache::put($staleCacheKey, $rows, now()->addHours(self::STALE_FALLBACK_HOURS));
                    Cache::put($staleCacheKey.'.synced_at', now('Asia/Jakarta')->format('d/m/Y H:i').' WIB', now()->addHours(self::STALE_FALLBACK_HOURS));

                    return $rows;
                }

                $lastKnownRows = Cache::get($staleCacheKey);
                if (is_array($lastKnownRows) && $lastKnownRows !== []) {
                    Log::warning('Inventory API returned empty data; using last-known-good cache', [
                        'machine_id' => self::MACHINE_ID,
                        'cached_count' => count($lastKnownRows),
                    ]);

                    return $lastKnownRows;
                }

                return [];
            });
        } catch (ConnectionException|RequestException|RuntimeException|UnexpectedValueException $exception) {
            $lastKnownRows = Cache::get($staleCacheKey);

            if (is_array($lastKnownRows) && $lastKnownRows !== []) {
                Log::warning('Inventory API error; using last-known-good cache', [
                    'machine_id' => self::MACHINE_ID,
                    'host' => parse_url($apiUrl, PHP_URL_HOST),
                    'path' => parse_url($apiUrl, PHP_URL_PATH),
                    'cached_count' => count($lastKnownRows),
                    'reason' => $exception->getMessage(),
                ]);

                return $lastKnownRows;
            }

            Log::error('Inventory API error without cache fallback', [
                'machine_id' => self::MACHINE_ID,
                'host' => parse_url($apiUrl, PHP_URL_HOST),
                'path' => parse_url($apiUrl, PHP_URL_PATH),
                'reason' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function extractInventoryRows(mixed $payload): array
    {
        if (! is_array($payload)) {
            throw new UnexpectedValueException('Respons API inventory harus berbentuk JSON object atau array.');
        }

        $candidates = [
            data_get($payload, 'data.inventory'),
            data_get($payload, 'data.slots'),
            data_get($payload, 'data.items'),
            data_get($payload, 'inventory'),
            data_get($payload, 'slots'),
            data_get($payload, 'items'),
            data_get($payload, 'data'),
            $payload,
        ];

        foreach ($candidates as $candidate) {
            if (! is_array($candidate) || ! array_is_list($candidate)) {
                continue;
            }

            foreach ($candidate as $row) {
                if (! is_array($row)) {
                    throw new UnexpectedValueException('Setiap item inventory dari API harus berbentuk object JSON.');
                }
            }

            return $candidate;
        }

        throw new UnexpectedValueException('Respons API inventory tidak memuat daftar slot/produk berbentuk array.');
    }

    private function inventoryApiUrl(): string
    {
        $apiUrl = config('app.api_vending_url');

        if (! is_string($apiUrl) || trim($apiUrl) === '') {
            throw new RuntimeException('API_VENDING_URL belum diatur pada file .env.');
        }

        $apiUrl = rtrim($apiUrl, '/');

        return str_ends_with($apiUrl, '/api/v1')
            ? $apiUrl.'/inventory'
            : $apiUrl;
    }

    private function machinesApiUrl(): string
    {
        $inventoryApiUrl = $this->inventoryApiUrl();

        if (! str_ends_with($inventoryApiUrl, '/inventory')) {
            throw new RuntimeException('API_VENDING_URL harus menunjuk ke base API atau endpoint inventory.');
        }

        return substr($inventoryApiUrl, 0, -strlen('/inventory')).'/machines';
    }

    /**
     * @return array{id: int, name: string, location: string, status: MachineStatus}
     */
    private function machineDetailsFromPayload(mixed $payload): array
    {
        if (! is_array($payload)) {
            throw new UnexpectedValueException('Respons API machines harus berbentuk object JSON.');
        }

        $rows = data_get($payload, 'data.machines')
            ?? data_get($payload, 'data.machine')
            ?? data_get($payload, 'machines')
            ?? data_get($payload, 'data')
            ?? $payload;

        if (! is_array($rows)) {
            throw new UnexpectedValueException('Respons API machines harus memuat data berbentuk array atau object.');
        }

        if (array_key_exists('id', $rows)) {
            $rows = [$rows];
        }

        foreach ($rows as $row) {
            if (! is_array($row) || ! is_numeric($row['id'] ?? null) || (int) $row['id'] !== self::MACHINE_ID) {
                continue;
            }

            $name = $row['name'] ?? null;
            $location = $row['location'] ?? null;
            $status = $row['status'] ?? null;

            if (! is_string($name) || trim($name) === ''
                || ! is_string($location) || trim($location) === ''
                || ! is_string($status) || trim($status) === '') {
                throw new UnexpectedValueException('Data mesin ID 6 harus memiliki name, location, dan status.');
            }

            return [
                'id' => self::MACHINE_ID,
                'machine_code' => is_string($row['machine_code'] ?? null) && trim($row['machine_code']) !== ''
                    ? trim($row['machine_code'])
                    : null,
                'name' => $name,
                'location' => $location,
                'status' => MachineStatus::fromApiStatus($status),
            ];
        }

        throw new UnexpectedValueException('Data mesin ID 6 tidak ditemukan pada respons API machines.');
    }

    private function normalizeInventory(array $rows): array
    {
        return collect($rows)
            ->filter(fn (array $row): bool => $this->belongsToMachine($row))
            ->map(fn (array $row): array => array_merge($row, [
                'slot_code' => $row['slot']['slot_code'] ?? $row['slot_code'] ?? null,
                'maximum_stock' => $row['slot']['capacity'] ?? $row['maximum_stock'] ?? $row['capacity'] ?? 0,
                'quantity' => $row['available_qty'] ?? $row['current_qty'] ?? $row['quantity'] ?? 0,
                'minimum_stock' => $row['minimum_stock'] ?? 0,
            ]))
            ->values()
            ->all();
    }

    private function machineStatusFromRows(array $rows): MachineStatus
    {
        $machineRows = array_filter($rows, fn (array $row): bool => $this->belongsToMachine($row));

        if ($machineRows === []) {
            return MachineStatus::Offline;
        }

        foreach ($machineRows as $row) {
            if (! $this->isMachineOnline($row)) {
                return MachineStatus::Offline;
            }
        }

        return MachineStatus::Online;
    }

    private function isMachineOnline(array $row): bool
    {
        if (! $this->belongsToMachine($row)) {
            return false;
        }

        $machine = is_array($row['machine'] ?? null) ? $row['machine'] : [];
        $status = $machine['status'] ?? $row['machine_status'] ?? $row['status'] ?? null;

        if ($status === null) {
            return true;
        }

        return MachineStatus::fromApiStatus(is_string($status) ? $status : null) === MachineStatus::Online;
    }

    private function belongsToMachine(array $row): bool
    {
        $machine = is_array($row['machine'] ?? null) ? $row['machine'] : [];
        $machineId = $machine['id'] ?? $row['machine_id'] ?? 0;

        return (int) $machineId === self::MACHINE_ID;
    }
}
