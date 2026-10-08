<?php

use App\Http\Controllers\Api\V1\CampaignOpsController;
use Illuminate\Support\Facades\Route;

/*
 * M07 — مرآة /api/v1 لتصاميم الحملات (38) وملف الحملة (43، 44).
 * المسارات الرقمية مقيّدة بـ whereNumber، و«overview» مسار ثابت لا يتعارض مع campaigns/{id}.
 */
Route::prefix('campaigns')->name('campaigns.')->middleware('api.module:M07')->group(function () {
    Route::get('overview', [CampaignOpsController::class, 'overview'])->name('overview');
    Route::get('{id}/performance', [CampaignOpsController::class, 'performance'])->whereNumber('id')->name('performance');
    Route::post('{id}/duplicate', [CampaignOpsController::class, 'duplicate'])->whereNumber('id')->name('duplicate');
    Route::get('{id}/versions', [CampaignOpsController::class, 'versions'])->whereNumber('id')->name('versions');
    Route::put('{id}/targeting', [CampaignOpsController::class, 'targeting'])->whereNumber('id')->name('targeting');
    Route::get('{id}/creatives', [CampaignOpsController::class, 'creatives'])->whereNumber('id')->name('creatives.index');
    Route::post('{id}/creatives', [CampaignOpsController::class, 'storeCreative'])->whereNumber('id')->name('creatives.store');
    Route::post('{id}/upgrade', [CampaignOpsController::class, 'upgrade'])->whereNumber('id')->name('upgrade');
});
