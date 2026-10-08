<?php

namespace Tests\Feature\m09m10;

use App\Models\Branch;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\TeamInvitation;
use App\Models\User;

/** M09 S01 — الدعوة تحدد الدور والنطاق مسبقًا، ولا تمنح صلاحية قبل قبولها. */
class TeamInvitationsTest extends M09M10TestCase
{
    private function coordinatorRoleId(): int
    {
        return (int) Role::where('key', 'acceptance-coordinator')->whereNotNull('organization_id')->value('id');
    }

    private function invite(array $overrides = []): \Illuminate\Testing\TestResponse
    {
        $nk = Branch::where('code', 'NK')->value('id');

        return $this->actingAs($this->superAdmin())->from(route('team.index'))->post(route('team.invitations.store'), $overrides + [
            'name' => 'منة الله',
            'email' => 'Menna@Example.test',
            'role_id' => $this->coordinatorRoleId(),
            'branches' => [$nk],
        ]);
    }

    public function test_invitation_grants_nothing_until_accepted_and_link_is_shown_once(): void
    {
        $this->invite()->assertRedirect(route('team.index'))->assertSessionHas('sf_invite_link_once');

        $invitation = TeamInvitation::where('email', 'menna@example.test')->firstOrFail();
        $this->assertSame('pending', $invitation->status);
        $this->assertSame([(string) Branch::where('code', 'NK')->value('id')], $invitation->branch_scope);
        $this->assertNull(User::where('email', 'menna@example.test')->first(), 'no account before acceptance');
        $this->assertSame(64, strlen($invitation->token_hash));
        $this->assertDatabaseHas('audit_logs', ['action' => 'team.invitation_created', 'entity_id' => (string) $invitation->id]);
    }

    public function test_invitation_validation_and_duplicates(): void
    {
        $this->invite(['email' => 'not-an-email'])->assertSessionHasErrors('email');
        $this->invite(['branches' => []])->assertSessionHasErrors('branches');
        $this->invite(['email' => 'registrar@example.test'])->assertSessionHasErrors('email');

        $this->invite()->assertSessionHas('sf_toast');
        $this->invite()->assertSessionHasErrors('email');
        $this->assertSame(1, TeamInvitation::where('email', 'menna@example.test')->count());
    }

    public function test_accepting_creates_account_with_the_saved_role_and_scope(): void
    {
        $this->invite();
        $url = session('sf_invite_link_once')['url'];
        $token = basename($url);

        auth()->logout();

        $this->get($url)->assertOk()->assertSee('menna@example.test');

        $this->post(route('team.invitations.accept.store', $token), ['password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password');

        $this->post(route('team.invitations.accept.store', $token), ['password' => 'a-strong-pass-1', 'password_confirmation' => 'a-strong-pass-1'])
            ->assertRedirect(route('login'));

        $user = User::where('email', 'menna@example.test')->firstOrFail();
        $this->assertTrue($user->is_active);
        $assignment = RoleUser::where('user_id', $user->id)->firstOrFail();
        $this->assertSame($this->coordinatorRoleId(), (int) $assignment->role_id);
        $this->assertSame([(string) Branch::where('code', 'NK')->value('id')], $assignment->branch_scope);
        $this->assertSame('accepted', TeamInvitation::where('email', 'menna@example.test')->value('status'));

        // الرابط لا يُستعمل مرتين.
        $this->get($url)->assertOk()->assertSee(__('m09m10.invitations.invalid_title'));
    }

    public function test_resend_invalidates_the_previous_link_and_revoke_closes_it(): void
    {
        $this->invite();
        $first = session('sf_invite_link_once')['url'];
        $invitation = TeamInvitation::where('email', 'menna@example.test')->firstOrFail();

        $this->actingAs($this->superAdmin())->post(route('team.invitations.resend', $invitation))->assertSessionHas('sf_invite_link_once');
        $second = session('sf_invite_link_once')['url'];
        $this->assertNotSame($first, $second);
        $this->assertSame(2, $invitation->fresh()->send_count);

        $this->get($first)->assertSee(__('m09m10.invitations.invalid_title'));
        $this->get($second)->assertSee(__('m09m10.invitations.accept_title'));

        $this->actingAs($this->superAdmin())->post(route('team.invitations.revoke', $invitation))->assertSessionHas('sf_toast');
        $this->assertSame('revoked', $invitation->fresh()->status);
        $this->get($second)->assertSee(__('m09m10.invitations.invalid_title'));
    }

    public function test_delegation_ceiling_applies_to_invitations(): void
    {
        $manager = $this->member(['m09.screen', 'm09.members.manage'], [Branch::where('code', 'NK')->value('id')]);
        $super = Role::where('key', 'super-admin')->value('id');

        $this->actingAs($manager)->post(route('team.invitations.store'), ['name' => 'x', 'email' => 'x1@example.test', 'role_id' => $super, 'all_branches' => 1])
            ->assertSessionHasErrors('role_id');
        // الدور يحمل m02.record و m04.record… وهو لا يملكها.
        $this->actingAs($manager)->post(route('team.invitations.store'), ['name' => 'x', 'email' => 'x2@example.test', 'role_id' => $this->coordinatorRoleId(), 'branches' => [Branch::where('code', 'NK')->value('id')]])
            ->assertSessionHasErrors('role_id');
        $this->assertSame(0, TeamInvitation::count());
    }

    public function test_invitation_actions_are_tenant_isolated(): void
    {
        $this->invite();
        $invitation = TeamInvitation::firstOrFail();
        $rival = $this->member(['m09.screen', 'm09.record'], null, $this->otherOrg());

        $this->actingAs($rival)->post(route('team.invitations.resend', $invitation))->assertForbidden();
        $this->actingAs($rival)->post(route('team.invitations.revoke', $invitation))->assertForbidden();
        $this->assertSame('pending', $invitation->fresh()->status);
    }
}
