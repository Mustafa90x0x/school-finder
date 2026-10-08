<?php

use App\Http\Controllers\Api\V1\ReportScreenController;
use Illuminate\Support\Facades\Route;

/*
 * M08 — شاشات لوحة التصميم (ص 45–51) والتقارير المحفوظة (ص 52). إضافة على /reports القائم.
 */
Route::prefix('reports')->name('reports.')->middleware('api.module:M08')->group(function () {
    Route::get('screens/{screen}', [ReportScreenController::class, 'show'])->whereAlpha('screen')->name('screens.show');
    Route::get('saved', [ReportScreenController::class, 'index'])->name('saved.index');
    Route::post('saved', [ReportScreenController::class, 'store'])->name('saved.store');
    Route::get('saved/{id}', [ReportScreenController::class, 'showSaved'])->whereNumber('id')->name('saved.show');
    Route::patch('saved/{id}', [ReportScreenController::class, 'update'])->whereNumber('id')->name('saved.update');
    Route::delete('saved/{id}', [ReportScreenController::class, 'destroy'])->whereNumber('id')->name('saved.destroy');
});
