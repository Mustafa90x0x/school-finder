<?php

use App\Http\Controllers\DemoRequestController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\SchoolsPagesController;
use Illuminate\Support\Facades\Route;

/*
 * موقع EduHub العام — بلا جلسة وبلا صلاحية (نفس نمط قبول الدعوة في m09m10:
 * مسار يُحمَّل داخل مجموعة web ودون auth). "/" هو الواجهة، ولوحة التحكم
 * تبقى على /dashboard كما كانت.
 */
Route::get('/', [LandingController::class, 'index'])->name('eduhub.index');

Route::get('/questions', [LandingController::class, 'questions'])->name('eduhub.questions');

/* واجهة ولي الأمر: قراءة البيانات المنشورة فقط، بلا جلسة أو صلاحية. */
Route::post('/demo-requests', [DemoRequestController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('demo-requests.store');

/*
 * School Finder — الموقع العام واجهة ولي الأمر (UI-أولاً).
 * مسارات ثابتة بلا جلسة/صلاحية، وبياناتها النموذجية من config/sfpublic.php.
 * الربط لاحقًا: تُستبدل بيانات الكونترولر بقراءات منشورات M05/M06/M03/M11
 * دون تغيير شكل الصفحات. الدومين العام النهائي SF_PUBLIC_HOST.
 */
Route::prefix('schools')->name('schools.')->middleware('public.org')->group(function () {
    Route::get('/', [SchoolsPagesController::class, 'home'])->name('home');
    Route::get('/search', [SchoolsPagesController::class, 'search'])->name('search');
    Route::get('/centrex', [SchoolsPagesController::class, 'school'])->name('school');
    Route::get('/compare', [SchoolsPagesController::class, 'compare'])->name('compare');
    Route::get('/favorites', [SchoolsPagesController::class, 'favorites'])->name('favorites');
    Route::get('/apply', [SchoolsPagesController::class, 'apply'])->name('apply');
    Route::get('/visit', [SchoolsPagesController::class, 'visit'])->name('visit');
    Route::get('/track', [SchoolsPagesController::class, 'track'])->name('track');
    Route::get('/demo-engine', [SchoolsPagesController::class, 'engine'])->name('engine');
});
