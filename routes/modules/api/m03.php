<?php

use App\Http\Controllers\Api\V1\VisitAvailabilityController;
use App\Http\Controllers\Api\V1\VisitLifecycleController;
use Illuminate\Support\Facades\Route;

/*
 * M03 الزيارات والمواعيد — دورة حياة الموعد (S02/S03) وتوافر الفرع (S04) عبر /api/v1.
 * داخل مجموعة api.token؛ الأسماء تحمل البادئة api.v1. — والمسارات الرقمية مقيدة بـ whereNumber.
 */
Route::prefix('visits')->name('visits.')->middleware('api.module:M03')->group(function () {
    Route::get('availability', [VisitAvailabilityController::class, 'show'])->name('availability.show');
    Route::post('availability/setup', [VisitAvailabilityController::class, 'setup'])->name('availability.setup');
    Route::put('availability/week', [VisitAvailabilityController::class, 'week'])->name('availability.week');
    Route::post('availability/days/{weekday}', [VisitAvailabilityController::class, 'toggleDay'])
        ->whereIn('weekday', ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'])->name('availability.day');
    Route::post('availability/exceptions', [VisitAvailabilityController::class, 'storeException'])->name('availability.exceptions.store');
    Route::delete('availability/exceptions/{id}', [VisitAvailabilityController::class, 'destroyException'])->whereNumber('id')->name('availability.exceptions.destroy');
    Route::patch('availability/capacity', [VisitAvailabilityController::class, 'capacity'])->name('availability.capacity');
    Route::patch('availability/pause', [VisitAvailabilityController::class, 'pause'])->name('availability.pause');
    Route::post('availability/coordinators', [VisitAvailabilityController::class, 'storeCoordinator'])->name('availability.coordinators.store');
    Route::patch('availability/coordinators/{id}', [VisitAvailabilityController::class, 'updateCoordinator'])->whereNumber('id')->name('availability.coordinators.update');

    Route::patch('{id}', [VisitLifecycleController::class, 'update'])->whereNumber('id')->name('update');
    Route::get('{id}/actions', [VisitLifecycleController::class, 'actions'])->whereNumber('id')->name('actions');
    Route::get('{id}/slots', [VisitLifecycleController::class, 'slots'])->whereNumber('id')->name('slots');
    Route::post('{id}/attend', [VisitLifecycleController::class, 'attend'])->whereNumber('id')->name('attend');
    Route::post('{id}/no-show', [VisitLifecycleController::class, 'noShow'])->whereNumber('id')->name('no_show');
    Route::patch('{id}/outcome', [VisitLifecycleController::class, 'outcome'])->whereNumber('id')->name('outcome');
    Route::patch('{id}/reschedule', [VisitLifecycleController::class, 'reschedule'])->whereNumber('id')->name('reschedule');
});
