<?php

namespace App\Http\Middleware;

use App\Exceptions\ErrorCode;
use App\Http\Api\ApiEnvelope;
use App\Services\TokenService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * مصادقة رمز الـ API.
 *
 * يعزّض المستخدم على الطلب بعد التحقق من Bearer token، تماماً كما يفعل
 * middleware "auth" مع الجلسة — لكن مع 401 دائماً بدل تحويل 302 إلى /login.
 *
 * لا يميّز بين «رمز غير موجود» و«رمز منتهٍ» و«رمز ملغى»: كلها 401
 * بالرود نفسه، حتى لا يتحوّل المسار إلى oracle لاختبار صحة الرموز.
 */
class EnsureApiToken
{
    public function __construct(private TokenService $tokens)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $resolved = $this->tokens->resolve($request);

        if ($resolved === null) {
            return $this->challenge($request, ErrorCode::UNAUTHENTICATED);
        }

        $user = $resolved['user'];
        $token = $resolved['token'];

        // مستخدم بلا مؤسسة: رمز حيّ لكن لا يوجد مستأجر يمكن التنقّل داخله.
        // نرفض هنا بدل ترك العميل يتقابل مع 403 على كل موديول.
        if ($user->organization_id === null) {
            return $this->challenge($request, ErrorCode::ACCOUNT_UNSCOPED);
        }

        if (config('api.require_verified_email', true) && $user->email_verified_at === null) {
            return $this->challenge($request, ErrorCode::EMAIL_UNVERIFIED);
        }

        // الرمز على الطلب لا على النموذج: تعديل نموذج المستخدم
        // هنا يلوّثه ويظهر في أي تصريف لاحق له. المتحكم
        // (تسجيل الخروج، الجلسات) يقرؤه من الطلب.
        $request->attributes->set('apiToken', $token);

        \Illuminate\Support\Facades\Auth::setUser($user);

        $request->setUserResolver(fn () => $user);

        return $next($request);
    }

    private function challenge(Request $request, string $code): Response
    {
        $response = ApiEnvelope::fail(
            $code,
            ErrorCode::STATUS_BY_CODE[$code] ?? 401,
            ApiEnvelope::messageFor($code),
        );

        return $response->header('WWW-Authenticate', 'Bearer realm="api", error="' . $code . '"');
    }
}
