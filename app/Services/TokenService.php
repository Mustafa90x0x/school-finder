<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Exceptions\ErrorCode;
use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * إصدار رموز الواجهة البرمجية وإدارتها (first-party).
 *
 * نموذج الرمز:
 * - access token: قصير العمر، يُرسل في ترويسة Authorization: Bearer.
 * - refresh token: طويل العمر، يُستخدم مرة واحدة فقط في كل تمديد؛
 *   التمديد يدوّر (rotates) الزوج بالكامل، فيُبطَل القديم ويُصدر جديد.
 *
 * كل رمز access يحمل session_uuid؛ التمديد يبحث عن أي رمز حي في نفس الجلسة.
 * لا يُخزَّن الرمز الأصلي إطلاقاً — فقط بصمة SHA-256.
 */
class TokenService
{
    /**
     * إصدار زوج رموز جديد لجلسة جديدة.
     *
     * @return array{access: array, refresh: array}
     */
    public function issue(User $user, Request $request, ?string $deviceName = null): array
    {
        return DB::transaction(function () use ($user, $request, $deviceName) {
            $sessionUuid = (string) Str::uuid();

            return [
                'access' => $this->mint($user, $request, $sessionUuid, 'access', $deviceName, (int) config('api.token_ttl', 15)),
                'refresh' => $this->mint($user, $request, $sessionUuid, 'refresh', $deviceName, (int) config('api.refresh_ttl', 60 * 24 * 30)),
            ];
        });
    }

