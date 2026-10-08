<?php

use App\Http\Controllers\Api\V1\CommsInsightController;
use App\Http\Controllers\Api\V1\ReadinessController;
use Illuminate\Support\Facades\Route;

/*
 * M12 — إضافات التواصل (ص 76–78) وجاهزية التشغيل (ص 79–81). داخل مجموعة api.token؛ الأسماء ببادئة api.v1.
 * مسارات ثابتة لا تتقاطع مع communications/templates/{id} و deliveries/{id} (whereNumber هناك).
 */
Route::prefix('communications')->name('communications.')->middleware('api.module:M12')->group(function () {
    Route::get('deliveries/summary', [CommsInsightController::class, 'summary'])->name('deliveries.summary');
    Route::get('templates/{id}/preview', [CommsInsightController::class, 'preview'])->whereNumber('id')->name('templates.preview');
    Route::get('providers', [CommsInsightController::class, 'providers'])->name('providers');
});

Route::prefix('readiness')->name('readiness.')->middleware('api.module:M11')->group(function () {
    Route::get('/', [ReadinessController::class, 'index'])->name('index');
    Route::get('map', [ReadinessController::class, 'map'])->name('map');
    Route::get('preflight', [ReadinessController::class, 'latest'])->name('preflight.show');
    Route::post('preflight', [ReadinessController::class, 'run'])->name('preflight.run');
    Route::post('preflight/{id}/acknowledge', [ReadinessController::class, 'acknowledge'])->whereNumber('id')->name('preflight.acknowledge');
});
