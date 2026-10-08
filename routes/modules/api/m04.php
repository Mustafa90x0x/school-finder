<?php

use App\Http\Controllers\Api\V1\M04\AdmissionController as M;
use Illuminate\Support\Facades\Route;

/*
 * M04 — التقديم والقبول (لوحة التصميم ص 6، 16–23). الحالة المشتقة، الطوابير، المراجعة،
 * التقييم، القرار وإصداراته، الحجز والتسجيل والاستثناءات. الكتابة تفرض m04.record.
 */
Route::prefix('m04')->name('m04.')->middleware('api.module:M04')->group(function () {
    Route::get('queues/{queue}', [M::class, 'queue'])->whereIn('queue', ['documents', 'assessments', 'decisions', 'enrollment'])->name('queues.show');

    Route::prefix('applications/{id}')->whereNumber('id')->name('applications.')->group(function () {
        Route::get('state', [M::class, 'showState'])->name('state');
        Route::post('assign', [M::class, 'assign'])->name('assign');
        Route::post('send-to-evaluation', [M::class, 'sendToEvaluation'])->name('send_eval');
        Route::post('send-to-decision', [M::class, 'sendToDecision'])->name('send_decision');

        Route::get('documents/{document}/versions', [M::class, 'documentVersions'])->whereNumber('document')->name('documents.versions');
        Route::post('documents/{document}/approve', [M::class, 'approveDocument'])->whereNumber('document')->name('documents.approve');
        Route::post('documents/{document}/reject', [M::class, 'rejectDocument'])->whereNumber('document')->name('documents.reject');
        Route::post('documents/{document}/completion-requests', [M::class, 'requestCompletion'])->whereNumber('document')->name('documents.completion');

        Route::get('assessments', [M::class, 'assessmentIndex'])->name('assessments.index');
        Route::post('assessments', [M::class, 'scheduleAssessment'])->name('assessments.store');
        Route::post('assessments/{record}/reschedule', [M::class, 'rescheduleAssessment'])->whereNumber('record')->name('assessments.reschedule');
        Route::post('assessments/{record}/attendance', [M::class, 'attendance'])->whereNumber('record')->name('assessments.attendance');
        Route::post('assessments/{record}/result', [M::class, 'result'])->whereNumber('record')->name('assessments.result');
        Route::post('assessments/{record}/approve', [M::class, 'approveResult'])->whereNumber('record')->name('assessments.approve');
        Route::post('assessments/{record}/assessor', [M::class, 'assignAssessor'])->whereNumber('record')->name('assessments.assessor');

        Route::get('decisions', [M::class, 'decisionHistory'])->name('decisions.index');
        Route::post('decisions', [M::class, 'issueDecision'])->name('decisions.store');
        Route::post('decisions/revise', [M::class, 'reviseDecision'])->name('decisions.revise');

        Route::post('hold', [M::class, 'hold'])->name('hold');
        Route::post('hold/extend', [M::class, 'extendHold'])->name('hold.extend');
        Route::post('hold/release', [M::class, 'releaseHold'])->name('hold.release');
        Route::post('enroll', [M::class, 'enroll'])->name('enroll');
        Route::get('exceptions', [M::class, 'exceptionIndex'])->name('exceptions.index');
        Route::post('exceptions', [M::class, 'storeException'])->name('exceptions.store');
    });
});
