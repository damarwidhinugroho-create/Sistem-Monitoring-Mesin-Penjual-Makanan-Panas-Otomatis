<?php

namespace App\Models;

use App\Enums\MachineStatus;
use App\Http\Controllers\ApiController;
use App\Http\Controllers\SalesController;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Alert extends Model
{
    public const TYPE_TEMPERATURE_LOW = 'temperature_low';
    public const TYPE_LOW_STOCK = 'low_stock';
    public const TYPE_OUT_OF_STOCK = 'out_of_stock';
    public const TYPE_FOOD_HOLDING = 'food_holding';
    public const TYPE_MACHINE_OFFLINE = 'machine_offline';
    public const TYPE_SENSOR_OFFLINE = 'sensor_offline';

    public const PRIORITY_WARNING = 'warning';
    public const PRIORITY_CRITICAL = 'critical';

    public const STATUS_UNRESOLVED = 'unresolved';
    public const STATUS_RESOLVED = 'resolved';

    private const TEMPERATURE_THRESHOLD = 60.0;
    private const LOW_STOCK_THRESHOLD = 3;
    private const HOLDING_WARNING_MINUTES = 360;
    private const DEFAULT_SHELF_LIFE_HOURS = 12;

    protected $fillable = [
        'machine_id',
        'slot_id',
        'slot_code',
        'type',
        'priority',
        'status',
        'detail',
        'fingerprint',
        'triggered_at',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'machine_id' => 'integer',
            'triggered_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * @return array{critical: int, warning: int}
     */
    public static function sidebarCounts(): array
    {
        try {
            if (! Schema::hasTable('alerts')) {
                return ['critical' => 0, 'warning' => 0];
            }

            $critical = self::query()
                ->where('status', self::STATUS_UNRESOLVED)
                ->where('priority', self::PRIORITY_CRITICAL)
                ->count();
            $warning = self::query()
                ->where('status', self::STATUS_UNRESOLVED)
                ->where('priority', self::PRIORITY_WARNING)
                ->count();

            return [
                'critical' => $critical,
                'warning' => $warning,
            ];
        } catch (\Throwable) {
            return ['critical' => 0, 'warning' => 0];
        }
    }

    public static function syncFromSystem(ApiController $api): void
    {
        try {
            if (! Schema::hasTable('alerts')) {
                return;
            }
        } catch (\Throwable) {
            return;
        }

        $nowWib = now('Asia/Jakarta');
        $machineId = ApiController::MACHINE_ID;
        $activeConditions = [];

        // 1. Sensor suhu & suhu rendah
        try {
            $latestTemp = TemperatureLog::query()->latest('recorded_at')->first();
            $sensorStaleCutoff = now('UTC')->subMinutes(TemperatureLog::STALE_AFTER_MINUTES);

            if ($latestTemp === null || $latestTemp->recorded_at === null || $latestTemp->recorded_at->lte($sensorStaleCutoff)) {
                $fingerprint = "machine:{$machineId}:sensor_offline";
                $activeConditions[$fingerprint] = [
                    'machine_id' => $machineId,
                    'slot_id' => null,
                    'slot_code' => null,
                    'type' => self::TYPE_SENSOR_OFFLINE,
                    'priority' => self::PRIORITY_CRITICAL,
                    'detail' => 'Sensor suhu tidak mengirim data selama >= '.TemperatureLog::STALE_AFTER_MINUTES.' menit.',
                ];
            } elseif ((float) $latestTemp->temperature < self::TEMPERATURE_THRESHOLD) {
                $fingerprint = "machine:{$machineId}:temperature_low";
                $tempFormatted = number_format((float) $latestTemp->temperature, 1, ',', '.');
                $thresholdFormatted = number_format(self::TEMPERATURE_THRESHOLD, 1, ',', '.');
                $activeConditions[$fingerprint] = [
                    'machine_id' => $machineId,
                    'slot_id' => null,
                    'slot_code' => null,
                    'type' => self::TYPE_TEMPERATURE_LOW,
                    'priority' => self::PRIORITY_CRITICAL,
                    'detail' => "Suhu kabinet turun ke {$tempFormatted}°C (batas {$thresholdFormatted}°C).",
                ];
            }
        } catch (\Throwable) {
            // Skip evaluasi suhu bila gagal agar /alerts tetap aman.
        }

        // 2. Status mesin & stok slot
        $inventoryRows = [];
        try {
            $machineData = $api->getMachineData();
            $machineStatus = $machineData['machineStatus'] ?? null;
            $inventoryRows = is_array($machineData['inventory'] ?? null) ? $machineData['inventory'] : [];

            if ($machineStatus === MachineStatus::Offline) {
                $fingerprint = "machine:{$machineId}:machine_offline";
                $activeConditions[$fingerprint] = [
                    'machine_id' => $machineId,
                    'slot_id' => null,
                    'slot_code' => null,
                    'type' => self::TYPE_MACHINE_OFFLINE,
                    'priority' => self::PRIORITY_CRITICAL,
                    'detail' => 'Mesin vending dalam kondisi offline.',
                ];
            }
        } catch (\Throwable) {
            $inventoryRows = [];
        }

        $productNamesByNormalizedSlot = [];
        try {
            $effectiveStocks = SalesController::effectiveStockMap($inventoryRows);

            foreach ($inventoryRows as $row) {
                $slotCode = trim((string) ($row['slot_code'] ?? ''));
                if ($slotCode === '') {
                    continue;
                }

                $normalized = SalesController::normalizeSlotCode($slotCode);
                $productName = is_string($row['product']['name'] ?? null) && trim($row['product']['name']) !== ''
                    ? trim($row['product']['name'])
                    : 'Produk Slot '.$slotCode;
                $productNamesByNormalizedSlot[$normalized] = $productName;

                $stock = $effectiveStocks[$normalized] ?? max(0, (int) ($row['quantity'] ?? 0));

                if ($stock === 0) {
                    $fingerprint = "machine:{$machineId}:slot:{$normalized}:out_of_stock";
                    $activeConditions[$fingerprint] = [
                        'machine_id' => $machineId,
                        'slot_id' => $slotCode,
                        'slot_code' => $slotCode,
                        'type' => self::TYPE_OUT_OF_STOCK,
                        'priority' => self::PRIORITY_CRITICAL,
                        'detail' => "{$productName} di slot {$slotCode} habis (0 porsi).",
                    ];
                } elseif ($stock > 0 && $stock < self::LOW_STOCK_THRESHOLD) {
                    $fingerprint = "machine:{$machineId}:slot:{$normalized}:low_stock";
                    $activeConditions[$fingerprint] = [
                        'machine_id' => $machineId,
                        'slot_id' => $slotCode,
                        'slot_code' => $slotCode,
                        'type' => self::TYPE_LOW_STOCK,
                        'priority' => self::PRIORITY_WARNING,
                        'detail' => "{$productName} di slot {$slotCode} tersisa {$stock} porsi.",
                    ];
                }
            }
        } catch (\Throwable) {
            // Skip evaluasi stok bila gagal.
        }

        // 3. Masa simpan makanan (maks 12 jam)
        try {
            $shelfLifeMap = [];
            if (Schema::hasTable('shelf_lives')) {
                foreach (ShelfLife::query()->get() as $record) {
                    $key = SalesController::normalizeSlotCode($record->slot_code);
                    if ($key !== '') {
                        $shelfLifeMap[$key] = [
                            'slot_code' => $record->slot_code,
                            'product_name' => $record->product_name,
                            'raw_restocked_at' => $record->getRawOriginal('last_restocked_at'),
                            'shelf_life_hours' => (int) ($record->shelf_life_hours ?: self::DEFAULT_SHELF_LIFE_HOURS),
                        ];
                    }
                }
            }

            if (Schema::hasTable('restock_logs')) {
                $logs = RestockLog::query()
                    ->orderByDesc('restocked_at')
                    ->orderByDesc('id')
                    ->get(['slot_code', 'product_name', 'restocked_at']);

                foreach ($logs as $log) {
                    $key = SalesController::normalizeSlotCode($log->slot_code);
                    if ($key !== '' && ! isset($shelfLifeMap[$key])) {
                        $shelfLifeMap[$key] = [
                            'slot_code' => $log->slot_code,
                            'product_name' => $log->product_name,
                            'raw_restocked_at' => $log->getRawOriginal('restocked_at'),
                            'shelf_life_hours' => self::DEFAULT_SHELF_LIFE_HOURS,
                        ];
                    }
                }
            }

            foreach ($shelfLifeMap as $normalized => $info) {
                $rawRestockedAt = $info['raw_restocked_at'] ?? null;
                if (! $rawRestockedAt) {
                    continue;
                }

                $lastRestockedAt = Carbon::parse((string) $rawRestockedAt, 'Asia/Jakarta');
                $elapsedMinutes = max(0, intdiv($nowWib->getTimestamp() - $lastRestockedAt->getTimestamp(), 60));
                $remainingMinutes = ($info['shelf_life_hours'] * 60) - $elapsedMinutes;

                if ($remainingMinutes > self::HOLDING_WARNING_MINUTES) {
                    continue;
                }

                $slotCode = $info['slot_code'];
                $productName = $productNamesByNormalizedSlot[$normalized] ?? $info['product_name'] ?? ('Produk Slot '.$slotCode);
                $absMinutes = abs($remainingMinutes);
                $hours = intdiv($absMinutes, 60);
                $minutes = $absMinutes % 60;
                $remainingLabel = ($remainingMinutes < 0 ? '-' : '')."{$hours}j {$minutes}m";
                $fingerprint = "machine:{$machineId}:slot:{$normalized}:food_holding";

                if ($remainingMinutes < 0) {
                    $activeConditions[$fingerprint] = [
                        'machine_id' => $machineId,
                        'slot_id' => $slotCode,
                        'slot_code' => $slotCode,
                        'type' => self::TYPE_FOOD_HOLDING,
                        'priority' => self::PRIORITY_CRITICAL,
                        'detail' => "{$productName} di slot {$slotCode} melewati batas masa simpan ({$remainingLabel}).",
                    ];
                } else {
                    $activeConditions[$fingerprint] = [
                        'machine_id' => $machineId,
                        'slot_id' => $slotCode,
                        'slot_code' => $slotCode,
                        'type' => self::TYPE_FOOD_HOLDING,
                        'priority' => self::PRIORITY_WARNING,
                        'detail' => "{$productName} di slot {$slotCode} perlu diganti (sisa {$remainingLabel}).",
                    ];
                }
            }
        } catch (\Throwable) {
            // Skip evaluasi masa simpan bila gagal.
        }

        // 4. Simpan/perbarui alert aktif & auto-resolve kondisi yang sudah normal
        try {
            $activeFingerprints = array_keys($activeConditions);

            foreach ($activeConditions as $fingerprint => $data) {
                $existing = self::query()->where('fingerprint', $fingerprint)->first();

                if ($existing === null) {
                    self::query()->create(array_merge($data, [
                        'fingerprint' => $fingerprint,
                        'status' => self::STATUS_UNRESOLVED,
                        'triggered_at' => $nowWib,
                        'resolved_at' => null,
                    ]));
                } elseif ($existing->status === self::STATUS_UNRESOLVED) {
                    $existing->update([
                        'type' => $data['type'],
                        'priority' => $data['priority'],
                        'detail' => $data['detail'],
                    ]);
                } else {
                    // Kondisi muncul kembali setelah sebelumnya resolved
                    $existing->update([
                        'type' => $data['type'],
                        'priority' => $data['priority'],
                        'detail' => $data['detail'],
                        'status' => self::STATUS_UNRESOLVED,
                        'triggered_at' => $nowWib,
                        'resolved_at' => null,
                    ]);
                }
            }

            $toResolveQuery = self::query()
                ->where('machine_id', $machineId)
                ->where('status', self::STATUS_UNRESOLVED);

            if ($activeFingerprints !== []) {
                $toResolveQuery->whereNotIn('fingerprint', $activeFingerprints);
            }

            $toResolveQuery->update([
                'status' => self::STATUS_RESOLVED,
                'resolved_at' => $nowWib,
            ]);
        } catch (\Throwable) {
            // Hindari error 500 pada /alerts bila DB sementara terkunci.
        }
    }

    public function toFrontendArray(): array
    {
        $typeLabel = match ($this->type) {
            self::TYPE_TEMPERATURE_LOW => 'Temperature Warning',
            self::TYPE_LOW_STOCK => 'Low Stock',
            self::TYPE_OUT_OF_STOCK => 'Out of Stock',
            self::TYPE_FOOD_HOLDING => 'Food Holding Time',
            self::TYPE_MACHINE_OFFLINE => 'Machine Offline',
            self::TYPE_SENSOR_OFFLINE => 'Sensor Offline',
            default => ucfirst(str_replace('_', ' ', (string) $this->type)),
        };

        $source = match ($this->type) {
            self::TYPE_TEMPERATURE_LOW, self::TYPE_SENSOR_OFFLINE => 'Cabinet Temperature',
            self::TYPE_MACHINE_OFFLINE => 'Vending Machine',
            default => $this->slot_code ? 'Slot '.$this->slot_code : 'Mesin '.$this->machine_id,
        };

        $rawTriggered = $this->getRawOriginal('triggered_at');
        $rawResolved = $this->getRawOriginal('resolved_at');
        $appTimezone = (string) config('app.timezone', 'UTC');

        $occurredAt = $rawTriggered
            ? Carbon::parse((string) $rawTriggered, $appTimezone)->timezone('Asia/Jakarta')->toIso8601String()
            : now('Asia/Jakarta')->toIso8601String();
        $resolvedAt = $rawResolved
            ? Carbon::parse((string) $rawResolved, $appTimezone)->timezone('Asia/Jakarta')->toIso8601String()
            : null;

        return [
            'id' => 'ALT-'.str_pad((string) $this->id, 3, '0', STR_PAD_LEFT),
            'type' => $typeLabel,
            'source' => $source,
            'message' => (string) $this->detail,
            'occurredAt' => $occurredAt,
            'resolvedAt' => $resolvedAt,
            'priority' => $this->priority === self::PRIORITY_CRITICAL ? 'Critical' : 'Warning',
            'status' => $this->status === self::STATUS_RESOLVED ? 'Resolved' : 'Unresolved',
        ];
    }

    public function bannerMessage(?string $machineCode = null): string
    {
        $slotCode = $this->slot_code ?: '—';
        $code = is_string($machineCode) && trim($machineCode) !== ''
            ? trim($machineCode)
            : 'Mesin '.$this->machine_id;

        return match ($this->type) {
            self::TYPE_OUT_OF_STOCK => "(Out of Stock) - Stok habis pada Slot {$slotCode}, segera lakukan restok!",
            self::TYPE_FOOD_HOLDING => "Produk pada Slot {$slotCode} sudah mencapai batas masa simpan makanan, segera melakukan pergantian produk/restok!",
            self::TYPE_MACHINE_OFFLINE => "(Machine Offline) - Mesin {$code} sedang offline, segera hubungi Teknisi!",
            self::TYPE_SENSOR_OFFLINE => "(Sensor Offline) - Sensor suhu tidak mengirim data >= 3 menit, segera hubungi Teknisi!",
            self::TYPE_TEMPERATURE_LOW => "(Temperature Critical) - Suhu di bawah batas threshold (< 60°C), segera periksa kabinet!",
            default => (string) $this->detail,
        };
    }

    /**
     * @return array<int, array{id: int, type: string, message: string, url: string}>
     */
    public static function criticalBannerAlerts(): array
    {
        try {
            if (! Schema::hasTable('alerts')) {
                return [];
            }

            $machineCode = null;
            if (Schema::hasTable('machines')) {
                $machineRecord = DB::table('machines')
                    ->where('id', ApiController::MACHINE_ID)
                    ->first(['machine_code']);
                $machineCode = is_string($machineRecord?->machine_code) && trim($machineRecord->machine_code) !== ''
                    ? trim($machineRecord->machine_code)
                    : null;
            }

            return self::query()
                ->where('status', self::STATUS_UNRESOLVED)
                ->where('priority', self::PRIORITY_CRITICAL)
                ->orderByDesc('triggered_at')
                ->orderByDesc('id')
                ->get()
                ->map(fn (self $alert): array => [
                    'id' => (int) $alert->id,
                    'type' => (string) $alert->type,
                    'message' => $alert->bannerMessage($machineCode),
                    'url' => route('alerts'),
                ])
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }
}
