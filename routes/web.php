<?php

use App\Http\Controllers\AlertController;
use App\Http\Controllers\AlertNotificationController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\MachineController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SalesController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login');

Route::middleware(['guest:operator', 'operator.session'])->group(function (): void {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->name('login.store');
});

Route::middleware(['auth:operator', 'operator.session'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/temperature', [DashboardController::class, 'temperature'])->name('dashboard.temperature');
    Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory');
    Route::patch('/inventory/slots/{slot}', [InventoryController::class, 'update'])
        ->where('slot', '[A-Za-z][A-Za-z0-9]{1,5}')
        ->name('inventory.slots.update');
    Route::get('/sales', SalesController::class)->name('sales');
    Route::get('/machine', MachineController::class)->name('machine');
    Route::get('/alerts', AlertController::class)->name('alerts');
    Route::get('/alerts/notifications', AlertNotificationController::class)->name('alerts.notifications');
    Route::get('/reports', ReportController::class)->name('reports');
});
