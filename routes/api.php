<?php

use App\Http\Controllers\Api\V1\ActivityController;
use App\Http\Controllers\Api\V1\ApplicationController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CampaignController;
use App\Http\Controllers\Api\V1\CommsController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\LeadController;
use App\Http\Controllers\Api\V1\LeadCrmController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\SeatController;
use App\Http\Controllers\Api\V1\SettingController;
use App\Http\Controllers\Api\V1\SubscriptionController;
use App\Http\Controllers\Api\V1\TeamController;
use App\Http\Controllers\Api\V1\VisitController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| /api/v1
|--------------------------------------------------------------------------
|
| السطح الوحيد للواجهة البرمجية. كل ما تحت /api صار غير مرئي
| على الويب: الجلسات Blade والـ API لا يتشاركان وسط حالة.
|
| المصادقة: رمز first-party في ترويسة Authorization. المسارات
| المصدَرة للرموز (auth/*) وحدها بلا رمز — لا من مجموعة api.auth
| حتى لا يعتمد ذلك على استثناء يسهل نسيانه عند إضافة مسار.
|
*/

Route::prefix('v1')->name('api.v1.')->group(function () {

    /* المصادقة — بلا رمز. */
    Route::prefix('auth')->name('auth.')->group(function () {
        Route::post('login', [AuthController::class, 'login'])
            ->middleware('throttle:auth')
            ->name('login');

        Route::post('refresh', [AuthController::class, 'refresh'])
            ->middleware('throttle:auth')
            ->name('refresh');
    });

    /* كل ما عداه يتطلب رمزاً صالحاً. */
    Route::middleware('api.token')->group(function () {

        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('auth/logout-all', [AuthController::class, 'logoutAll'])->name('auth.logout-all');
        Route::get('auth/sessions', [AuthController::class, 'sessions'])->name('auth.sessions');
        Route::delete('auth/sessions/{sessionUuid}', [AuthController::class, 'revokeSession'])
            ->name('auth.sessions.destroy');

        Route::get('me', [MeController::class, 'show'])->name('me');
        Route::get('me/capabilities', [MeController::class, 'capabilities'])->name('me.capabilities');
        Route::get('me/branches', [MeController::class, 'branches'])->name('me.branches');
        Route::get('me/catalog', [MeController::class, 'catalog'])->name('me.catalog');

        /*
         * M01 — لوحة المعلومات.
         *
         * تحت api.module:M01 كبقية الموديولات: m01.screen مفتاح
         * مزروع وممنوح للدورين النظاميين، والوحيد الذي كان بلا بوابة
         * شاشة. اللوحة صارت تحمل أرقاماً حقيقية (لا هيكلاً فارغاً كأن
         * لوحة الويب)، فبقيت مفتوحةً لكل مستخدم بصلاحية m02 دون
         * m01 — تسريب عدّادات لموديول لم يُمنح حق رؤيته.
         */
        Route::prefix('dashboard')->name('dashboard.')
            ->middleware('api.module:M01')->group(function () {
            Route::get('/', [DashboardController::class, 'index'])->name('index');
            Route::get('kpis', [DashboardController::class, 'kpisOnly'])->name('kpis');
            Route::get('overview', [DashboardController::class, 'overview'])->name('overview');
        });

        /* M02 — الفرص. */
        Route::prefix('leads')->name('leads.')->middleware('api.module:M02')->group(function () {
            Route::get('/', [LeadController::class, 'index'])->name('index');
            Route::post('/', [LeadController::class, 'store'])->name('store');
            Route::get('filters', [LeadController::class, 'filters'])->name('filters');
            Route::post('bulk', [LeadController::class, 'bulk'])->name('bulk');

            Route::get('{id}', [LeadController::class, 'show'])->whereNumber('id')->name('show');
            Route::patch('{id}', [LeadController::class, 'update'])->whereNumber('id')->name('update');
            Route::post('{id}/status', [LeadController::class, 'status'])->whereNumber('id')->name('status');
            Route::get('{id}/inquiries', [LeadController::class, 'inquiries'])->whereNumber('id')->name('inquiries.index');
            Route::post('{id}/inquiries', [LeadController::class, 'storeInquiry'])->whereNumber('id')->name('inquiries.store');

            /* M02 Phase 2 (مضاف) — CRM والمهام ومعالجة الاستفسارات. */
            Route::get('overview', [LeadCrmController::class, 'overview'])->name('overview');
            Route::get('tasks', [LeadCrmController::class, 'tasksIndex'])->name('tasks.index');
            Route::get('campaign-results', [LeadCrmController::class, 'campaignResults'])->name('campaign_results');
            Route::post('{id}/stage', [LeadCrmController::class, 'stage'])->whereNumber('id')->name('stage');
            Route::post('{id}/ready', [LeadCrmController::class, 'ready'])->whereNumber('id')->name('ready');
            Route::post('{id}/close', [LeadCrmController::class, 'close'])->whereNumber('id')->name('close');
            Route::post('{id}/reopen', [LeadCrmController::class, 'reopen'])->whereNumber('id')->name('reopen');
            Route::post('{id}/assign', [LeadCrmController::class, 'assign'])->whereNumber('id')->name('assign');
            Route::post('{id}/assign-me', [LeadCrmController::class, 'assignMe'])->whereNumber('id')->name('assign_me');
            Route::get('{id}/notes', [LeadCrmController::class, 'notes'])->whereNumber('id')->name('notes.index');
            Route::post('{id}/notes', [LeadCrmController::class, 'storeNote'])->whereNumber('id')->name('notes.store');
            Route::post('{id}/application/start', [LeadCrmController::class, 'startApplication'])
                ->whereNumber('id')->middleware('api.module:M04')->name('application.start');
            Route::get('{id}/tasks', [LeadCrmController::class, 'leadTasks'])->whereNumber('id')->name('tasks.lead');
            Route::post('{id}/tasks', [LeadCrmController::class, 'storeTask'])->whereNumber('id')->name('tasks.store');
            Route::post('{id}/tasks/{task}/{action}', [LeadCrmController::class, 'taskAction'])
                ->whereNumber(['id', 'task'])->whereIn('action', ['start', 'complete', 'postpone', 'cancel'])->name('tasks.action');
            Route::post('{id}/inquiries/{inquiry}/{action}', [LeadCrmController::class, 'inquiryAction'])
                ->whereNumber(['id', 'inquiry'])->whereIn('action', ['assign', 'assign-me', 'start', 'reply', 'close', 'reopen'])->name('inquiries.action');
        });

        /* M03 — الزيارات. اختيارية في المسار، فلا تفترض فرصةً واحدة. */
        Route::prefix('visits')->name('visits.')->middleware('api.module:M03')->group(function () {
            Route::get('/', [VisitController::class, 'index'])->name('index');
            Route::post('/', [VisitController::class, 'store'])->name('store');
            Route::get('filters', [VisitController::class, 'filters'])->name('filters');

            Route::get('{id}', [VisitController::class, 'show'])->whereNumber('id')->name('show');
            Route::patch('{id}/confirm', [VisitController::class, 'confirm'])->whereNumber('id')->name('confirm');
            Route::patch('{id}/complete', [VisitController::class, 'complete'])->whereNumber('id')->name('complete');
            Route::patch('{id}/cancel', [VisitController::class, 'cancel'])->whereNumber('id')->name('cancel');
        });

        /* M04 — الطلبات. القرار/الحجز/التسجيل أعمدة لا كيانات. */
        Route::prefix('applications')->name('applications.')->middleware('api.module:M04')->group(function () {
            Route::get('/', [ApplicationController::class, 'index'])->name('index');
            Route::post('/', [ApplicationController::class, 'store'])->name('store');
            Route::get('filters', [ApplicationController::class, 'filters'])->name('filters');

            Route::get('{id}', [ApplicationController::class, 'show'])->whereNumber('id')->name('show');
            Route::patch('{id}', [ApplicationController::class, 'update'])->whereNumber('id')->name('update');
            Route::patch('{id}/status', [ApplicationController::class, 'status'])->whereNumber('id')->name('status');
            Route::get('{id}/decision', [ApplicationController::class, 'showDecision'])->whereNumber('id')->name('decision.show');
            Route::post('{id}/decision', [ApplicationController::class, 'decision'])->whereNumber('id')->name('decision.store');
            Route::post('{id}/interviews', [ApplicationController::class, 'storeInterview'])->whereNumber('id')->name('interviews.store');
            Route::patch('{id}/documents/{document}', [ApplicationController::class, 'updateDocument'])
                ->whereNumber(['id', 'document'])->name('documents.update');

            /*
             * ملفات المستند (P1.7).
             *
             * تحت /file لا تحت /documents/{id}/file مكرّراً: المستند
             * نفسه له مسار حالته، والملف مورد فرعي له. فصلهما يمنع
             * أن تتصادم «تحديث الحالة» مع «رفع الملف» في فعل واحد.
             *
             * multipart لا JSON: المرفقات لا تُمرَّر في جسم JSON
             * وأي عميل آخر من routeos لا يقرأها.
             */
            Route::get('{id}/documents/{document}/file', [ApplicationController::class, 'documentFileUrl'])
                ->whereNumber(['id', 'document'])->name('documents.file.url');
            Route::post('{id}/documents/{document}/file', [ApplicationController::class, 'storeDocumentFile'])
                ->whereNumber(['id', 'document'])->name('documents.file.store');
            Route::delete('{id}/documents/{document}/file', [ApplicationController::class, 'destroyDocumentFile'])
                ->whereNumber(['id', 'document'])->name('documents.file.destroy');
        });

        /* M05 — المقاعد والرسوم. SeatService مرجع المعادلة. */
        Route::prefix('seats')->name('seats.')->middleware('api.module:M05')->group(function () {
            Route::get('/', [SeatController::class, 'index'])->name('index');
            Route::get('filters', [SeatController::class, 'filters'])->name('filters');

            Route::post('capacities', [SeatController::class, 'storeCapacity'])->name('capacities.store');
            Route::patch('capacities/{id}', [SeatController::class, 'updateCapacity'])->whereNumber('id')->name('capacities.update');

            Route::post('fees', [SeatController::class, 'storeFee'])->name('fees.store');

            // مسار مورد لا RPC: /seats/register/{application} في الويب
            // فعل داخل مسار (انظر P1.9 في API_AUDIT).
            Route::post('applications/{id}/register', [SeatController::class, 'register'])
                ->whereNumber('id')->name('register');
        });

        /* M12 — التواصل. القالب يُعتمد قبل الإرسال؛ التسليم أحادي الاتجاه. */
        Route::prefix('communications')->name('communications.')
            ->middleware('api.module:M12')->group(function () {
                Route::get('/', [CommsController::class, 'index'])->name('index');
                Route::get('filters', [CommsController::class, 'filters'])->name('filters');

// القناة بمعرّف لا بمفتاح: المفتاح مجموعة محدّدة لا
            // يُنشأ، والصف يُنشأ عند أول تبديل.
            Route::get('channels/{id}', [CommsController::class, 'showChannel'])->whereNumber('id')->name('channels.show');
            Route::patch('channels/{id}', [CommsController::class, 'toggleChannel'])->whereNumber('id')->name('channels.update');

/*
             * ضبط قناة بالمفتاح (C-M12-1).
             *
             * `PATCH /channels/{id}` يترك القناة غير المهيأة بلا
             * أي طريق: صفّها لم يُنشأ بعد، فهي تُعاد من تبويب
             * القنوات بـ`id: null` فلا معرّف يُرقَّع. وتخمين
             * المعرّف من المفتاح أو من ترتيب القائمة يعدّل قناة
             * أخرى — فالمسار بالمفتاح هنا تطبيق لمبدأ «المعرّف لا
             * يُخمَّن» لا نقضٌ له: حين لا مورّد بعد، يُنشأ
             * بالمفتاح المعلوم لا بمعرّف مخترع.
             *
             * PUT لا POST لأن الطلب يجعل الحالة المطلوبة مهما
             * تكرر، و201 على الاستدعاء الثاني يكذب.
             */
            Route::put('channels/{key}', [CommsController::class, 'configureChannel'])->name('channels.configure');

            Route::get('templates/{id}', [CommsController::class, 'showTemplate'])->whereNumber('id')->name('templates.show');
            Route::post('templates', [CommsController::class, 'storeTemplate'])->name('templates.store');
            Route::post('templates/{id}/approve', [CommsController::class, 'approveTemplate'])->whereNumber('id')->name('templates.approve');

            // سحب الاعتماد (C-M12-4): اعتماد بلا تراجع يجعل
            // التصحيح داخل التطبيق مستحيلاً — القالب الخاطئ
            // يبقى معتمداً حتى يُحذف أو يُعدَّل من الويب.
            Route::delete('templates/{id}/approval', [CommsController::class, 'revokeTemplateApproval'])
                ->whereNumber('id')->name('templates.approval.revoke');

                Route::get('deliveries/{id}', [CommsController::class, 'showDelivery'])->whereNumber('id')->name('deliveries.show');
                Route::patch('deliveries/{id}', [CommsController::class, 'updateDeliveryStatus'])->whereNumber('id')->name('deliveries.update');

                Route::post('send', [CommsController::class, 'send'])->name('send');
            });

        /*
         * M09 — الفريق والصلاحيات.
         *
         * لا مسار «تبديل» لأعضاء: POST /toggle بلا جسم رمية نردّ،
         * وطلبان متزامنان يقلبان بعضهما. الحالة مطلقة في
         * PATCH /members/{id} إلى جانب بقية حقول العضو.
         *
         * لا GET بالمعرّف: لا صفحة عرض فردية في الويب، والقائمة
         * تحمل كل ما يحتاجه العميل.
         */
        Route::prefix('team')->name('team.')
            ->middleware('api.module:M09')->group(function () {
                Route::get('/', [TeamController::class, 'index'])->name('index');
                Route::get('filters', [TeamController::class, 'filters'])->name('filters');

                Route::post('members', [TeamController::class, 'storeMember'])->name('members.store');
                Route::patch('members/{id}', [TeamController::class, 'updateMember'])->whereNumber('id')->name('members.update');
                Route::post('members/{id}/password', [TeamController::class, 'resetMemberPassword'])
                    ->whereNumber('id')->name('members.password');

                Route::post('roles', [TeamController::class, 'storeRole'])->name('roles.store');
                Route::patch('roles/{id}', [TeamController::class, 'updateRole'])->whereNumber('id')->name('roles.update');
                // استبدال كامل لا إضافة: المفتاح هو القائمة كلها.
                Route::put('roles/{id}/permissions', [TeamController::class, 'syncRolePermissions'])
                    ->whereNumber('id')->name('roles.permissions');
                Route::delete('roles/{id}', [TeamController::class, 'destroyRole'])->whereNumber('id')->name('roles.destroy');

                Route::post('scopes', [TeamController::class, 'storeScope'])->name('scopes.store');
                Route::patch('scopes/{id}', [TeamController::class, 'updateScope'])->whereNumber('id')->name('scopes.update');
                Route::delete('scopes/{id}', [TeamController::class, 'destroyScope'])->whereNumber('id')->name('scopes.destroy');
            });

        /*
         * M10 — الاشتراك والفوترة.
         *
         * الفاتورة تُحال بحالتها المطلقة لا بمسار «ادفع» بلا جسم:
         * /invoices/{id}/pay فعل واحد لا يتغيّر، فحقل الحالة يجعل
         * إضافة حالة «متعثر» لاحقاً لا تستلزم مساراً جديداً.
         */
        Route::prefix('subscription')->name('subscription.')
            ->middleware('api.module:M10')->group(function () {
                Route::get('/', [SubscriptionController::class, 'index'])->name('index');
                Route::get('filters', [SubscriptionController::class, 'filters'])->name('filters');

                Route::post('plans', [SubscriptionController::class, 'storePlan'])->name('plans.store');
                Route::patch('plans/{id}', [SubscriptionController::class, 'updatePlan'])->whereNumber('id')->name('plans.update');
                Route::delete('plans/{id}', [SubscriptionController::class, 'destroyPlan'])->whereNumber('id')->name('plans.destroy');

                Route::post('subscribe', [SubscriptionController::class, 'subscribe'])->name('subscribe');

                /*
                 * الإلغاء (C-M10-3).
                 *
                 * `POST /subscribe` كان الطريق الوحيد: تغيير الخطة
                 * يُغلق القديم ويفتح الجديد، فمن يريد التوقف لا
                 * خطة ينتقل إليها.
                 *
                 * بلا معرّف في المسار لأنه يخصّ اشتراك المؤسسة
                 * الجاري، لا اشتراكاً بعينه. قبول معرّف كان
                 * سيتيح إلغاء صفّ منتهٍ فيعيد 200 ويبدو كأنه
                 * أوقف شيئاً قائماً.
                 */
                Route::post('cancel', [SubscriptionController::class, 'cancel'])->name('cancel');

                /*
                 * تفاصيل مفرد (C-M10-1).
                 *
                 * بقية وحدات المشروع تكفيها القوائم، لكن الفاتورة
                 * ووسيلة الدفع يُفتحان في العزل: تدقيق على الدفع
                 * خارج الشاشة، أو عرض بعد إبطال وسيلة. الرقم
                 * وحده لا يعيد شيئاً.
                 */
                Route::get('invoices/{id}', [SubscriptionController::class, 'showInvoice'])->whereNumber('id')->name('invoices.show');
                Route::patch('invoices/{id}', [SubscriptionController::class, 'updateInvoice'])->whereNumber('id')->name('invoices.update');

                Route::get('methods/{id}', [SubscriptionController::class, 'showMethod'])->whereNumber('id')->name('methods.show');
                Route::post('methods', [SubscriptionController::class, 'storeMethod'])->name('methods.store');
                Route::put('methods/{id}/default', [SubscriptionController::class, 'defaultMethod'])->whereNumber('id')->name('methods.default');
                Route::delete('methods/{id}', [SubscriptionController::class, 'destroyMethod'])->whereNumber('id')->name('methods.destroy');
            });

        /*
         * M07 — الحملات الإعلانية.
         *
         * لا مسارات المعالج المرقّمة بالخطوات: الحقول كلها أعمدة
         * على صفٍّ واحد، وPOST واحد يبني المسودة. والحالة حقل
         * مطلق (PATCH /{id}/status) بدل خمسة أفعال في المسار:
         * launch/pause/resume/end/archive ثنائية على خمسة، فالهدف
         * من كل فعل يحدّده من أين وإلى أين.
         */
        Route::prefix('campaigns')->name('campaigns.')
            ->middleware('api.module:M07')->group(function () {
                Route::get('/', [CampaignController::class, 'index'])->name('index');
                Route::get('filters', [CampaignController::class, 'filters'])->name('filters');

                Route::post('/', [CampaignController::class, 'store'])->name('store');

                Route::get('{id}', [CampaignController::class, 'show'])->whereNumber('id')->name('show');
                Route::patch('{id}', [CampaignController::class, 'update'])->whereNumber('id')->name('update');
                Route::patch('{id}/status', [CampaignController::class, 'updateStatus'])->whereNumber('id')->name('status');
                Route::delete('{id}', [CampaignController::class, 'destroy'])->whereNumber('id')->name('destroy');

                // معالج الويب (M07 S03…S05): الباقة والجدولة والدفع، الأيام المحجوزة،
                // شروط الإطلاق، وصورة الإعلان (multipart لا JSON).
                Route::put('{id}/package', [CampaignController::class, 'package'])->whereNumber('id')->name('package');
                Route::get('{id}/booked-days', [CampaignController::class, 'bookedDays'])->whereNumber('id')->name('booked_days');
                Route::get('{id}/launch-checks', [CampaignController::class, 'launchChecks'])->whereNumber('id')->name('launch_checks');
                Route::get('{id}/image', [CampaignController::class, 'image'])->whereNumber('id')->name('image');
                Route::post('{id}/image', [CampaignController::class, 'storeImage'])->whereNumber('id')->name('image.store');
                Route::delete('{id}/image', [CampaignController::class, 'destroyImage'])->whereNumber('id')->name('image.destroy');

                // الإسناد مورد فرعي: POST تُسند، DELETE تفكّ.
                Route::post('{id}/attribution', [CampaignController::class, 'attribute'])->whereNumber('id')->name('attribution.store');
                Route::delete('{id}/attribution', [CampaignController::class, 'unattribute'])->whereNumber('id')->name('attribution.destroy');
            });

/*
         * M08 — التقارير والتحليلات. قراءة صرفة: تبويبات لا
         * كتابة، ومفتاح m08.screen وحده.
         */
        Route::prefix('reports')->name('reports.')
            ->middleware('api.module:M08')->group(function () {
            Route::get('/', [ReportController::class, 'index'])->name('index');
            Route::get('tabs', [ReportController::class, 'tabs'])->name('tabs');

            /*
             * قوائم الاختيار وأبعاد كل تبويب (C-M08-1).
             *
             * `index` يردّ معاملاته في `meta.accepted_parameters`
             * لكل استجابة — وهو صحيح للتوثيق لكنه لا يصلح لبناء
             * ورقة تصفية: الورقة تُفتح قبل أول طلب، فلا استجابة
             * بعد لئن تقرأ منها. من هنا صارت أبعاد التبويب
             * وقوائم الاختيار نقطة مستقلة.
             */
            Route::get('filters', [ReportController::class, 'filters'])->name('filters');
        });

        /*
         * M11 — الإعدادات. تحت api.module:M11 للقراءة (m11.screen)،
         * والكتابة تتحقق من m11.settings.manage داخل المتحكم: مستوى
         * مستقل لا يشتقه permissionKey(module, level)، فبmiddleware
         * واحد كان سيمنع القارئ أو يسمح الكاتب بلا فحص أدقّ.
         */
        Route::prefix('settings')->name('settings.')
            ->middleware('api.module:M11')->group(function () {
                Route::get('/', [SettingController::class, 'index'])->name('index');
                Route::get('groups', [SettingController::class, 'groups'])->name('groups');

                // readiness قبل {group}: لو جاء بعده لابتلع PUT
                // /settings/readiness/{id} الخطوةَ كمجموعة.
                Route::get('readiness', [SettingController::class, 'readiness'])->name('readiness.index');
                Route::post('readiness/{id}', [SettingController::class, 'toggleReadiness'])
                    ->whereNumber('id')->name('readiness.store');

                // PUT لا PATCH: updateGroup يستبدل المجموعة كاملة،
                // فأي حقل لا يُرسل يعود لافتراضه. PATCH وعدٌ
                // بدمج جزئي لا يفي به.
                Route::put('{group}', [SettingController::class, 'update'])->name('update');
            });

        /*
         * M06 — ملف المؤسسة. مفردة لا 'organization': المورد
         * نفسه، ومعرّفه من الرمز لا من المسار. لا مسار
         * GET /organization/{id} ثم: لا وجود لمؤسسة ثانية تُقرأ
         * من رمز، ومسار بمعرّف ما هو إلا طريق لعبور العزل.
         */
        Route::prefix('organization')->name('organization.')
            ->middleware('api.module:M06')->group(function () {
                Route::get('/', [OrganizationController::class, 'index'])->name('index');
                Route::get('filters', [OrganizationController::class, 'filters'])->name('filters');

                Route::put('profile', [OrganizationController::class, 'updateProfile'])->name('profile.update');

                Route::get('branches/{id}', [OrganizationController::class, 'showBranch'])->whereNumber('id')->name('branches.show');
                Route::post('branches', [OrganizationController::class, 'storeBranch'])->name('branches.store');
                Route::patch('branches/{id}', [OrganizationController::class, 'updateBranch'])->whereNumber('id')->name('branches.update');

                Route::get('programs/{id}', [OrganizationController::class, 'showProgram'])->whereNumber('id')->name('programs.show');
                Route::post('programs', [OrganizationController::class, 'storeProgram'])->name('programs.store');
                Route::patch('programs/{id}', [OrganizationController::class, 'updateProgram'])->whereNumber('id')->name('programs.update');

                Route::get('facilities/{id}', [OrganizationController::class, 'showFacility'])->whereNumber('id')->name('facilities.show');
                Route::post('facilities', [OrganizationController::class, 'storeFacility'])->name('facilities.store');
                Route::patch('facilities/{id}', [OrganizationController::class, 'updateFacility'])->whereNumber('id')->name('facilities.update');

                Route::get('media/{id}', [OrganizationController::class, 'showMedia'])->whereNumber('id')->name('media.show');
                Route::post('media', [OrganizationController::class, 'storeMedia'])->name('media.store');
                Route::delete('media/{id}', [OrganizationController::class, 'destroyMedia'])->whereNumber('id')->name('media.destroy');

                Route::get('reviews/{id}', [OrganizationController::class, 'showReview'])->whereNumber('id')->name('reviews.show');
                Route::post('reviews', [OrganizationController::class, 'storeReview'])->name('reviews.store');
                Route::patch('reviews/{id}/status', [OrganizationController::class, 'updateReviewStatus'])->whereNumber('id')->name('reviews.status');

                Route::get('followers/{id}', [OrganizationController::class, 'showFollower'])->whereNumber('id')->name('followers.show');
                Route::post('followers', [OrganizationController::class, 'storeFollower'])->name('followers.store');
                Route::delete('followers/{id}', [OrganizationController::class, 'destroyFollower'])->whereNumber('id')->name('followers.destroy');

                Route::post('submit-review', [OrganizationController::class, 'submitReview'])->name('submit_review');
                Route::post('publish', [OrganizationController::class, 'publish'])->name('publish');
                Route::post('unpublish', [OrganizationController::class, 'unpublish'])->name('unpublish');
                Route::get('publish-log/{id}', [OrganizationController::class, 'showPublishLog'])->whereNumber('id')->name('publish_log.show');
            });

        /*
         * سجل النشاط — خارج الموديولات.
         *
         * ليس تحت أي M: جدول `audit_logs` واحد لكل الموديولات،
         * فإسكانه تحت واحد منها يعني أن بقية الموديولات بلا
         * سجل. والصلاحية `m09.audit.view` مفتاح مفرد لا بوابة
         * موديول — قراءة الجدول كله صلاحية مدير واحد.
         *
         * ويمرّ تحت لا شيء آخر: لا يُحجب بمن يملك M09 ولا يُفتح
         * لمن لا يملكه. المفتاح هو الحَكَم.
         */
        // مطابقة لوحة التصميم (2026-10-07): مسارات الموديولات الجديدة في routes/modules/api/ (داخل api.token).
        foreach (glob(__DIR__.'/modules/api/*.php') ?: [] as $moduleRoutes) {
            require $moduleRoutes;
        }

        Route::prefix('activity')->name('activity.')->group(function () {
            Route::get('/', [ActivityController::class, 'index'])->name('index');

            Route::get('{entityType}/{entityId}', [ActivityController::class, 'timeline'])
                ->whereNumber('entityId')->name('timeline');
        });
    });
});
