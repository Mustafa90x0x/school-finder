<?php

use App\Http\Controllers\Api\V1\BillingController;
use App\Http\Controllers\Api\V1\TeamAccessController;
use Illuminate\Support\Facades\Route;

/*
 * M09/M10 — مسارات لوحة التصميم (ص 53–61) داخل /api/v1 (api.token). تُضاف بجانب مسارات team/ و subscription/
 * القائمة دون تغيير أي منها.
 */
Route::prefix('team')->name('team.')->middleware('api.module:M09')->group(function () {
    Route::get('directory', [TeamAccessController::class, 'directory'])->name('directory');
    Route::post('members/{id}/status/{action}', [TeamAccessController::class, 'status'])
        ->whereNumber('id')->whereIn('action', ['suspend', 'revoke', 'reactivate'])->name('members.status');
    Route::get('members/{id}/open-work', [TeamAccessController::class, 'openWork'])->whereNumber('id')->name('members.open_work');
    Route::post('members/{id}/reassign', [TeamAccessController::class, 'reassign'])->whereNumber('id')->name('members.reassign');

    Route::post('invitations', [TeamAccessController::class, 'storeInvitation'])->name('invitations.store');
    Route::patch('invitations/{id}', [TeamAccessController::class, 'updateInvitation'])->whereNumber('id')->name('invitations.update');
    Route::post('invitations/{id}/resend', [TeamAccessController::class, 'resendInvitation'])->whereNumber('id')->name('invitations.resend');
    Route::post('invitations/{id}/revoke', [TeamAccessController::class, 'revokeInvitation'])->whereNumber('id')->name('invitations.revoke');

    Route::post('roles/{id}/impact', [TeamAccessController::class, 'roleImpact'])->whereNumber('id')->name('roles.impact');
    Route::get('roles/{id}/simulate', [TeamAccessController::class, 'simulate'])->whereNumber('id')->name('roles.simulate');

    Route::get('audit', [TeamAccessController::class, 'audit'])->name('audit');
});

Route::prefix('subscription')->name('subscription.')->middleware('api.module:M10')->group(function () {
    Route::put('renewal', [BillingController::class, 'renewal'])->name('renewal');
    Route::get('plans/{id}/preview', [BillingController::class, 'preview'])->whereNumber('id')->name('plans.preview');
    Route::get('change-requests', [BillingController::class, 'changeRequests'])->name('change_requests.index');
    Route::post('change-requests', [BillingController::class, 'storeChangeRequest'])->name('change_requests.store');
    Route::post('change-requests/{id}/{decision}', [BillingController::class, 'decideChangeRequest'])
        ->whereNumber('id')->whereIn('decision', ['approve', 'reject', 'cancel'])->name('change_requests.decide');
    Route::get('invoices/{id}/detail', [BillingController::class, 'invoiceDetail'])->whereNumber('id')->name('invoices.detail');
    Route::post('invoices/{id}/payments', [BillingController::class, 'recordPayment'])->whereNumber('id')->name('invoices.payments.store');
    Route::get('transactions', [BillingController::class, 'transactions'])->name('transactions.index');
    Route::post('transactions/{id}/retry', [BillingController::class, 'retry'])->whereNumber('id')->name('transactions.retry');
});
