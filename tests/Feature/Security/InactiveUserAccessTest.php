<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * S-0 (docs/PDF_PAGES_1_26_AUDIT.md §6): الحساب المعطّل لا يدخل لوحة الويب،
 * والجلسة القائمة تُنهى حين يُعطَّل الحساب. سلوك /api/v1 لم يتغير.
 */
class InactiveUserAccessTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function limitedUser(): User
    {
        return User::where('email', env('SF_LIMITED_EMAIL', 'admissions@example.test'))->firstOrFail();
    }

    public function test_active_user_can_log_in_on_the_web(): void
    {
        $user = $this->limitedUser();
        $this->assertTrue($user->is_active);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect();

        $this->assertAuthenticatedAs($user);
    }

    public function test_inactive_user_cannot_log_in_on_the_web(): void
    {
        $user = $this->limitedUser();
        $user->update(['is_active' => false]);

        $this->from('/login')
            ->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => __('messages.auth.account_inactive')]);

        $this->assertGuest();
    }

    public function test_inactive_status_is_not_revealed_without_the_correct_password(): void
    {
        $user = $this->limitedUser();
        $user->update(['is_active' => false]);

        $this->from('/login')
            ->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['email' => trans('auth.failed')]);

        $this->assertGuest();
    }

    public function test_existing_session_is_terminated_when_the_user_becomes_inactive(): void
    {
        $user = $this->limitedUser();

        $this->actingAs($user)->get(route('leads.index'))->assertOk();

        // أُوقف الحساب أثناء الجلسة (TeamService::toggleMember يكتب is_active = false).
        $user->forceFill(['is_active' => false])->save();

        $this->get(route('leads.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => __('messages.auth.account_inactive')]);

        $this->assertGuest('web');
    }

    public function test_inactive_session_cannot_post_mutations(): void
    {
        $user = $this->limitedUser();
        $user->forceFill(['is_active' => false])->save();

        $this->actingAs($user)
            ->post(route('leads.store'), ['first_name' => 'X'])
            ->assertRedirect(route('login'));

        $this->assertGuest('web');
    }

    public function test_api_login_behaviour_is_unchanged_for_active_and_inactive_users(): void
    {
        $user = $this->limitedUser();

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertCreated();

        $user->update(['is_active' => false]);

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertForbidden()
            ->assertJsonPath('errors.0.code', 'account_inactive');

        // كلمة مرور خاطئة لمعطّل: 401 بلا إفصاح عن الحالة، كما كان.
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'nope'])
            ->assertUnauthorized()
            ->assertJsonPath('errors.0.code', 'invalid_credentials');
    }
}
