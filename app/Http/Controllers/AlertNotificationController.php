<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Models\AlertHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AlertNotificationController extends Controller
{
    public function __invoke(Request $request, ApiController $api): JsonResponse
    {
        $validated = $request->validate([
            'after' => ['sometimes', 'integer', 'min:0'],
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

        return response()->json([
            'latest_id' => $latestId,
            'next_id' => $nextId,
            'alerts' => $alerts->map(fn (AlertHistory $alert): array => [
                'id' => (string) $alert->getKey(),
                'source' => 'temperature',
                'title' => 'Peringatan suhu',
                'type' => 'Suhu rendah',
                'message' => sprintf(
                    'Suhu %.1f°C di bawah batas %.1f°C pada perangkat %s.',
                    $alert->triggered_temperature,
                    $alert->min_threshold,
                    $alert->device_id,
                ),
            ])->values(),
            'critical_alerts' => Alert::criticalBannerAlerts(),
            'sidebar_counts' => Alert::sidebarCounts(),
        ])->header('Cache-Control', 'no-store, private');
    }
}
