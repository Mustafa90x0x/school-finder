<?php

use App\Http\Controllers\M04\ApplicationActionController as A;
use Illuminate\Support\Facades\Route;

/*
 * M04 — التقديم والقبول (لوحة التصميم ص 6، 16–23): إجراءات الطلب ومستنداته وتقييمه وقراره وتسجيله.
 * الطوابير الأربعة تبويبات على applications.index (?tab=documents|interviews|decisions|enrolled)،
 * وتبويبات ملف الطلب على applications.show (?tab=…). كل الإجراءات POST مع CSRF.
 */
Route::middleware('module:M04')->prefix('applications/{application}')->whereNumber('application')
    ->name('applications.m04.')->group(function () {
        Route::post('assign', [A::class, 'assign'])->name('assign');
        Route::post('send-to-evaluation', [A::class, 'sendToEvaluation'])->name('send_eval');
        Route::post('send-to-decision', [A::class, 'sendToDecision'])->name('send_decision');

        Route::get('documents/{document}/preview', [A::class, 'preview'])->whereNumber('document')->name('documents.preview');
        Route::post('documents/{document}/approve', [A::class, 'approveDocument'])->whereNumber('document')->name('documents.approve');
        Route::post('documents/{document}/reject', [A::class, 'rejectDocument'])->whereNumber('document')->name('documents.reject');
        Route::post('documents/{document}/completion', [A::class, 'requestCompletion'])->whereNumber('document')->name('documents.completion');

        Route::post('assessments', [A::class, 'schedule'])->name('assessments.schedule');
        Route::post('assessments/{interview}/reschedule', [A::class, 'reschedule'])->whereNumber('interview')->name('assessments.reschedule');
        Route::post('assessments/{interview}/attendance', [A::class, 'attendance'])->whereNumber('interview')->name('assessments.attendance');
        Route::post('assessments/{interview}/result', [A::class, 'result'])->whereNumber('interview')->name('assessments.result');
        Route::post('assessments/{interview}/approve', [A::class, 'approveResult'])->whereNumber('interview')->name('assessments.approve');
        Route::post('assessments/{interview}/assessor', [A::class, 'assignAssessor'])->whereNumber('interview')->name('assessments.assessor');

        Route::post('decisions', [A::class, 'issueDecision'])->name('decisions.issue');
        Route::post('decisions/revise', [A::class, 'reviseDecision'])->name('decisions.revise');

        Route::post('hold', [A::class, 'hold'])->name('hold');
        Route::post('hold/extend', [A::class, 'extendHold'])->name('hold.extend');
        Route::post('hold/release', [A::class, 'releaseHold'])->name('hold.release');
        Route::post('enroll', [A::class, 'enroll'])->name('enroll');
        Route::post('exceptions', [A::class, 'exception'])->name('exceptions');
    });
