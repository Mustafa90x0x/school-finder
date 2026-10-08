<?php

use App\Http\Controllers\Billing\BillingActionController;
use App\Http\Controllers\Team\InvitationAcceptController;
use App\Http\Controllers\Team\TeamActionController;
use Illuminate\Support\Facades\Route;

/*
 * M09 الفريق والصلاحيات · M10 الاشتراك والفوترة — مسارات لوحة التصميم (ص 53–61).
 * الشاشات نفسها على المسارين القائمين team.index وsubscription.index (?tab=…).
 * كل إجراء هنا: بوابة الموديول + صلاحية الإجراء في المتحكم + عزل المؤسسة + تحقق + تدقيق.
 */

/* قبول الدعوة: خارج جلسة الدخول (المدعو لا حساب له بعد). الرمز سرّ في الرابط، والمحاولات محدودة. */
Route::withoutMiddleware(['auth', 'verified'])->group(function () {
    Route::get('/team/invitations/accept/{token}', [InvitationAcceptController::class, 'show'])
        ->where('token', '[A-Za-z0-9]{20,100}')->name('team.invitations.accept');
    Route::post('/team/invitations/accept/{token}', [InvitationAcceptController::class, 'store'])
        ->where('token', '[A-Za-z0-9]{20,100}')->middleware('throttle:10,1')->name('team.invitations.accept.store');
});

Route::middleware('module:M09')->group(function () {
    Route::get('/team/members/export', [TeamActionController::class, 'exportMembers'])->name('team.members.export');
    Route::post('/team/members/{member}/status/{action}', [TeamActionController::class, 'status'])
        ->whereNumber('member')->whereIn('action', ['suspend', 'revoke', 'reactivate'])->name('team.members.status');
    Route::post('/team/members/{member}/reassign', [TeamActionController::class, 'reassign'])
        ->whereNumber('member')->name('team.members.reassign');

    Route::post('/team/invitations', [TeamActionController::class, 'invite'])->name('team.invitations.store');
    Route::patch('/team/invitations/{invitation}', [TeamActionController::class, 'updateInvitation'])
        ->whereNumber('invitation')->name('team.invitations.update');
    Route::post('/team/invitations/{invitation}/resend', [TeamActionController::class, 'resendInvitation'])
        ->whereNumber('invitation')->name('team.invitations.resend');
    Route::post('/team/invitations/{invitation}/revoke', [TeamActionController::class, 'revokeInvitation'])
        ->whereNumber('invitation')->name('team.invitations.revoke');

    Route::post('/team/roles/{role}/impact', [TeamActionController::class, 'roleImpact'])
        ->whereNumber('role')->name('team.roles.impact');

    Route::get('/team/audit/export', [TeamActionController::class, 'exportAudit'])->name('team.audit.export');
});

Route::middleware('module:M10')->group(function () {
    Route::post('/subscription/renewal', [BillingActionController::class, 'renewal'])->name('subscription.renewal');
    Route::post('/subscription/change-requests', [BillingActionController::class, 'requestChange'])->name('subscription.change_requests.store');
    Route::post('/subscription/change-requests/{changeRequest}/{decision}', [BillingActionController::class, 'decideChange'])
        ->whereNumber('changeRequest')->whereIn('decision', ['approve', 'reject', 'cancel'])->name('subscription.change_requests.decide');
    Route::get('/subscription/invoices/export', [BillingActionController::class, 'exportInvoices'])->name('subscription.invoices.export');
    Route::get('/subscription/invoices/{invoice}', [BillingActionController::class, 'showInvoice'])
        ->whereNumber('invoice')->name('subscription.invoices.show');
    Route::post('/subscription/invoices/{invoice}/payments', [BillingActionController::class, 'recordPayment'])
        ->whereNumber('invoice')->name('subscription.invoices.record_payment');
    Route::post('/subscription/transactions/{transaction}/retry', [BillingActionController::class, 'retryPayment'])
        ->whereNumber('transaction')->name('subscription.transactions.retry');
});
