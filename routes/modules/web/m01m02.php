<?php

use App\Http\Controllers\M01M02\LeadFileController;
use Illuminate\Support\Facades\Route;

/*
 * m01m02 — الرئيسية والعملاء المحتملون (لوحة التصميم ص 1–5، 7–11، 68–70).
 * مسارات كتابة فقط (POST/PATCH) فلا يحجبها مسار GET leads/{opportunity} القائم.
 */
Route::middleware('module:M02')->group(function () {
    Route::post('/leads/{opportunity}/calls', [LeadFileController::class, 'storeCall'])->name('leads.calls.store');
    Route::patch('/leads/{opportunity}/profile/{section}', [LeadFileController::class, 'updateSection'])
        ->whereIn('section', LeadFileController::SECTIONS)->name('leads.profile.update');
});
