<?php

use App\Http\Controllers\M05\DiscountController;
use App\Http\Controllers\M05\FeeScheduleController;
use App\Http\Controllers\M05\SeatActionController;
use Illuminate\Support\Facades\Route;

/*
 * M05 المقاعد والرسوم — لوحة التصميم ص 24–27. الشاشات نفسها على seats.index (?tab=).
 * كل إجراء: نطاق المؤسسة والفروع + m05.record (أو m05.finance.manage للاعتماد المالي) داخل المتحكم.
 */
Route::middleware('module:M05')->prefix('seats')->name('seats.')->group(function () {
    // S01 مصفوفة المقاعد
    Route::patch('/matrix', [SeatActionController::class, 'updateMatrix'])->name('matrix.update');
    Route::patch('/matrix/{capacity}/availability', [SeatActionController::class, 'updateAvailability'])->whereNumber('capacity')->name('matrix.availability');
    Route::get('/export', [SeatActionController::class, 'export'])->name('export');

    // S02 حجوزات المقاعد
    Route::post('/holds', [SeatActionController::class, 'storeHold'])->name('holds.store');
    Route::post('/holds/{hold}/extend', [SeatActionController::class, 'extendHold'])->whereNumber('hold')->name('holds.extend');
    Route::post('/holds/{hold}/release', [SeatActionController::class, 'releaseHold'])->whereNumber('hold')->name('holds.release');
    Route::post('/holds/{hold}/convert', [SeatActionController::class, 'convertHold'])->whereNumber('hold')->name('holds.convert');

    // S03 دليل الرسوم
    Route::post('/fee-schedules', [FeeScheduleController::class, 'store'])->name('fee_schedules.store');
    Route::post('/fee-schedules/{schedule}/copy', [FeeScheduleController::class, 'copy'])->whereNumber('schedule')->name('fee_schedules.copy');
    Route::post('/fee-schedules/{schedule}/approve', [FeeScheduleController::class, 'approve'])->whereNumber('schedule')->name('fee_schedules.approve');
    Route::post('/fee-schedules/{schedule}/publish', [FeeScheduleController::class, 'publish'])->whereNumber('schedule')->name('fee_schedules.publish');
    Route::post('/fee-schedules/{schedule}/items', [FeeScheduleController::class, 'storeItem'])->whereNumber('schedule')->name('fee_schedules.items.store');
    Route::patch('/fee-schedules/{schedule}/items/{item}', [FeeScheduleController::class, 'updateItem'])->whereNumber(['schedule', 'item'])->name('fee_schedules.items.update');
    Route::delete('/fee-schedules/{schedule}/items/{item}', [FeeScheduleController::class, 'destroyItem'])->whereNumber(['schedule', 'item'])->name('fee_schedules.items.destroy');
    Route::put('/fee-schedules/{schedule}/items/{item}/amounts', [FeeScheduleController::class, 'saveAmounts'])->whereNumber(['schedule', 'item'])->name('fee_schedules.items.amounts');

    // S04 الخصومات والمنح
    Route::post('/discounts', [DiscountController::class, 'store'])->name('discounts.store');
    Route::patch('/discounts/{rule}', [DiscountController::class, 'update'])->whereNumber('rule')->name('discounts.update');
    Route::post('/discounts/{rule}/approve', [DiscountController::class, 'approve'])->whereNumber('rule')->name('discounts.approve');
    Route::post('/discounts/{rule}/version', [DiscountController::class, 'version'])->whereNumber('rule')->name('discounts.version');
    Route::post('/discounts/entitlements', [DiscountController::class, 'link'])->name('discounts.link');
    Route::post('/discounts/entitlements/{entitlement}/resolve', [DiscountController::class, 'resolve'])->whereNumber('entitlement')->name('discounts.resolve');
});