    /**
     * تمديد جلسة قائمة: يدوّر access ويُبطل refresh المستخدَم.
     *
     * @return array{access: array, refresh: array}
     *
     * @throws ApiException
     */
    public function rotate(User $user, ApiToken $refreshToken, Request $request, ?string $deviceName = null): array
    {
        // شرط أمني أساسي: لا يُقبل إلا refresh.
        // بدون هذا الشرط يمرّر عميل access token قصير العمر إلى
        // /auth/refresh فيمدّد جلسة بلا حد، فيتحوّل الرمز القصير
        // إلى مفتاح تجديد دائم بخطوة واحدة.
        if (! $refreshToken->isRefresh()) {
            throw ApiException::badRequest(ErrorCode::TOKEN_NOT_REFRESH);
        }

        if (! $refreshToken->isActive()) {
            throw ApiException::unauthorized(ErrorCode::TOKEN_EXPIRED);
        }

        if ($refreshToken->user_id !== $user->id) {
            throw ApiException::unauthorized(ErrorCode::TOKEN_MISMATCH);
        }

        return DB::transaction(function () use ($user, $refreshToken, $request, $deviceName) {
            $sessionUuid = $refreshToken->session_uuid;

            // إبطال كل رموز هذه الجلسة: التمديد لمرة واحدة.
            ApiToken::where('session_uuid', $sessionUuid)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'revoked_reason' => 'rotated']);

            return [
                'access' => $this->mint($user, $request, $sessionUuid, 'access', $deviceName, (int) config('api.token_ttl', 15)),
                'refresh' => $this->mint($user, $request, $sessionUuid, 'refresh', $deviceName, (int) config('api.refresh_ttl', 60 * 24 * 30)),
            ];
        });
    }

    /**
     * حلّ Bearer token إلى مستخدم صالح.
     *
     * ملاحظة أمنية: أي فشل يعيد null (ولا يميّز السبب)، حتى لا يُستخدم
     * هذا المسار ك oracle لاختبار صحة الرموز.
     */
    public function resolve(Request $request): ?array
    {
        $plain = $this->bearer($request);

        if ($plain === null) {
            return null;
        }

        $token = ApiToken::where('token_hash', $this->hash($plain))->first();

        if ($token === null || ! $token->isActive()) {
            return null;
        }

        $user = $token->user;

        // الرمز حيّ لكن المستخدم أُلغي/حُذف: يُبطَل الرمز فوراً.
        if ($user === null || ! $user->is_active) {
            $token->revoke('user_inactive');

            return null;
        }

        $token->markUsed();

        return ['user' => $user, 'token' => $token];
    }

    /** إبطال رمز واحد (تسجيل خروج). */
    public function revokeToken(ApiToken $token, ?string $reason = null): void
    {
        $token->revoke($reason ?? 'logout');
    }

    /** إبطال كل رموز المستخدم (تسجيل خروج من كل الأجهزة). */
    public function revokeAll(User $user, ?string $reason = null): int
    {
        return ApiToken::where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'revoked_reason' => $reason ?? 'revoke_all']);
    }

    /**
     * جلسات المستخدم النشطة مجمّعة حسب session_uuid.
     *
     * لا تُعاد صفوف الرموز كما هي: الجلسة الواحدة لها صفّان
     * (access + refresh)، فإعادتهما كجلستين تضاعف عدد الأجهزة
     * على العميل ويجعل «إبطال هذه الجلسة» غير مفهوم.
     *
     * @return \Illuminate\Support\Collection<int, object>
     */
    public function sessionsFor(User $user)
    {
        $rows = ApiToken::where('user_id', $user->id)
            ->active()
            ->orderByDesc('last_used_at')
            ->orderByDesc('id')
            ->get(['id', 'uuid', 'session_uuid', 'name', 'device_name', 'ip_address', 'user_agent', 'last_used_at', 'expires_at', 'created_at']);

        $sessions = [];

        foreach ($rows as $row) {
            $key = (string) $row->session_uuid;

            if (! isset($sessions[$key])) {
                $sessions[$key] = [
                    'session_uuid' => $key,
                    'device_name' => $row->device_name,
                    'ip_address' => $row->ip_address,
                    'user_agent' => $row->user_agent,
                    'last_used_at' => $row->last_used_at,
                    'created_at' => $row->created_at,
                    // أطول صلاحية في الجلسة هي عمر الجلسة كلها.
                    'expires_at' => $row->expires_at,
                    'token_count' => 0,
                ];
            }

            $sessions[$key]['token_count']++;

            if ($row->expires_at !== null && ($sessions[$key]['expires_at'] === null || $row->expires_at > $sessions[$key]['expires_at'])) {
                $sessions[$key]['expires_at'] = $row->expires_at;
            }

            if ($row->last_used_at !== null && ($sessions[$key]['last_used_at'] === null || $row->last_used_at > $sessions[$key]['last_used_at'])) {
                $sessions[$key]['last_used_at'] = $row->last_used_at;
            }
        }

        return collect($sessions)->values();
    }

    /** البحث عن رمز بالنص الصريح (لمسار التمديد فقط). */
    public function findByPlain(string $plain): ?ApiToken
    {
        return ApiToken::where('token_hash', $this->hash($plain))->first();
    }

    /* ------------------------------------------------------------------ */

    /** استخراج الرمز من ترويسة Authorization. */
    public function bearer(Request $request): ?string
    {
        $header = (string) $request->header('Authorization', '');

        if (! Str::startsWith($header, 'Bearer ')) {
            return null;
        }

        $value = trim(Str::substr($header, 7));

        return $value === '' ? null : $value;
    }

    public function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }

    /**
     * إنشاء رمز واحد وإرجاع (السجل، النص الصريح).
     *
     * @return array{0: ApiToken, 1: string}
     */
    private function mint(User $user, Request $request, string $sessionUuid, string $type, ?string $deviceName, int $ttlMinutes): array
    {
        $plain = $type . '_' . Str::random(80);

        $token = ApiToken::create([
            'user_id' => $user->id,
            'token_hash' => $this->hash($plain),
            'uuid' => (string) Str::uuid(),
            'session_uuid' => $sessionUuid,
            'name' => $type,
            'device_name' => $deviceName ? Str::limit($deviceName, 120, '') : null,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 255, ''),
            'expires_at' => $ttlMinutes > 0 ? now()->addMinutes($ttlMinutes) : null,
        ]);

        return [$token, $plain];
    }
}
