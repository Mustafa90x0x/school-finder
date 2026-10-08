<?php

use App\Http\Controllers\Api\V1\M05\DiscountController;
use App\Http\Controllers\Api\V1\M05\FeeScheduleController;
use App\Http\Controllers\Api\V1\M05\SeatHoldController;
use Illuminate\Support\Facades\Route;

/*
 * M05 — لوحة التصميم ص 24–27 عبر /api/v1 (داخل api.token). القراءة بصلاحية الشاشة؛
 * الكتابة m05.record، والاعتماد المالي m05.finance.manage داخل المتحكم.
 */
Route::prefix('seats')->name('seats.')->middleware('api.module:M05')->group(function () {
    Route::get('matrix', [SeatHoldController::class, 'matrix'])->name('matrix');
    Route::patch('matrix', [SeatHoldController::class, 'updateMatrix'])->name('matrix.update');

    Route::get('holds', [SeatHoldController::class, 'index'])->name('holds.index');
    Route::post('holds', [SeatHoldController::class, 'store'])->name('holds.store');
    Route::post('holds/{id}/extend', [SeatHoldController::class, 'extend'])->whereNumber('id')->name('holds.extend');
    Route::post('holds/{id}/release', [SeatHoldController::class, 'release'])->whereNumber('id')->name('holds.release');
    Route::post('holds/{id}/convert', [SeatHoldController::class, 'convert'])->whereNumber('id')->name('holds.convert');

    Route::get('fee-schedules', [FeeScheduleController::class, 'index'])->name('fee_schedules.index');
    Route::post('fee-schedules', [FeeScheduleController::class, 'store'])->name('fee_schedules.store');
    Route::get('fee-schedules/{id}', [FeeScheduleController::class, 'show'])->whereNumber('id')->name('fee_schedules.show');
    Route::post('fee-schedules/{id}/copy', [FeeScheduleController::class, 'copy'])->whereNumber('id')->name('fee_schedules.copy');
    Route::post('fee-schedules/{id}/approve', [FeeScheduleController::class, 'approve'])->whereNumber('id')->name('fee_schedules.approve');
    Route::post('fee-schedules/{id}/publish', [FeeScheduleController::class, 'publish'])->whereNumber('id')->name('fee_schedules.publish');
    Route::post('fee-schedules/{id}/items', [FeeScheduleController::class, 'storeItem'])->whereNumber('id')->name('fee_schedules.items.store');
    Route::patch('fee-schedules/{id}/items/{item}', [FeeScheduleController::class, 'updateItem'])->whereNumber(['id', 'item'])->name('fee_schedules.items.update');
    Route::delete('fee-schedules/{id}/items/{item}', [FeeScheduleController::class, 'destroyItem'])->whereNumber(['id', 'item'])->name('fee_schedules.items.destroy');
    Route::put('fee-schedules/{id}/items/{item}/amounts', [FeeScheduleController::class, 'amounts'])->whereNumber(['id', 'item'])->name('fee_schedules.items.amounts');

    Route::get('discounts', [DiscountController::class, 'index'])->name('discounts.index');
    Route::post('discounts', [DiscountController::class, 'store'])->name('discounts.store');
    Route::patch('discounts/{id}', [DiscountController::class, 'update'])->whereNumber('id')->name('discounts.update');
    Route::post('discounts/{id}/approve', [DiscountController::class, 'approve'])->whereNumber('id')->name('discounts.approve');
    Route::post('discounts/{id}/version', [DiscountController::class, 'version'])->whereNumber('id')->name('discounts.version');
    Route::post('discounts/entitlements', [DiscountController::class, 'link'])->name('discounts.link');
    Route::post('discounts/entitlements/{id}/resolve', [DiscountController::class, 'resolve'])->whereNumber('id')->name('discounts.resolve');
});
