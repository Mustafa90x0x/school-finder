<?php

use App\Http\Controllers\DemoRequestController;
use App\Http\Controllers\LandingController;
use Illuminate\Support\Facades\Route;

/*
 * موقع EduHub العام — بلا جلسة وبلا صلاحية (نفس نمط قبول الدعوة في m09m10:
 * مسار يُحمَّل داخل مجموعة web ودون auth). "/" هو الواجهة، ولوحة التحكم
 * تبقى على /dashboard كما كانت.
 */
Route::get('/', [LandingController::class, 'index'])->name('eduhub.index');

Route::get('/questions', [LandingController::class, 'questions'])->name('eduhub.questions');

// الطلبات تصل من زوار مجهولين، فالإفراط محمي؛ النجاح لا يكشف بيانات.
Route::post('/demo-requests', [DemoRequestController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('demo-requests.store');
