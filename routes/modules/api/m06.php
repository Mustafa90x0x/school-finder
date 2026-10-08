<?php

use App\Http\Controllers\Api\V1\OrgProfileController;
use Illuminate\Support\Facades\Route;

/*
 * M06 — ملف المؤسسة (لوحة التصميم ص 28–37): مسارات /api/v1 الجديدة. الأسماء تحت organization.public.*
 * حتى لا تتصادم مع أسماء organization.* القائمة. الكتابة تفرض m06.record، وقرار المراجعة m06.publish.
 */
Route::prefix('organization')->name('organization.public.')->middleware('api.module:M06')->group(function () {
    Route::get('overview-summary', [OrgProfileController::class, 'overview'])->name('overview');

    Route::get('basics', [OrgProfileController::class, 'showBasics'])->name('basics.show');
    Route::patch('basics', [OrgProfileController::class, 'updateBasics'])->name('basics.update');
    Route::post('logo', [OrgProfileController::class, 'uploadLogo'])->name('logo');
    Route::get('credentials', [OrgProfileController::class, 'credentials'])->name('credentials.index');
    Route::post('credentials', [OrgProfileController::class, 'storeCredential'])->name('credentials.store');
    Route::delete('credentials/{id}', [OrgProfileController::class, 'destroyCredential'])->whereNumber('id')->name('credentials.destroy');

    Route::get('branches/{id}/public', [OrgProfileController::class, 'showBranchPublic'])->whereNumber('id')->name('branches.show');
    Route::patch('branches/{id}/public', [OrgProfileController::class, 'updateBranchPublic'])->whereNumber('id')->name('branches.update');

    Route::patch('programs/{id}/details', [OrgProfileController::class, 'updateProgramDetails'])->whereNumber('id')->name('programs.update');
    Route::post('programs/{id}/move', [OrgProfileController::class, 'moveProgram'])->whereNumber('id')->name('programs.move');
    Route::put('admission-policy', [OrgProfileController::class, 'updateAdmissionPolicy'])->name('admission_policy');

    Route::patch('facilities/{id}/details', [OrgProfileController::class, 'updateFacilityDetails'])->whereNumber('id')->name('facilities.update');

    Route::post('media/upload', [OrgProfileController::class, 'uploadMedia'])->name('media.upload');
    Route::post('media/{id}/replace', [OrgProfileController::class, 'replaceMedia'])->whereNumber('id')->name('media.replace');
    Route::patch('media/{id}/meta', [OrgProfileController::class, 'updateMediaMeta'])->whereNumber('id')->name('media.update');
    Route::post('media/{id}/cover', [OrgProfileController::class, 'setCover'])->whereNumber('id')->name('media.cover');
    Route::post('media/{id}/move', [OrgProfileController::class, 'moveMedia'])->whereNumber('id')->name('media.move');

    Route::post('reviews/{id}/reply', [OrgProfileController::class, 'replyReview'])->whereNumber('id')->name('reviews.reply');
    Route::post('reviews/{id}/flag', [OrgProfileController::class, 'flagReview'])->whereNumber('id')->name('reviews.flag');

    Route::get('followers/insights', [OrgProfileController::class, 'followerInsights'])->name('followers.insights');

    Route::post('withdraw-review', [OrgProfileController::class, 'withdrawReview'])->name('withdraw_review');
    Route::post('return-review', [OrgProfileController::class, 'returnReview'])->name('return_review');
    Route::get('versions', [OrgProfileController::class, 'versions'])->name('versions.index');
    Route::get('versions/{id}', [OrgProfileController::class, 'showVersion'])->whereNumber('id')->name('versions.show');
    Route::get('versions/{id}/compare', [OrgProfileController::class, 'compareVersion'])->whereNumber('id')->name('versions.compare');
    Route::post('versions/{id}/restore', [OrgProfileController::class, 'restoreVersion'])->whereNumber('id')->name('versions.restore');
});
