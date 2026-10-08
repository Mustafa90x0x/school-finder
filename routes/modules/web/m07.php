<?php

use App\Http\Controllers\CampaignOpsController;
use Illuminate\Support\Facades\Route;

/*
 * M07 الإعلانات الذكية — إجراءات ملف الحملة وقائمتها (تصاميم الصفحات 38 و43 و44):
 * نسخ إلى مسودة · ترقية الباقة · تعديل الاستهداف بعد الإطلاق (إصدار جديد) · إضافة نسخة محتوى.
 * كلها تحت /campaigns/{campaign}/… فلا يظللها المسار العام /campaigns/{campaign}.
 */
Route::middleware('module:M07')->group(function () {
    Route::post('/campaigns/{campaign}/duplicate', [CampaignOpsController::class, 'duplicate'])->name('campaigns.duplicate');
    Route::post('/campaigns/{campaign}/upgrade', [CampaignOpsController::class, 'upgrade'])->name('campaigns.upgrade');
    Route::get('/campaigns/{campaign}/edit/{section}', [CampaignOpsController::class, 'edit'])
        ->whereIn('section', ['targeting', 'creative'])->name('campaigns.edit');
    Route::put('/campaigns/{campaign}/targeting', [CampaignOpsController::class, 'updateTargeting'])->name('campaigns.targeting.update');
    Route::post('/campaigns/{campaign}/creatives', [CampaignOpsController::class, 'storeCreative'])->name('campaigns.creatives.store');
    Route::get('/campaigns/{campaign}/creatives/{creative}/image', [CampaignOpsController::class, 'creativeImage'])
        ->whereNumber('creative')->name('campaigns.creatives.image');
});
