<?php

use App\Http\Controllers\SettingsPageController;
use Illuminate\Support\Facades\Route;

/*
 * M11 — شاشات الإعدادات (لوحة التصميم ص 62–75). العرض عبر settings.index?tab=<key>.
 * كل المسارات بمقطعين أو أكثر بعد /settings حتى لا تتصادم مع PATCH /settings/{group} القائم.
 */
Route::middleware('module:M11')->prefix('settings')->name('settings.')->group(function () {
    Route::patch('/pages/{page}', [SettingsPageController::class, 'update'])->name('pages.update');

    Route::post('/structure/branches', [SettingsPageController::class, 'storeBranch'])->name('structure.branches.store');
    Route::patch('/structure/branches/{branch}', [SettingsPageController::class, 'updateBranch'])->whereNumber('branch')->name('structure.branches.update');
    Route::post('/structure/years', [SettingsPageController::class, 'saveYear'])->name('structure.years.store');
    Route::patch('/structure/years/{year}', [SettingsPageController::class, 'updateYear'])->whereNumber('year')->name('structure.years.update');
    Route::get('/structure/export', [SettingsPageController::class, 'exportBranches'])->name('structure.export');

    Route::post('/admissions/fields', [SettingsPageController::class, 'storeField'])->name('admissions.fields.store');
    Route::patch('/admissions/fields/{field}', [SettingsPageController::class, 'updateField'])->whereNumber('field')->name('admissions.fields.update');
    Route::delete('/admissions/fields/{field}', [SettingsPageController::class, 'destroyField'])->whereNumber('field')->name('admissions.fields.destroy');

    Route::get('/import/templates/{entity}', [SettingsPageController::class, 'template'])->name('import.template');
    Route::post('/import/upload', [SettingsPageController::class, 'upload'])->name('import.upload');
    Route::patch('/import/{import}/mapping', [SettingsPageController::class, 'remap'])->whereNumber('import')->name('import.mapping');
    Route::post('/import/{import}/commit', [SettingsPageController::class, 'commit'])->whereNumber('import')->name('import.commit');
    Route::post('/import/{import}/discard', [SettingsPageController::class, 'discard'])->whereNumber('import')->name('import.discard');
    Route::get('/import/{import}/errors', [SettingsPageController::class, 'errorReport'])->whereNumber('import')->name('import.errors');

    Route::post('/data-requests/new', [SettingsPageController::class, 'storeDataRequest'])->name('data_requests.store');
    Route::post('/data-requests/{dataRequest}/review', [SettingsPageController::class, 'reviewDataRequest'])->whereNumber('dataRequest')->name('data_requests.review');

    Route::post('/security/sessions', [SettingsPageController::class, 'terminateSessions'])->name('security.sessions.terminate');
});
