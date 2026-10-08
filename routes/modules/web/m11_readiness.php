<?php

use App\Http\Controllers\ReadinessController;
use Illuminate\Support\Facades\Route;

/*
 * جاهزية التشغيل (M11+) — /settings/readiness بثلاثة عروض (?tab=checklist|preflight|map)، لوحة التصميم ص 79–81.
 * POST /settings/readiness/{step} (settings.readiness) القائم في routes/web.php لمهام الإطلاق اليدوية يبقى كما هو؛
 * لذلك مسارات الفحص تحت /settings/preflight-runs حتى لا يلتقطها {step}.
 */
Route::get('/settings/readiness', [ReadinessController::class, 'index'])
    ->middleware('module:M11')->name('settings.readiness.index');

Route::post('/settings/preflight-runs', [ReadinessController::class, 'run'])
    ->middleware('module:M11')->name('settings.readiness.preflight.run');

Route::post('/settings/preflight-runs/{run}/acknowledge', [ReadinessController::class, 'acknowledge'])
    ->whereNumber('run')->middleware('module:M11')->name('settings.readiness.preflight.acknowledge');
