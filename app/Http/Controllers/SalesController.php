<?php

namespace App\Http\Controllers;

use App\Enums\SalesPeriod;
use App\Http\Requests\SalesPeriodRequest;
use Illuminate\Contracts\View\View;

class SalesController extends Controller
{
    public function __invoke(SalesPeriodRequest $request, ApiController $api): View
    {
        $period = SalesPeriod::from($request->validated('period'));

        return view('pages.monitoring_penjualan', [
            'machineStatus' => $api->getMachineStatus(),
            'sales' => [
                'period' => $period,
                'transactions' => [],
                'product_performance' => [],
            ],
        ]);
    }
}
