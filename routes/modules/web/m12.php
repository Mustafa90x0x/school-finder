<?php

use App\Http\Controllers\CommsController;
use Illuminate\Support\Facades\Route;

/*
 * M12 — التواصل والإشعارات (لوحة التصميم ص 76–78، داخل إطار الإعدادات).
 * المسارات القائمة في routes/web.php؛ هنا ما أُضيف فقط.
 */
Route::get('/communications/deliveries/export', [CommsController::class, 'exportDeliveries'])
    ->middleware('module:M12')->name('communications.deliveries.export');
