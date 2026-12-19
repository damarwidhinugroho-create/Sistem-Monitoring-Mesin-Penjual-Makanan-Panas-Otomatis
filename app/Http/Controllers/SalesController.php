<?php

namespace App\Http\Controllers;

use App\Enums\SalesPeriod;
use App\Http\Requests\SalesPeriodRequest;
use App\Models\Sale;
use Illuminate\Contracts\View\View;

class SalesController extends Controller
{
    public function __invoke(SalesPeriodRequest $request, ApiController $api): View
    {
        $period = SalesPeriod::from($request->validated('period'));
        $orderCode = $request->validated('order_code');
        $salesPeriods = Sale::fetchSalesDataForPeriods(
            SalesPeriod::salesCases(),
            is_string($orderCode) ? $orderCode : null
        );

        return view('pages.monitoring_penjualan', [
            'machineStatus' => $api->getMachineStatus(),
            'sales' => $salesPeriods[$period->value],
            'salesPeriods' => $salesPeriods,
        ]);
    }
}
