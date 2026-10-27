<?php

namespace App\Providers;

use App\Models\User;
use App\OpenApi\MigrationReader;
use App\OpenApi\RulesExtractor;
use App\OpenApi\SchemaInferrer;
use App\OpenApi\SpecBuilder;
use App\Services\ClamAvClient;
use App\Services\ClamAvDocumentScanner;
use App\Services\DocumentScanner;
use App\Services\PermissionScopeService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // مولّد عقد OpenAPI. تسجيله صريح لا مكتشف تلقائياً حتى لا
        // يبني أحد على صنف لا يعلم بوجوده أثناء القراءة.
        $this->app->singleton(MigrationReader::class, fn () => new MigrationReader(
            database_path('migrations'),
        ));
        $this->app->singleton(RulesExtractor::class);
        $this->app->singleton(SchemaInferrer::class);
        $this->app->singleton(SpecBuilder::class);

        // ماسح المستندات. الفحص يقرّر إن كان الملف يُفتح، فالربط
        // صريح لا مكتشف تلقائياً: صنف واحد يختار.
        $this->app->singleton(DocumentScanner::class, ClamAvDocumentScanner::class);
        $this->app->singleton(DocumentScanner::class, ClamAvDocumentScanner::class);

        $this->app->bind(ClamAvClient::class, fn () => new ClamAvClient(
            (string) config('schoolfinder.documents.clamav.host', '127.0.0.1:3310'),
            (int) config('schoolfinder.documents.clamav.timeout', 10),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);
        $this->registerModuleGates();
        $this->registerApiRateLimiters();

        // الموقع العام (واجهة ولي الأمر): مكوّنات Blade باسم schools::<component>
        // من resources/views/public/components — نفس نمط مكوّنات اللوحة العامة.
        \Illuminate\Support\Facades\Blade::anonymousComponentNamespace('public.components', 'schools');

        // M05 S03: الطلب يحفظ إصدار الرسوم المعتمد عند الإرسال.
        \App\Models\Application::observe(\App\Observers\ApplicationFeeScheduleObserver::class);
    }

    /**
     * حدود معدّل الـ API.
     *
     * مجموعة `api` في Laravel 12 تطبّق `throttle:api` تلقائياً، ولا
     * يوجد limiter باسم 'api' افتراضياً — فبلا هذا السطر يمر كل
     * طلب بلا حد على الإطلاق، وهو أسوأ من لا وجود حماية.
     */
    protected function registerApiRateLimiters(): void
    {
        RateLimiter::for('api', function (Request $request) {
            // حد عام لكل رمز، لا لكل IP: خلف NAT مشترك (مدرسة
            // واحدة) يتقاسم عشرات الموظفين عنواناً واحداً، فحدّ
            // الـIP وحده يعاقبهم على 공유 الشبكة.
            return Limit::perMinute((int) config('api.rate_limits.default', 120))
                ->by($request->user()?->id ?: $request->ip());
        });

        // المسارات الثقيلة (تقارير، تصدير) ثمنها أعلى.
        RateLimiter::for('api-heavy', function (Request $request) {
            return Limit::perMinute((int) config('api.rate_limits.heavy', 20))
                ->by($request->user()?->id ?: $request->ip());
        });

        // تسجيل الدخول والتمديد: قبل وجود رمز، فالمفتاح هو (بريد، IP).
        RateLimiter::for('auth', function (Request $request) {
            $email = strtolower((string) $request->input('email', ''));

            return Limit::perMinute((int) config('api.rate_limits.auth', 10))
                ->by(($email !== '' ? $email : 'no-email').'|'.$request->ip());
        });
    }

    /**
     * بوابات مستوى الشاشة لكل موديول (M01..M12).
     */
    protected function registerModuleGates(): void
    {
        foreach (config('schoolfinder.modules', []) as $code => $module) {
            Gate::define(PermissionScopeService::permissionKey($code, 'screen'), function (User $user) use ($code) {
                return PermissionScopeService::canViewModule($user, $code);
            });

            foreach (['record', 'link', 'export', 'document'] as $level) {
                Gate::define(PermissionScopeService::permissionKey($code, $level), function (User $user) use ($code, $level) {
                    return PermissionScopeService::can($user, $code, $level);
                });
            }
        }

        // صلاحية إدارة الإعدادات M11 — مفتاح صريح تُمنح للأدوار عند الحاجة.
        Gate::define('m11.settings.manage', function (User $user) {
            return PermissionScopeService::canKey($user, 'm11.settings.manage');
        });
    }
}