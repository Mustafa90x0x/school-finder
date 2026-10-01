<?php

namespace Tests\Feature\Api;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Opportunity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * اختبار السطح الخارجي للـ API: تسجيل الدخول، الرمز، العزل،
 * وصفوف أخطاء JSON. هذا لا يختبر المتحكمات — بل يتأكد أن العقد
 * الذي، ووعدنا به، موجود فعلاً من خارج العملية.
 */
class ApiAuthTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function admin(array $overrides = []): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))
            ->firstOrFail();
    }

    /** @return array<string, string> */
    private function login(?User $user = null, string $password = 'password'): array
    {
        $user ??= $this->admin();

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => Hash::check($password, $user->password) ? $password : (string) $user->password,
        ]);

        $response->assertCreated();

        return [
            'Authorization' => 'Bearer '.$response->json('data.access_token'),
            'refresh' => (string) $response->json('data.refresh_token'),
        ];
    }

    public function test_login_returns_a_token_pair_and_a_me_payload(): void
    {
        $user = $this->admin();

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.me.user.id', $user->id)
            ->assertJsonStructure([
                'data' => [
                    'token_type', 'access_token', 'refresh_token',
                    'expires_in', 'refresh_expires_in',
                    'me' => [
                        'user' => ['id', 'name', 'email', 'locale'],
                        'organization' => ['id', 'name'],
                        'roles', 'permissions', 'modules', 'admin_keys',
                    ],
                ],
            ]);

        $this->assertIsInt($response->json('data.expires_in'));
        $this->assertNotSame(
            $response->json('data.access_token'),
            $response->json('data.refresh_token'),
        );
    }

    public function test_wrong_password_is_rejected_without_revealing_account_existence(): void
    {
        $this->postJson('/api/v1/auth/login', [
            'email' => $this->admin()->email,
            'password' => 'wrong-password',
        ])->assertUnauthorized()->assertJsonPath('errors.0.code', 'invalid_credentials');

        // بريد غير موجود: نفس الكود ونفس الحالة بالضبط.
        $this->postJson('/api/v1/auth/login', [
            'email' => 'nobody@example.test',
            'password' => 'wrong-password',
        ])->assertUnauthorized()->assertJsonPath('errors.0.code', 'invalid_credentials');
    }

    public function test_protected_routes_require_a_token(): void
    {
        $this->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertJsonPath('errors.0.code', 'unauthenticated');
    }

    public function test_a_bogus_token_is_rejected(): void
    {
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer not-a-real-token'])
            ->assertUnauthorized()
            ->assertJsonPath('errors.0.code', 'unauthenticated');
    }

    public function test_me_reports_capabilities_and_branch_scope(): void
    {
        $response = $this->getJson('/api/v1/me', $this->login());

        $response->assertOk()
            ->assertJsonPath('data.user.is_super_admin', true)
            ->assertJsonStructure([
                'data' => [
                    'covers_all_branches',
                    'modules' => [
                        'M01' => ['code', 'key', 'name', 'can_open', 'required_permission', 'levels'],
                    ],
                ],
            ]);
    }

    public function test_refresh_rotates_the_pair_and_invalidates_the_old_refresh_token(): void
    {
        $user = $this->admin();
        $session = $this->login($user);

        $response = $this->postJson('/api/v1/auth/refresh', [
            'refresh_token' => $session['refresh'],
        ]);

        $response->assertOk()->assertJsonStructure(['data' => ['access_token', 'refresh_token']]);

        $newAccess = $response->json('data.access_token');
        $newRefresh = $response->json('data.refresh_token');

        $this->assertNotSame($session['refresh'], $newRefresh);

        // الرمز الجديد يعمل.
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$newAccess])->assertOk();

        // القديم لم يعد: هذا هو «لمرة واحدة» فعلياً، لا بالوثيقة فقط.
        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $session['refresh']])
            ->assertUnauthorized();
    }

    public function test_an_access_token_cannot_be_used_to_refresh(): void
    {
        // ثغرة تُغلق هنا: بدون هذا الفحص يمرّ access قصير العمر
        // إلى مسار التمديد فيمدد الجلسة بلا حد.
        $admin = $this->admin();

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertCreated();

        $this->postJson('/api/v1/auth/refresh', [
            'refresh_token' => $login->json('data.access_token'),
        ])->assertStatus(400)->assertJsonPath('errors.0.code', 'token_not_refresh');
    }

    public function test_logout_revokes_the_current_session_only(): void
    {
        $user = $this->admin();

        $first = $this->login($user);
        $second = $this->login($user);

        $this->getJson('/api/v1/auth/sessions', $second)
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->postJson('/api/v1/auth/logout', [], $first)->assertOk();

        // هذه انقبطت.
        $this->getJson('/api/v1/me', $first)->assertUnauthorized();

        // وهذه باقية: logout ليس logout-all.
        $this->getJson('/api/v1/me', $second)->assertOk();
    }

    public function test_logout_all_revokes_every_session(): void
    {
        $user = $this->admin();

        $first = $this->login($user);
        $second = $this->login($user);

        $this->postJson('/api/v1/auth/logout-all', [], $first)
            ->assertOk()
            ->assertJsonPath('data.revoked_sessions', 4);

        $this->getJson('/api/v1/me', $first)->assertUnauthorized();
        $this->getJson('/api/v1/me', $second)->assertUnauthorized();
    }

    public function test_sessions_are_grouped_per_device_not_per_token(): void
    {
        $user = $this->admin();
        $headers = $this->login($user);

        $response = $this->getJson('/api/v1/auth/sessions', $headers);

        // الجلسة الواحدة فيها access + refresh: صفّان، لكن جهاز واحد.
        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.token_count', 2)
            ->assertJsonStructure([
                'data' => [['session_uuid', 'device_name', 'last_used_at', 'expires_at', 'token_count']],
                'meta' => ['current_session_uuid'],
            ]);
    }
}
