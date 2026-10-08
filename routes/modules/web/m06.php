<?php

use App\Http\Controllers\OrgProfileController;
use Illuminate\Support\Facades\Route;

/*
 * M06 — ملف المؤسسة (لوحة التصميم ص 28–37). الشاشات العشر تبويبات على organization.index (?tab=)؛
 * هنا إجراءاتها الجديدة فقط. كل مسار يمر بـ module:M06 (الشاشة)، والمتحكم يفرض m06.record/export/publish.
 */
Route::middleware('module:M06')->prefix('organization')->name('organization.')->group(function () {
    Route::post('basics', [OrgProfileController::class, 'updateBasics'])->name('basics.update');
    Route::post('logo', [OrgProfileController::class, 'uploadLogo'])->name('logo');
    Route::post('credentials', [OrgProfileController::class, 'storeCredential'])->name('credentials.store');
    Route::delete('credentials/{credential}', [OrgProfileController::class, 'destroyCredential'])->whereNumber('credential')->name('credentials.destroy');

    Route::patch('branches/{branch}/public', [OrgProfileController::class, 'updateBranchPublic'])->whereNumber('branch')->name('branches.public');

    Route::patch('programs/{program}', [OrgProfileController::class, 'updateProgram'])->whereNumber('program')->name('programs.update');
    Route::post('programs/{program}/move', [OrgProfileController::class, 'moveProgram'])->whereNumber('program')->name('programs.move');
    Route::post('admission-policy', [OrgProfileController::class, 'updateAdmissionPolicy'])->name('admission-policy');

    Route::patch('facilities/{facility}', [OrgProfileController::class, 'updateFacility'])->whereNumber('facility')->name('facilities.update');

    Route::post('media/upload', [OrgProfileController::class, 'uploadMedia'])->name('media.upload');
    Route::post('media/{media}/replace', [OrgProfileController::class, 'replaceMedia'])->whereNumber('media')->name('media.replace');
    Route::patch('media/{media}', [OrgProfileController::class, 'updateMedia'])->whereNumber('media')->name('media.update');
    Route::post('media/{media}/cover', [OrgProfileController::class, 'setCover'])->whereNumber('media')->name('media.cover');
    Route::post('media/{media}/move', [OrgProfileController::class, 'moveMedia'])->whereNumber('media')->name('media.move');

    Route::get('reviews/export', [OrgProfileController::class, 'exportReviews'])->name('reviews.export');
    Route::post('reviews/{review}/reply', [OrgProfileController::class, 'replyReview'])->whereNumber('review')->name('reviews.reply');
    Route::post('reviews/{review}/flag', [OrgProfileController::class, 'flagReview'])->whereNumber('review')->name('reviews.flag');

    Route::get('followers/export', [OrgProfileController::class, 'exportFollowers'])->name('followers.export');

    Route::post('withdraw-review', [OrgProfileController::class, 'withdrawReview'])->name('withdraw-review');
    Route::post('return-review', [OrgProfileController::class, 'returnReview'])->name('return-review');
    Route::get('versions/export', [OrgProfileController::class, 'exportVersions'])->name('versions.export');
    Route::post('versions/{log}/restore', [OrgProfileController::class, 'restoreVersion'])->whereNumber('log')->name('versions.restore');
});
