<?php

use App\Http\Controllers\Api\V1\SettingsPageController;
use Illuminate\Support\Facades\Route;

/*
 * M11 — شاشات الإعدادات حسب لوحة التصميم. القراءة بـ m11.screen (api.module:M11)،
 * والكتابة تتحقق من m11.settings.manage داخل المتحكم. لا تمس عقد /settings/{group} القديم.
 */
Route::prefix('settings')->name('settings.')->middleware('api.module:M11')->group(function () {
    Route::get('pages', [SettingsPageController::class, 'index'])->name('pages.index');
    Route::get('pages/{page}', [SettingsPageController::class, 'show'])->name('pages.show');
    Route::patch('pages/{page}', [SettingsPageController::class, 'update'])->name('pages.update');

    Route::post('admission-fields', [SettingsPageController::class, 'storeField'])->name('admission_fields.store');
    Route::patch('admission-fields/{id}', [SettingsPageController::class, 'updateField'])->whereNumber('id')->name('admission_fields.update');
    Route::delete('admission-fields/{id}', [SettingsPageController::class, 'destroyField'])->whereNumber('id')->name('admission_fields.destroy');

    Route::post('imports', [SettingsPageController::class, 'upload'])->name('imports.store');
    Route::get('imports/{id}', [SettingsPageController::class, 'showImport'])->whereNumber('id')->name('imports.show');
    Route::patch('imports/{id}/mapping', [SettingsPageController::class, 'remap'])->whereNumber('id')->name('imports.mapping');
    Route::post('imports/{id}/commit', [SettingsPageController::class, 'commit'])->whereNumber('id')->name('imports.commit');
    Route::post('imports/{id}/discard', [SettingsPageController::class, 'discard'])->whereNumber('id')->name('imports.discard');

    Route::get('data-requests', [SettingsPageController::class, 'dataRequests'])->name('data_requests.index');
    Route::post('data-requests', [SettingsPageController::class, 'storeDataRequest'])->name('data_requests.store');
    Route::post('data-requests/{id}/review', [SettingsPageController::class, 'reviewDataRequest'])->whereNumber('id')->name('data_requests.review');

    Route::get('integrations', [SettingsPageController::class, 'integrations'])->name('integrations.index');
});
