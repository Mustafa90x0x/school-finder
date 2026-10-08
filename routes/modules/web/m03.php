<?php

use App\Http\Controllers\VisitActionController;
use App\Http\Controllers\VisitAvailabilityController;
use Illuminate\Support\Facades\Route;

/*
 * M03 الزيارات والمواعيد — لوحة التصميم ص 12–15.
 * الشاشات الثلاث (التقويم · قائمة الزيارات · التوافر) على visits.index?tab=…؛
 * وهنا: تفاصيل الزيارة (S03)، إجراءات الموعد، وإجراءات توافر الفرع (S04).
 * المسارات ذات {visit} مقيدة بالأرقام حتى لا تحجب /visits/availability/… و/visits/export.
 */
Route::middleware('module:M03')->group(function () {
    Route::get('/visits/{visit}', [VisitActionController::class, 'show'])->whereNumber('visit')->name('visits.show');
    Route::patch('/visits/{visit}', [VisitActionController::class, 'update'])->whereNumber('visit')->name('visits.update');
    Route::post('/visits/{visit}/attend', [VisitActionController::class, 'attend'])->whereNumber('visit')->name('visits.attend');
    Route::post('/visits/{visit}/no-show', [VisitActionController::class, 'noShow'])->whereNumber('visit')->name('visits.no_show');
    Route::patch('/visits/{visit}/outcome', [VisitActionController::class, 'outcome'])->whereNumber('visit')->name('visits.outcome');
    Route::patch('/visits/{visit}/reschedule', [VisitActionController::class, 'reschedule'])->whereNumber('visit')->name('visits.reschedule');
    Route::get('/visits/{visit}/slots', [VisitActionController::class, 'slots'])->whereNumber('visit')->name('visits.slots');

    Route::post('/visits/availability/setup', [VisitAvailabilityController::class, 'setup'])->name('visits.availability.setup');
    Route::put('/visits/availability/week', [VisitAvailabilityController::class, 'saveWeek'])->name('visits.availability.week');
    Route::post('/visits/availability/days/{weekday}', [VisitAvailabilityController::class, 'toggleDay'])
        ->whereIn('weekday', ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'])->name('visits.availability.day');
    Route::post('/visits/availability/exceptions', [VisitAvailabilityController::class, 'storeException'])->name('visits.availability.exceptions.store');
    Route::delete('/visits/availability/exceptions/{exception}', [VisitAvailabilityController::class, 'destroyException'])
        ->whereNumber('exception')->name('visits.availability.exceptions.destroy');
    Route::patch('/visits/availability/capacity', [VisitAvailabilityController::class, 'capacity'])->name('visits.availability.capacity');
    Route::patch('/visits/availability/pause', [VisitAvailabilityController::class, 'pause'])->name('visits.availability.pause');
    Route::post('/visits/availability/coordinators', [VisitAvailabilityController::class, 'storeCoordinator'])->name('visits.availability.coordinators.store');
    Route::patch('/visits/availability/coordinators/{coordinator}', [VisitAvailabilityController::class, 'updateCoordinator'])
        ->whereNumber('coordinator')->name('visits.availability.coordinators.update');
});
