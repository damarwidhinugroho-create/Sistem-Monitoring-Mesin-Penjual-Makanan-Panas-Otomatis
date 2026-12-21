<?php

namespace App\Http\Controllers;

use App\Enums\MachineStatus;
use App\Models\Alert;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Schema;

class AlertController extends Controller
{
    public function __invoke(ApiController $api): View
    {
        Alert::syncFromSystem($api);

        $alerts = [];

        try {
            if (Schema::hasTable('alerts')) {
                $alerts = Alert::query()
                    ->orderByRaw("CASE WHEN status = 'unresolved' THEN 0 ELSE 1 END")
                    ->orderByDesc('triggered_at')
                    ->orderByDesc('id')
                    ->get()
                    ->map(fn (Alert $alert): array => $alert->toFrontendArray())
                    ->all();
            }
        } catch (\Throwable) {
            $alerts = [];
        }

        try {
            $machineStatus = $api->getMachineStatus();
        } catch (\Throwable) {
            $machineStatus = MachineStatus::Offline;
        }

        return view('pages.riwayat_alert', [
            'alerts' => $alerts,
            'machineStatus' => $machineStatus,
        ]);
    }
}
