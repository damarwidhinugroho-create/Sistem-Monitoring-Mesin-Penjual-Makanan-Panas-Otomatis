<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Models\AlertHistory;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AlertNotificationController extends Controller
{
    public function __invoke(Request $request, ApiController $api): JsonResponse
    {
        $validated = $request->validate([
            'after' => ['sometimes', 'integer', 'min:0'],
            'after_system_at' => ['required_with:after_system_id', 'date'],
            'after_system_id' => ['required_with:after_system_at', 'integer', 'min:0'],
        ]);

        Alert::syncFromSystem($api);

        $latestId = (int) (AlertHistory::max('id') ?? 0);
        $after = isset($validated['after']) ? (int) $validated['after'] : null;
        $alerts = $after === null
            ? collect()
            : AlertHistory::query()
                ->where('id', '>', $after)
                ->orderBy('id')
                ->limit(100)
                ->get();
        $nextId = max($after ?? 0, (int) ($alerts->last()?->id ?? $latestId));
        $afterSystemAt = isset($validated['after_system_at'])
            ? Carbon::parse($validated['after_system_at'])
                ->timezone((string) config('app.timezone', 'UTC'))
                ->format('Y-m-d H:i:s')
            : null;
        $afterSystemId = isset($validated['after_system_id']) ? (int) $validated['after_system_id'] : null;
        $systemAlerts = $afterSystemAt === null || $afterSystemId === null
            ? collect()
            : Alert::query()
                ->where(function ($query) use ($afterSystemAt, $afterSystemId): void {
                    $query->where('triggered_at', '>', $afterSystemAt)
                        ->orWhere(function ($query) use ($afterSystemAt, $afterSystemId): void {
                            $query->where('triggered_at', $afterSystemAt)
                                ->where('id', '>', $afterSystemId);
                        });
                })
                ->orderBy('triggered_at')
                ->orderBy('id')
                ->limit(100)
                ->get();
        $latestSystemAlert = Alert::query()
            ->orderByDesc('triggered_at')
            ->orderByDesc('id')
            ->first();
        $nextSystemAlert = $systemAlerts->count() >= 100
            ? $systemAlerts->last()
            : $latestSystemAlert;
        $latestSystemAt = $latestSystemAlert?->triggered_at?->toIso8601String()
            ?? now((string) config('app.timezone', 'UTC'))->toIso8601String();
        $nextSystemAt = $nextSystemAlert?->triggered_at?->toIso8601String() ?? $latestSystemAt;

        return response()->json([
            'latest_id' => $latestId,
            'next_id' => $nextId,
            'latest_system_id' => (int) ($latestSystemAlert?->getKey() ?? 0),
            'latest_system_at' => $latestSystemAt,
            'next_system_id' => (int) ($nextSystemAlert?->getKey() ?? 0),
            'next_system_at' => $nextSystemAt,
            'alerts' => $alerts->map(fn (AlertHistory $alert): array => [
                'id' => (string) $alert->getKey(),
                'source' => 'temperature',
                'title' => 'Peringatan suhu',
                'type' => 'Suhu rendah',
                'message' => \sprintf(
                    'Suhu %.1f°C di bawah batas %.1f°C pada perangkat %s.',
                    $alert->triggered_temperature,
                    $alert->min_threshold,
                    (string) $alert->getAttribute('device_id'),
                ),
            ])->values(),
            'system_alerts' => $systemAlerts->map(function (Alert $alert): array {
                $frontendAlert = $alert->toFrontendArray();

                return [
                    'id' => $alert->getKey().'-'.$alert->triggered_at->getTimestamp(),
                    'source' => 'system',
                    'title' => $alert->getAttribute('priority') === Alert::PRIORITY_CRITICAL ? 'Peringatan kritis' : 'Peringatan',
                    'type' => $frontendAlert['type'],
                    'message' => $frontendAlert['message'],
                ];
            })->values(),
            'critical_alerts' => Alert::criticalBannerAlerts(),
            'sidebar_counts' => Alert::sidebarCounts(),
        ])->header('Cache-Control', 'no-store, private');
    }
}
