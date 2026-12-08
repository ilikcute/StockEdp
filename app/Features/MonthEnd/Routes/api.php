<?php

use App\Features\MonthEnd\Http\Controllers\DailyReconciliationController;
use App\Features\MonthEnd\Http\Controllers\MonthEndController;
use App\Features\MonthEnd\Http\Controllers\MonthEndReconciliationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum'])->prefix('month-end')->group(function () {
    Route::get('periods', [MonthEndController::class, 'index']);
    Route::get('summary', [MonthEndController::class, 'summary']);
    Route::get('approaching-alert', [MonthEndController::class, 'approachingAlert']);
    Route::get('periods/{id}/snapshots', [MonthEndController::class, 'snapshots']);
    Route::get('periods/{id}/export', [MonthEndController::class, 'export']);
    Route::get('periods/{id}/reconciliations', [MonthEndReconciliationController::class, 'index']);
    Route::post('periods/{id}/reconcile-pdf', [MonthEndReconciliationController::class, 'store']);
    Route::get('reconciliations/{reconciliationId}', [MonthEndReconciliationController::class, 'show']);
    Route::get('reconciliations/{reconciliationId}/items/{itemId}/trace', [MonthEndReconciliationController::class, 'traceItem']);
    Route::get('reconciliations/{reconciliationId}/export', [MonthEndReconciliationController::class, 'export']);
    Route::post('reconciliations/{reconciliationId}/sync-prices', [MonthEndReconciliationController::class, 'syncPrices']);
    Route::post('periods/close', [MonthEndController::class, 'close']);
    Route::post('periods/{id}/reopen', [MonthEndController::class, 'reopen']);
});

Route::middleware(['auth:sanctum'])->prefix('daily-reconciliations')->group(function () {
    Route::get('provisional-lpp', [DailyReconciliationController::class, 'provisionalLpp']);
    Route::get('provisional-lpp/export', [DailyReconciliationController::class, 'exportProvisionalLpp']);
    Route::get('/', [DailyReconciliationController::class, 'index']);
    Route::post('reconcile-pdf', [DailyReconciliationController::class, 'store']);
    Route::get('{reconciliationId}', [DailyReconciliationController::class, 'show']);
    Route::get('{reconciliationId}/export', [DailyReconciliationController::class, 'export']);
    Route::get('{reconciliationId}/items/{itemId}/trace', [DailyReconciliationController::class, 'traceItem']);
    Route::post('{reconciliationId}/sync-prices', [DailyReconciliationController::class, 'syncPrices']);
});
