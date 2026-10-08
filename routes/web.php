<?php

use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\CommsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LeadActionController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\OrgController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SeatController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\VisitController;
use Illuminate\Support\Facades\Route;

// موقع EduHub العام (الصفحات العامة + نموذج العرض التوضيحي) — بلا auth.
require __DIR__.'/public.php';

Route::middleware(['auth', 'verified'])->group(function () {
    // S-2: الرئيسية تحت m01.screen كنسختها في /api/v1 (api.module:M01). من لا يملكها
    // يُوجَّه إلى أول موديول يملكه (",first")، وإلا صفحة نقص الصلاحية.
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('module:M01,first')->name('dashboard');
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

    // قبل /leads/{opportunity} حتى لا يُقرأ «export» كمعرّف فرصة.
    Route::get('/leads/export', [LeadController::class, 'export'])
        ->middleware('module:M02')->name('leads.export');

    Route::post('/leads/bulk', [LeadController::class, 'bulk'])
        ->middleware('module:M02')->name('leads.bulk');

    // بدء الطلب من تبويب «التقديم» في ملف العميل: سجل M04، فيشترط شاشة M04.
    Route::post('/leads/{opportunity}/application', [LeadController::class, 'saveApplication'])
        ->middleware('module:M04')->name('leads.application.save');

    Route::get('/leads/{opportunity}', [LeadController::class, 'show'])
        ->middleware('module:M02')->name('leads.show');

    Route::patch('/leads/{opportunity}', [LeadController::class, 'update'])
        ->middleware('module:M02')->name('leads.update');

    Route::patch('/leads/{opportunity}/status', [LeadController::class, 'status'])
        ->middleware('module:M02')->name('leads.status');

    Route::post('/leads/{opportunity}/inquiries', [LeadController::class, 'storeInquiry'])
        ->middleware('module:M02')->name('leads.inquiries.store');

    /*
     * M02 Phase 2 — إجراءات CRM والمهام ومعالجة الاستفسارات (LeadActionController).
     * الشاشة (module:M02) على المسار، وm02.record + نطاق الفرع داخل المتحكم.
     */
    Route::patch('/leads/{opportunity}/stage', [LeadActionController::class, 'stage'])
        ->middleware('module:M02')->name('leads.stage');
    Route::post('/leads/{opportunity}/ready', [LeadActionController::class, 'ready'])
        ->middleware('module:M02')->name('leads.ready');
    Route::post('/leads/{opportunity}/close', [LeadActionController::class, 'close'])
        ->middleware('module:M02')->name('leads.close');
    Route::post('/leads/{opportunity}/reopen', [LeadActionController::class, 'reopen'])
        ->middleware('module:M02')->name('leads.reopen');
    Route::patch('/leads/{opportunity}/assignee', [LeadActionController::class, 'assign'])
        ->middleware('module:M02')->name('leads.assign');
    Route::post('/leads/{opportunity}/assign-me', [LeadActionController::class, 'assignMe'])
        ->middleware('module:M02')->name('leads.assign_me');
    Route::post('/leads/{opportunity}/notes', [LeadActionController::class, 'note'])
        ->middleware('module:M02')->name('leads.notes.store');
    Route::post('/leads/{opportunity}/application/start', [LeadActionController::class, 'startApplication'])
        ->middleware('module:M04')->name('leads.application.start');
    Route::post('/leads/{opportunity}/tasks', [LeadActionController::class, 'storeTask'])
        ->middleware('module:M02')->name('leads.tasks.store');
    Route::post('/leads/{opportunity}/tasks/{task}/{action}', [LeadActionController::class, 'taskAction'])
        ->whereIn('action', ['start', 'complete', 'postpone', 'cancel'])
        ->middleware('module:M02')->name('leads.tasks.action');
    Route::post('/leads/{opportunity}/inquiries/{inquiry}/{action}', [LeadActionController::class, 'inquiryAction'])
        ->whereIn('action', ['assign-me', 'assign', 'start', 'reply', 'close', 'reopen'])
        ->middleware('module:M02')->name('leads.inquiries.action');

    Route::get('/visits', [VisitController::class, 'index'])
        ->middleware('module:M03')->name('visits.index');

    Route::get('/visits/export', [VisitController::class, 'export'])
        ->middleware('module:M03')->name('visits.export');

    Route::patch('/visits/{visit}/confirm', [VisitController::class, 'confirm'])
        ->middleware('module:M03')->name('visits.confirm');

    Route::post('/visits', [VisitController::class, 'store'])
        ->middleware('module:M03')->name('visits.store');

    Route::patch('/visits/{visit}/complete', [VisitController::class, 'complete'])
        ->middleware('module:M03')->name('visits.complete');

    Route::patch('/visits/{visit}/cancel', [VisitController::class, 'cancel'])
        ->middleware('module:M03')->name('visits.cancel');

    Route::get('/applications', [ApplicationController::class, 'index'])
        ->middleware('module:M04')->name('applications.index');

    // قبل /applications/{application} حتى لا يُقرأ «export» كمعرّف طلب.
    Route::get('/applications/export', [ApplicationController::class, 'export'])
        ->middleware('module:M04')->name('applications.export');

    // «طلب جديد» من «كل الطلبات»: قبل /applications/{application} حتى لا يُقرأ «create» كمعرّف.
    Route::get('/applications/create', [ApplicationController::class, 'create'])
        ->middleware('module:M04')->name('applications.create');

    Route::post('/applications/new', [ApplicationController::class, 'storeNew'])
        ->middleware('module:M04')->name('applications.store_new');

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

    // التسجيل داخل M04 لا M05 (ملف التسليم ص 9): M05 يملك السعة والحجوزات والرسوم فقط.
    Route::post('/applications/{application}/register', [SeatController::class, 'register'])
        ->middleware('module:M04')->name('applications.register');

    Route::get('/seats', [SeatController::class, 'index'])
        ->middleware('module:M05')->name('seats.index');

    Route::post('/seats/capacities', [SeatController::class, 'storeCapacity'])
        ->middleware('module:M05')->name('seats.capacities.store');

    Route::patch('/seats/capacities/{capacity}', [SeatController::class, 'updateCapacity'])
        ->middleware('module:M05')->name('seats.capacities.update');

    Route::post('/seats/fees', [SeatController::class, 'storeFee'])
        ->middleware('module:M05')->name('seats.fees.store');

    Route::get('/communications', [CommsController::class, 'index'])
        ->middleware('module:M12')->name('communications.index');

    Route::patch('/communications/channels/{channel}', [CommsController::class, 'updateChannel'])
        ->middleware('module:M12')->name('communications.channels.update');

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

    Route::post('/organization/submit-review', [OrgController::class, 'submitReview'])
        ->middleware('module:M06')->name('organization.submit-review');

    Route::post('/organization/draft', [OrgController::class, 'saveDraft'])
        ->middleware('module:M06')->name('organization.draft');

    Route::post('/organization/unpublish', [OrgController::class, 'unpublish'])
        ->middleware('module:M06')->name('organization.unpublish');

    Route::get('/campaigns', [CampaignController::class, 'index'])
        ->middleware('module:M07')->name('campaigns.index');

    Route::get('/campaigns/new/{step}', [CampaignController::class, 'create'])
        ->middleware('module:M07')->name('campaigns.create');

    Route::get('/campaigns/{campaign}/image', [CampaignController::class, 'image'])
        ->middleware('module:M07')->name('campaigns.image');

    Route::post('/campaigns/new/{step}', [CampaignController::class, 'saveStep'])
        ->middleware('module:M07')->name('campaigns.step.store');

    Route::get('/campaigns/{campaign}', [CampaignController::class, 'show'])
        ->middleware('module:M07')->name('campaigns.show');

    Route::patch('/campaigns/{campaign}/settings', [CampaignController::class, 'updateSettings'])
        ->middleware('module:M07')->name('campaigns.settings.update');

    Route::post('/campaigns/{campaign}/status/{action}', [CampaignController::class, 'status'])
        ->middleware('module:M07')->name('campaigns.status');

    Route::delete('/campaigns/{campaign}', [CampaignController::class, 'destroy'])
        ->middleware('module:M07')->name('campaigns.destroy');

    Route::post('/campaigns/{campaign}/attribute', [CampaignController::class, 'attribute'])
        ->middleware('module:M07')->name('campaigns.attribute');

    Route::post('/campaigns/{campaign}/unattribute', [CampaignController::class, 'unattribute'])
        ->middleware('module:M07')->name('campaigns.unattribute');

    Route::get('/reports', [ReportController::class, 'index'])
        ->middleware('module:M08')->name('reports.index');

    Route::get('/team', [TeamController::class, 'index'])
        ->middleware('module:M09')->name('team.index');

    Route::post('/team/members', [TeamController::class, 'storeMember'])
        ->middleware('module:M09')->name('team.members.store');

    Route::patch('/team/members/{member}', [TeamController::class, 'updateMember'])
        ->middleware('module:M09')->name('team.members.update');

    Route::post('/team/members/{member}/toggle', [TeamController::class, 'toggleMember'])
        ->middleware('module:M09')->name('team.members.toggle');

    Route::post('/team/members/{member}/password', [TeamController::class, 'resetMemberPassword'])
        ->middleware('module:M09')->name('team.members.password');

    Route::post('/team/roles', [TeamController::class, 'storeRole'])
        ->middleware('module:M09')->name('team.roles.store');

    Route::patch('/team/roles/{role}', [TeamController::class, 'updateRole'])
        ->middleware('module:M09')->name('team.roles.update');

    Route::post('/team/roles/{role}/permissions', [TeamController::class, 'syncRolePermissions'])
        ->middleware('module:M09')->name('team.roles.permissions');

    Route::delete('/team/roles/{role}', [TeamController::class, 'destroyRole'])
        ->middleware('module:M09')->name('team.roles.destroy');

    Route::post('/team/scopes', [TeamController::class, 'storeScope'])
        ->middleware('module:M09')->name('team.scopes.store');

    Route::patch('/team/scopes/{assignment}', [TeamController::class, 'updateScope'])
        ->middleware('module:M09')->name('team.scopes.update');

    Route::delete('/team/scopes/{assignment}', [TeamController::class, 'destroyScope'])
        ->middleware('module:M09')->name('team.scopes.destroy');

    Route::get('/subscription', [SubscriptionController::class, 'index'])
        ->middleware('module:M10')->name('subscription.index');

    Route::post('/subscription/plans', [SubscriptionController::class, 'storePlan'])
        ->middleware('module:M10')->name('subscription.plans.store');

    Route::patch('/subscription/plans/{plan}', [SubscriptionController::class, 'updatePlan'])
        ->middleware('module:M10')->name('subscription.plans.update');

    Route::delete('/subscription/plans/{plan}', [SubscriptionController::class, 'destroyPlan'])
        ->middleware('module:M10')->name('subscription.plans.destroy');

    Route::post('/subscription/change', [SubscriptionController::class, 'subscribe'])
        ->middleware('module:M10')->name('subscription.change');

    Route::post('/subscription/invoices/{invoice}/pay', [SubscriptionController::class, 'markInvoicePaid'])
        ->middleware('module:M10')->name('subscription.invoices.pay');

    Route::post('/subscription/methods', [SubscriptionController::class, 'storeMethod'])
        ->middleware('module:M10')->name('subscription.methods.store');

    Route::post('/subscription/methods/{method}/default', [SubscriptionController::class, 'defaultMethod'])
        ->middleware('module:M10')->name('subscription.methods.default');

    Route::delete('/subscription/methods/{method}', [SubscriptionController::class, 'destroyMethod'])
        ->middleware('module:M10')->name('subscription.methods.destroy');

    Route::get('/settings', [SettingsController::class, 'index'])
        ->middleware('module:M11')->name('settings.index');

    Route::patch('/settings/{group}', [SettingsController::class, 'update'])
        ->middleware('module:M11')->name('settings.update');

    Route::post('/settings/readiness/{step}', [SettingsController::class, 'readiness'])
        ->middleware('module:M11')->name('settings.readiness');
});

/*
 * مطابقة لوحة التصميم (2026-10-07): مسارات كل موديول الجديدة في ملفه تحت routes/modules/web/.
 * تُحمَّل بعد المسارات أعلاه، فلا تكرر مساراً ثابتاً تحت بادئة لها معامل عام (مثل /leads/{opportunity}).
 */
Route::middleware(['auth', 'verified'])->group(function () {
    foreach (glob(__DIR__.'/modules/web/*.php') ?: [] as $moduleRoutes) {
        require $moduleRoutes;
    }
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
