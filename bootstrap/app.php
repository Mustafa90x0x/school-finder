<?php

use App\Exceptions\ApiException;
use App\Exceptions\DomainRuleViolation;
use App\Exceptions\ErrorCode;
use App\Http\Api\ApiEnvelope;
use App\Http\Middleware\EnsureApiModuleAccess;
use App\Http\Middleware\EnsureApiToken;
use App\Http\Middleware\EnsureModuleAccess;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    /**
     * جدولة تحرير الحجوزات المنتهية.
     *
     * المعادلة نفسها ليست معطّلة بانتظار هذا الأمر: المقعد يعود
     * لل availability بمجرد أن يصير seat_hold_until في الماضي، فلا
     *حجزاً يبقى محسوباً. ما يتأخر هو ختم hold_expired_at وسطر
     * التدقيق — فالمطلوب يبقى «معلّقاً» في واجهة الموظف ما لم
     * يعمل الأمر. تشغيله يدوياً يترك أثره رهناً بمن ينساه.
     *
     * daily() لا كل دقيقة: التحقق يجيب بـ now() في كل استعلام، ف
     * الفحص الدوري هنا للتدقيق لا للعدّ.
     */
    ->withSchedule(function (Schedule $schedule) {
        $schedule->command('seats:expire')->dailyAt('03:15')->withoutOverlapping();

        // Repair Phase 0 (DEP-10): M07 — الباقة لا تُجدد تلقائياً؛ الحملات
        // النشطة/الموقوفة التي انقضى تاريخ نهايتها تصير «منتهية» (مُدقّقة).
        // الانتهاء بالتاريخ (end_at < اليوم)، فتشغيل يومي بعد منتصف الليل
        // يكفي. العملية متكررة الأمان: لا تمس إلا active/paused المنقضية.
        $schedule->command('ads:expire-campaigns')->dailyAt('00:10')->withoutOverlapping();
    })
    ->withMiddleware(function (Middleware $middleware) {
        /**
         * alias مستقل للـ API: نسخة الويب تردّ بصفحة Blade عند نقص
         * الصلاحية، وهي جواب بلا معنى لعميل بلا واجهة. بدون هذا
         * الفصل كان مسير /api/v1/applications يردّ HTML 403 لمن لا يملك
         * M04 بينما /leads يردّ JSON — نفس العقد، مساران.
         */
        $middleware->alias([
            'module' => EnsureModuleAccess::class,
            'api.module' => EnsureApiModuleAccess::class,
            'api.token' => EnsureApiToken::class,
            'public.org' => \App\Http\Middleware\PublicOrgPublished::class,
        ]);

        /*
         * S-0: جلسة الويب لمستخدم معطّل تُنهى في الطلب التالي.
         * مجموعة web وحدها — /api/v1 بلا جلسة ويتحقق من is_active في TokenService.
         */
        $middleware->web(append: [
            EnsureUserIsActive::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        /**
         * تحويل كل خطأ تحت /api إلى نفس الغلاف.
         *
         * القاعدة: لا يخرج استثناء من الـ API دون شكل واحد. عميل بلا
         * واجهة يقرأ حالة HTTP فقط، فأي خطأ افتراضي من Laravel
         * (HTML أو بلا كود) يكسره بلا سبب ظاهر له.
         */
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return match (true) {
                $e instanceof ApiException => ApiEnvelope::error(
                    $e->status ?: (ErrorCode::STATUS_BY_CODE[$e->errorCode] ?? 409),
                    $e,
                ),

                // قبل فرع ValidationException العام: مخالفة قاعدة العمل
                // تحمل كوداً ثابتاً (409)، والتحقق النحوي لا يحمله (422).
                $e instanceof DomainRuleViolation => ApiEnvelope::error(
                    $e->httpStatus,
                    ApiException::fromDomain($e),
                ),

                $e instanceof ValidationException => ApiEnvelope::validation($e),

                $e instanceof AuthenticationException => ApiEnvelope::unauthorized(
                    ErrorCode::UNAUTHENTICATED,
                ),

                $e instanceof AuthorizationException => ApiEnvelope::denied(ErrorCode::FORBIDDEN),

                $e instanceof ModelNotFoundException,
                $e instanceof NotFoundHttpException => ApiEnvelope::missing(),

                $e instanceof TooManyRequestsHttpException => ApiEnvelope::fail(
                    ErrorCode::RATE_LIMITED,
                    429,
                    $e->getMessage(),
                ),

                $e instanceof HttpExceptionInterface => ApiEnvelope::fail(
                    ErrorCode::MALFORMED_BODY,
                    $e->getStatusCode(),
                    $e->getMessage(),
                ),

                default => ApiEnvelope::fail(ErrorCode::SERVER_ERROR, 500),
            };
        });
    })->create();
