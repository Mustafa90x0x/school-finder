<?php

use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\CommsController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\OrgController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SeatController;
use App\Http\Controllers\VisitController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('dashboard'));

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', fn () => view('dashboard'))->name('dashboard');
});

/*
 * لوحة المؤسسة — مسارات الموديولات M02..M12.
 * كل موديول يمر بفحص صلاحية الشاشة عبر middleware "module".
 * الشاشات الفعلية تُبنى في المراحل اللاحقة؛ حالياً تظهر شاشة بديلة.
 */
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/leads', [LeadController::class, 'index'])
        ->middleware('module:M02')->name('leads.index');

    Route::post('/leads', [LeadController::class, 'store'])
        ->middleware('module:M02')->name('leads.store');

    Route::get('/leads/{opportunity}', [LeadController::class, 'show'])
        ->middleware('module:M02')->name('leads.show');

    Route::patch('/leads/{opportunity}', [LeadController::class, 'update'])
        ->middleware('module:M02')->name('leads.update');

    Route::patch('/leads/{opportunity}/status', [LeadController::class, 'status'])
        ->middleware('module:M02')->name('leads.status');

    Route::post('/leads/{opportunity}/inquiries', [LeadController::class, 'storeInquiry'])
        ->middleware('module:M02')->name('leads.inquiries.store');

    Route::get('/visits', [VisitController::class, 'index'])
        ->middleware('module:M03')->name('visits.index');

    Route::post('/visits', [VisitController::class, 'store'])
        ->middleware('module:M03')->name('visits.store');

    Route::patch('/visits/{visit}/complete', [VisitController::class, 'complete'])
        ->middleware('module:M03')->name('visits.complete');

    Route::patch('/visits/{visit}/cancel', [VisitController::class, 'cancel'])
        ->middleware('module:M03')->name('visits.cancel');

    Route::get('/applications', [ApplicationController::class, 'index'])
        ->middleware('module:M04')->name('applications.index');

    Route::post('/applications', [ApplicationController::class, 'store'])
        ->middleware('module:M04')->name('applications.store');

    Route::get('/applications/{application}', [ApplicationController::class, 'show'])
        ->middleware('module:M04')->name('applications.show');

    Route::patch('/applications/{application}', [ApplicationController::class, 'update'])
        ->middleware('module:M04')->name('applications.update');

    Route::patch('/applications/{application}/status', [ApplicationController::class, 'status'])
        ->middleware('module:M04')->name('applications.status');

    Route::post('/applications/{application}/decision', [ApplicationController::class, 'decision'])
        ->middleware('module:M04')->name('applications.decision');

    Route::post('/applications/{application}/interviews', [ApplicationController::class, 'storeInterview'])
        ->middleware('module:M04')->name('applications.interviews.store');

    Route::patch('/applications/{application}/documents/{document}', [ApplicationController::class, 'setDocument'])
        ->middleware('module:M04')->name('applications.documents.update');

    Route::get('/seats', [SeatController::class, 'index'])
        ->middleware('module:M05')->name('seats.index');

    Route::post('/seats/capacities', [SeatController::class, 'storeCapacity'])
        ->middleware('module:M05')->name('seats.capacities.store');

    Route::patch('/seats/capacities/{capacity}', [SeatController::class, 'updateCapacity'])
        ->middleware('module:M05')->name('seats.capacities.update');

    Route::post('/seats/fees', [SeatController::class, 'storeFee'])
        ->middleware('module:M05')->name('seats.fees.store');

    Route::post('/seats/register/{application}', [SeatController::class, 'register'])
        ->middleware('module:M05')->name('seats.register');

    Route::get('/communications', [CommsController::class, 'index'])
        ->middleware('module:M12')->name('communications.index');

    Route::post('/communications/channels/{channel}', [CommsController::class, 'toggleChannel'])
        ->middleware('module:M12')->name('communications.channels.toggle');

    Route::post('/communications/templates', [CommsController::class, 'storeTemplate'])
        ->middleware('module:M12')->name('communications.templates.store');

    Route::post('/communications/templates/{template}/approve', [CommsController::class, 'approveTemplate'])
        ->middleware('module:M12')->name('communications.templates.approve');

    Route::post('/communications/send', [CommsController::class, 'send'])
        ->middleware('module:M12')->name('communications.send');

    Route::patch('/communications/deliveries/{delivery}', [CommsController::class, 'updateStatus'])
        ->middleware('module:M12')->name('communications.deliveries.status');

    Route::get('/organization', [OrgController::class, 'index'])
        ->middleware('module:M06')->name('organization.index');

    Route::post('/organization/profile', [OrgController::class, 'updateProfile'])
        ->middleware('module:M06')->name('organization.profile.update');

    Route::post('/organization/branches', [OrgController::class, 'storeBranch'])
        ->middleware('module:M06')->name('organization.branches.store');

    Route::post('/organization/branches/{branch}/toggle', [OrgController::class, 'toggleBranch'])
        ->middleware('module:M06')->name('organization.branches.toggle');

    Route::post('/organization/programs', [OrgController::class, 'storeProgram'])
        ->middleware('module:M06')->name('organization.programs.store');

    Route::post('/organization/programs/{program}/toggle', [OrgController::class, 'toggleProgram'])
        ->middleware('module:M06')->name('organization.programs.toggle');

    Route::post('/organization/facilities', [OrgController::class, 'storeFacility'])
        ->middleware('module:M06')->name('organization.facilities.store');

    Route::post('/organization/facilities/{facility}/toggle', [OrgController::class, 'toggleFacility'])
        ->middleware('module:M06')->name('organization.facilities.toggle');

    Route::post('/organization/media', [OrgController::class, 'storeMedia'])
        ->middleware('module:M06')->name('organization.media.store');

    Route::delete('/organization/media/{media}', [OrgController::class, 'destroyMedia'])
        ->middleware('module:M06')->name('organization.media.destroy');

    Route::post('/organization/reviews', [OrgController::class, 'storeReview'])
        ->middleware('module:M06')->name('organization.reviews.store');

    Route::patch('/organization/reviews/{review}', [OrgController::class, 'updateReviewStatus'])
        ->middleware('module:M06')->name('organization.reviews.status');

    Route::post('/organization/followers', [OrgController::class, 'storeFollower'])
        ->middleware('module:M06')->name('organization.followers.store');

    Route::delete('/organization/followers/{follower}', [OrgController::class, 'destroyFollower'])
        ->middleware('module:M06')->name('organization.followers.destroy');

    Route::post('/organization/publish', [OrgController::class, 'publish'])
        ->middleware('module:M06')->name('organization.publish');

    Route::post('/organization/unpublish', [OrgController::class, 'unpublish'])
        ->middleware('module:M06')->name('organization.unpublish');

    Route::get('/campaigns', [App\Http\Controllers\CampaignController::class, 'index'])
        ->middleware('module:M07')->name('campaigns.index');

    Route::get('/campaigns/new/{step}', [App\Http\Controllers\CampaignController::class, 'create'])
        ->middleware('module:M07')->name('campaigns.create');

    Route::post('/campaigns/new/{step}', [App\Http\Controllers\CampaignController::class, 'saveStep'])
        ->middleware('module:M07')->name('campaigns.step.store');

    Route::get('/campaigns/{campaign}', [App\Http\Controllers\CampaignController::class, 'show'])
        ->middleware('module:M07')->name('campaigns.show');

    Route::patch('/campaigns/{campaign}/settings', [App\Http\Controllers\CampaignController::class, 'updateSettings'])
        ->middleware('module:M07')->name('campaigns.settings.update');

    Route::post('/campaigns/{campaign}/status/{action}', [App\Http\Controllers\CampaignController::class, 'status'])
        ->middleware('module:M07')->name('campaigns.status');

    Route::delete('/campaigns/{campaign}', [App\Http\Controllers\CampaignController::class, 'destroy'])
        ->middleware('module:M07')->name('campaigns.destroy');

    Route::post('/campaigns/{campaign}/attribute', [App\Http\Controllers\CampaignController::class, 'attribute'])
        ->middleware('module:M07')->name('campaigns.attribute');

    Route::post('/campaigns/{campaign}/unattribute', [App\Http\Controllers\CampaignController::class, 'unattribute'])
        ->middleware('module:M07')->name('campaigns.unattribute');

    Route::get('/reports', [App\Http\Controllers\ReportController::class, 'index'])
        ->middleware('module:M08')->name('reports.index');

    Route::get('/team', [App\Http\Controllers\TeamController::class, 'index'])
        ->middleware('module:M09')->name('team.index');

    Route::post('/team/members', [App\Http\Controllers\TeamController::class, 'storeMember'])
        ->middleware('module:M09')->name('team.members.store');

    Route::patch('/team/members/{member}', [App\Http\Controllers\TeamController::class, 'updateMember'])
        ->middleware('module:M09')->name('team.members.update');

    Route::post('/team/members/{member}/toggle', [App\Http\Controllers\TeamController::class, 'toggleMember'])
        ->middleware('module:M09')->name('team.members.toggle');

    Route::post('/team/members/{member}/password', [App\Http\Controllers\TeamController::class, 'resetMemberPassword'])
        ->middleware('module:M09')->name('team.members.password');

    Route::post('/team/roles', [App\Http\Controllers\TeamController::class, 'storeRole'])
        ->middleware('module:M09')->name('team.roles.store');

    Route::patch('/team/roles/{role}', [App\Http\Controllers\TeamController::class, 'updateRole'])
        ->middleware('module:M09')->name('team.roles.update');

    Route::post('/team/roles/{role}/permissions', [App\Http\Controllers\TeamController::class, 'syncRolePermissions'])
        ->middleware('module:M09')->name('team.roles.permissions');

    Route::delete('/team/roles/{role}', [App\Http\Controllers\TeamController::class, 'destroyRole'])
        ->middleware('module:M09')->name('team.roles.destroy');

    Route::post('/team/scopes', [App\Http\Controllers\TeamController::class, 'storeScope'])
        ->middleware('module:M09')->name('team.scopes.store');

    Route::patch('/team/scopes/{assignment}', [App\Http\Controllers\TeamController::class, 'updateScope'])
        ->middleware('module:M09')->name('team.scopes.update');

    Route::delete('/team/scopes/{assignment}', [App\Http\Controllers\TeamController::class, 'destroyScope'])
        ->middleware('module:M09')->name('team.scopes.destroy');

    Route::get('/subscription', [App\Http\Controllers\SubscriptionController::class, 'index'])
        ->middleware('module:M10')->name('subscription.index');

    Route::post('/subscription/plans', [App\Http\Controllers\SubscriptionController::class, 'storePlan'])
        ->middleware('module:M10')->name('subscription.plans.store');

    Route::patch('/subscription/plans/{plan}', [App\Http\Controllers\SubscriptionController::class, 'updatePlan'])
        ->middleware('module:M10')->name('subscription.plans.update');

    Route::delete('/subscription/plans/{plan}', [App\Http\Controllers\SubscriptionController::class, 'destroyPlan'])
        ->middleware('module:M10')->name('subscription.plans.destroy');

    Route::post('/subscription/change', [App\Http\Controllers\SubscriptionController::class, 'subscribe'])
        ->middleware('module:M10')->name('subscription.change');

    Route::post('/subscription/invoices/{invoice}/pay', [App\Http\Controllers\SubscriptionController::class, 'markInvoicePaid'])
        ->middleware('module:M10')->name('subscription.invoices.pay');

    Route::post('/subscription/methods', [App\Http\Controllers\SubscriptionController::class, 'storeMethod'])
        ->middleware('module:M10')->name('subscription.methods.store');

    Route::post('/subscription/methods/{method}/default', [App\Http\Controllers\SubscriptionController::class, 'defaultMethod'])
        ->middleware('module:M10')->name('subscription.methods.default');

    Route::delete('/subscription/methods/{method}', [App\Http\Controllers\SubscriptionController::class, 'destroyMethod'])
        ->middleware('module:M10')->name('subscription.methods.destroy');

    Route::get('/settings', [App\Http\Controllers\SettingsController::class, 'index'])
        ->middleware('module:M11')->name('settings.index');

    Route::patch('/settings/{group}', [App\Http\Controllers\SettingsController::class, 'update'])
        ->middleware('module:M11')->name('settings.update');

    Route::post('/settings/readiness/{step}', [App\Http\Controllers\SettingsController::class, 'readiness'])
        ->middleware('module:M11')->name('settings.readiness');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';