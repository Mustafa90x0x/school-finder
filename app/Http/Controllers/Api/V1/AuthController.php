<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Exceptions\ErrorCode;
use App\Http\Api\ApiEnvelope;
use App\Http\Resources\MePayload;
use App\Models\ApiToken;
use App\Models\User;
use App\Services\TokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * المصادقة (auth) — إصدار رموز واجهة برمجية وإدارتها.
 *
 * لا يوجد في هذا المشروع تسجيل دخول على الويب إطلاقاً (كل مسارات
 * web خلف auth بلا صفحة دخول)، فالواجهة البرمجية هي سطح الدخول الأول،
 * ولهذا بُنيت طبقة الرموز من الصفر بدل Sanctum.
 */
class AuthController extends ApiController
{
    public function __construct(private readonly TokenService $tokens)
    {
        // لا middleware هنا: استثناء مسارات الإصدار يُترك لتجميع
        // المسارات (routes/api.php) لا للمتحكم، حتى لا تُطبَّق حماية
        // واحدة على مجموعة وتُنسى على أخرى.
    }

    /**
     * POST /auth/login
     */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        $email = Str::lower(trim((string) $data['email']));
        $throttleKey = 'api-login:'.Str::transliterate($email).'|'.$request->ip();

        // الحد على (البريد + IP): مفتاح واحد بالريد وحده يسمح بإنكار
        // الخدمة من عنوان واحد، والمفتاح بـIP وحده يسمح بعدد لا نهائي
        // من العناوين المزروعة.
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ApiException::badRequest(ErrorCode::RATE_LIMITED, [[
                'code' => ErrorCode::RATE_LIMITED,
                'field' => 'email',
                'messages' => [__('api.errors.rate_limited', ['seconds' => $seconds])],
            ]]);
        }

        $user = User::with('organization')->where('email', $email)->first();

        // رسالة واحدة للحالتين: وجود المستخدم أو خطأ كلمة المرور
        // لا يميّزان شيئاً، وإلا صار هذا المسار اختباراً لوجود
        // العناوين (user enumeration).
        if ($user === null || ! Hash::check((string) $data['password'], (string) $user->password)) {
            RateLimiter::hit($throttleKey, 60);

            throw ApiException::unauthorized(ErrorCode::INVALID_CREDENTIALS);
        }

        // حالة الحساب تُفصح فقط بعد صحة كلمة المرور.
        if (! $user->is_active) {
            throw ApiException::forbidden(ErrorCode::ACCOUNT_INACTIVE);
        }

        if ($user->email_verified_at === null) {
            throw ApiException::forbidden(ErrorCode::EMAIL_UNVERIFIED);
        }

        if ($user->organization_id === null) {
            throw ApiException::forbidden(ErrorCode::ACCOUNT_UNSCOPED);
        }

        RateLimiter::clear($throttleKey);

        $pair = $this->tokens->issue($user, $request, $data['device_name'] ?? null);

        return ApiEnvelope::created([
            'token_type' => 'Bearer',
            'access_token' => $pair['access'][1],
            'refresh_token' => $pair['refresh'][1],
            'expires_in' => (int) config('api.token_ttl', 15) * 60,
            'refresh_expires_in' => (int) config('api.refresh_ttl', 60 * 24 * 30) * 60,
            'me' => MePayload::for($user),
        ]);
    }

    /**
     * POST /auth/refresh
     *
     * يدوّر زوج الرموز كاملاً ويُبطل القديم، فيُستخدم refresh مرة واحدة.
     */
    public function refresh(Request $request): JsonResponse
    {
        $data = $request->validate([
            'refresh_token' => ['required', 'string', 'max:255'],
        ]);

        $plain = (string) $data['refresh_token'];

        $token = $this->tokens->findByPlain($plain);

        if ($token === null) {
            throw ApiException::unauthorized(ErrorCode::REFRESH_INVALID);
        }

        $user = $token->user;

        if ($user === null) {
            throw ApiException::unauthorized(ErrorCode::REFRESH_INVALID);
        }

        $pair = $this->tokens->rotate($user, $token, $request, $token->device_name);

        return ApiEnvelope::item([
            'token_type' => 'Bearer',
            'access_token' => $pair['access'][1],
            'refresh_token' => $pair['refresh'][1],
            'expires_in' => (int) config('api.token_ttl', 15) * 60,
            'refresh_expires_in' => (int) config('api.refresh_ttl', 60 * 24 * 30) * 60,
        ]);
    }

    /**
     * POST /auth/logout — إبطال الجلسة الحالية فقط.
     */
    public function logout(Request $request): JsonResponse
    {
        /** @var ApiToken $token */
        $token = $request->attributes->get('apiToken');

        $this->tokens->revokeToken($token, 'logout');

        return ApiEnvelope::item(['message' => __('api.messages.logged_out')]);
    }

    /**
     * POST /auth/logout-all — إبطال كل الجلسات (كل الأجهزة).
     */
    public function logoutAll(Request $request): JsonResponse
    {
        $count = $this->tokens->revokeAll($request->user(), 'logout_all');

        return ApiEnvelope::item([
            'revoked_sessions' => $count,
            'message' => __('api.messages.logged_out_all'),
        ]);
    }

    /**
     * GET /auth/sessions — الأجهزة النشطة، مجمّعة حسب الجلسة.
     */
    public function sessions(Request $request): JsonResponse
    {
        $sessions = $this->tokens->sessionsFor($request->user());

        return ApiEnvelope::collection($sessions, [
            'current_session_uuid' => $request->attributes->get('apiToken')?->session_uuid,
        ]);
    }

    /**
     * DELETE /auth/sessions/{sessionUuid}
     */
    public function revokeSession(Request $request, string $sessionUuid): JsonResponse
    {
        $owned = ApiToken::where('user_id', $request->user()->id)
            ->where('session_uuid', $sessionUuid)
            ->whereNull('revoked_at')
            ->exists();

        // 404 لا 403: لا نكشف وجود جلسة لمستخدم آخر.
        if (! $owned) {
            throw ApiException::notFound(ErrorCode::NOT_FOUND, ['session_uuid' => $sessionUuid]);
        }

        ApiToken::where('user_id', $request->user()->id)
            ->where('session_uuid', $sessionUuid)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'revoked_reason' => 'user_revoked']);

        return ApiEnvelope::item(['session_uuid' => $sessionUuid]);
    }
}
