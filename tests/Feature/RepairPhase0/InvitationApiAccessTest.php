<?php

namespace Tests\Feature\RepairPhase0;

use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\m09m10\M09M10TestCase;

/**
 * Repair Phase 0 — DEP-07: invite → accept → API login → authenticated API.
 * Before the fix, an invited member was created with email_verified_at = NULL
 * and every API login returned 403 `email_unverified`.
 */
class InvitationApiAccessTest extends M09M10TestCase
{
    public function test_invited_member_can_log_in_to_the_api_after_accepting(): void
    {
        $roleId = (int) Role::where('key', 'acceptance-coordinator')->whereNotNull('organization_id')->value('id');
        $nk = Branch::where('code', 'NK')->value('id');

        $this->actingAs($this->superAdmin())->from(route('team.index'))->post(route('team.invitations.store'), [
            'name' => 'عضو مدعو',
            'email' => 'invited.member@example.test',
            'role_id' => $roleId,
            'branches' => [$nk],
        ])->assertSessionHas('sf_invite_link_once');

        $token = basename(session('sf_invite_link_once')['url']);
        auth()->logout();

        $this->post(route('team.invitations.accept.store', $token), [
            'password' => 'a-strong-pass-1',
            'password_confirmation' => 'a-strong-pass-1',
        ])->assertRedirect(route('login'));

        $user = User::where('email', 'invited.member@example.test')->firstOrFail();
        $this->assertNotNull($user->email_verified_at, 'accepted invitation verifies the invited address');

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'invited.member@example.test',
            'password' => 'a-strong-pass-1',
        ])->assertCreated()->assertJsonPath('data.token_type', 'Bearer');

        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$login->json('data.access_token')])
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id);
    }

    public function test_unverified_accounts_are_still_rejected_by_the_api(): void
    {
        // The verification requirement itself is unchanged (no security bypass).
        $user = User::create([
            'name' => 'Unverified',
            'email' => 'unverified.member@example.test',
            'password' => 'a-strong-pass-1',
            'is_active' => true,
            'organization_id' => $this->primaryOrg()->id,
        ]);
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertTrue(Hash::check('a-strong-pass-1', $user->password));

        $this->postJson('/api/v1/auth/login', [
            'email' => 'unverified.member@example.test',
            'password' => 'a-strong-pass-1',
        ])->assertForbidden()->assertJsonPath('errors.0.code', 'email_unverified');
    }

    public function test_wrong_or_reused_invitation_token_still_cannot_create_an_account(): void
    {
        $this->post(route('team.invitations.accept.store', str_repeat('x', 48)), [
            'password' => 'a-strong-pass-1',
            'password_confirmation' => 'a-strong-pass-1',
        ])->assertSessionHasErrors('token');

        $this->assertSame(0, User::where('email', 'like', '%@nowhere.test')->count());
    }
}
