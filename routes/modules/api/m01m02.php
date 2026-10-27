<?php

use App\Http\Controllers\Api\V1\M01M02\LeadCallController;
use App\Http\Controllers\Api\V1\M01M02\LeadMessagingController;
use Illuminate\Support\Facades\Route;

/* m01m02 — مكالمات الفرصة (لوحة التصميم ص 7–8). */
Route::prefix('leads')->name('leads.')->middleware('api.module:M02')->group(function () {
    Route::get('{id}/calls', [LeadCallController::class, 'index'])->whereNumber('id')->name('calls.index');
    Route::post('{id}/calls', [LeadCallController::class, 'store'])->whereNumber('id')->name('calls.store');
});

/* تطبيق الهاتف — القوالب المعتمدة من محادثة العميل، والتذكير بالموعد. */
Route::prefix('leads')->name('leads.')->middleware('api.module:M02')->group(function () {
    Route::get('{id}/templates', [LeadMessagingController::class, 'templates'])->whereNumber('id')->name('templates.index');
    Route::post('{id}/templates/{template}/send', [LeadMessagingController::class, 'send'])
        ->whereNumber(['id', 'template'])->name('templates.send');
});

Route::prefix('visits')->name('visits.')->middleware('api.module:M03')->group(function () {
    Route::post('{id}/remind', [LeadMessagingController::class, 'remind'])->whereNumber('id')->name('remind');
});
