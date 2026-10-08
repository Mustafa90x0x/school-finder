<?php

use App\Http\Controllers\Api\V1\M01M02\LeadCallController;
use Illuminate\Support\Facades\Route;

/* m01m02 — مكالمات الفرصة (لوحة التصميم ص 7–8). */
Route::prefix('leads')->name('leads.')->middleware('api.module:M02')->group(function () {
    Route::get('{id}/calls', [LeadCallController::class, 'index'])->whereNumber('id')->name('calls.index');
    Route::post('{id}/calls', [LeadCallController::class, 'store'])->whereNumber('id')->name('calls.store');
});
