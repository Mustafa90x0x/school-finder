<?php

use App\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

/*
 * M08 — التقارير والتحليلات (لوحة التصميم ص 45–52): التنزيل والتقارير المحفوظة.
 * شاشة التقارير نفسها على المسار القائم reports.index (?tab=…).
 */
Route::middleware('module:M08')->group(function () {
    Route::get('/reports/export', [ReportController::class, 'export'])->name('reports.export');
    Route::post('/reports/saved', [ReportController::class, 'storeSaved'])->name('reports.saved.store');
    Route::get('/reports/saved/{savedReport}', [ReportController::class, 'openSaved'])->whereNumber('savedReport')->name('reports.saved.open');
    Route::get('/reports/saved/{savedReport}/export', [ReportController::class, 'exportSaved'])->whereNumber('savedReport')->name('reports.saved.export');
    Route::patch('/reports/saved/{savedReport}', [ReportController::class, 'updateSaved'])->whereNumber('savedReport')->name('reports.saved.update');
    Route::delete('/reports/saved/{savedReport}', [ReportController::class, 'destroySaved'])->whereNumber('savedReport')->name('reports.saved.destroy');
});
