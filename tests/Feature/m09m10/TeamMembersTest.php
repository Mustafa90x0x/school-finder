<?php

namespace Tests\Feature\m09m10;

use App\Models\AuditLog;
use App\Models\Inquiry;
use App\Models\Opportunity;
use App\Models\OpportunityTask;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Services\InquiryService;
use App\Services\OpportunityService;
use App\Services\TaskService;
use App\Services\Team\InvitationService;

/** M09 S01 أعضاء الفريق (ص 53): الحالات، الدعوات، التعليق/الإلغاء، إعادة التوزيع، التصدير. */
class TeamMembersTest extends M09M10TestCase
{
    public function test_members_screen_lists_members_and_pending_invitations_with_counts(): void
    {
        $admin = $this->superAdmin();
        [$invite] = app(InvitationService::class)->invite($admin, [
            'name' => 'مدعوّة', 'email' => 'invitee@example.test', 'role_id' => Role::where('key', 'acceptance-coordinator')->value('id'), 'all_branches' => true,
        ]);

        $this->actingAs($admin)->get(route('team.index'))
            ->assertOk()
            ->assertSee(__('m09m10.members.strip'))
            ->assertSee('invitee@example.test')
            ->assertSee(__('m09m10.members.statuses.invited'))
            ->assertSee(__('m09m10.members.never_signed_in'))
            ->assertSee(__('m09m10.members.side.invite_validity_pending'));

        $this->actingAs($admin)->get(route('team.index', ['status' => 'invited']))
            ->assertOk()->assertSee('invitee@example.test')->assertDontSee('registrar@example.test');

        $this->actingAs($admin)->get(route('team.index', ['status' => 'inactive']))
            ->assertOk()->assertSee(__('m09m10.common.no_results_title'));
    }

    public function test_invalid_status_filter_is_rejected(): void
    {
        $this->actingAs($this->superAdmin())->get(route('team.index', ['status' => 'everything']))
            ->assertSessionHasErrors('status');
    }

    public function test_suspend_blocks_login_keeps_history_and_audits_reason(): void
    {
        $admin = $this->superAdmin();
        $member = User::where('email', 'registrar@example.test')->firstOrFail();

        $this->actingAs($admin)->from(route('team.index'))
            ->post(route('team.members.status', [$member, 'suspend']), ['reason' => 'إجازة طويلة'])
            ->assertRedirect(route('team.index'))->assertSessionHas('sf_toast');

        $member->refresh();
        $this->assertFalse($member->is_active);
        $this->assertNotNull($member->suspended_at);
        $this->assertSame('suspended', $member->membershipStatus());
        $this->assertTrue(RoleUser::where('user_id', $member->id)->exists(), 'role assignments are kept');

        $log = AuditLog::where('action', 'team.member_suspended')->where('entity_id', (string) $member->id)->firstOrFail();
        $this->assertSame('إجازة طويلة', $log->new_values['reason']);
        $this->assertSame('active', $log->old_values['status']);

        // الجلسة تُنهى في الطلب التالي (EnsureUserIsActive).
        $this->actingAs($member)->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_revoke_requires_reason_and_reactivate_clears_state(): void
    {
        $admin = $this->superAdmin();
        $member = User::where('email', 'registrar@example.test')->firstOrFail();

        $this->actingAs($admin)->post(route('team.members.status', [$member, 'revoke']), [])
            ->assertSessionHasErrors('reason');
        $this->assertTrue($member->fresh()->is_active);

        $this->actingAs($admin)->post(route('team.members.status', [$member, 'revoke']), ['reason' => 'انتهاء التعاقد'])
            ->assertSessionHas('sf_toast');
        $this->assertSame('revoked', $member->fresh()->membershipStatus());

        $this->actingAs($admin)->post(route('team.members.status', [$member, 'reactivate']))->assertSessionHas('sf_toast');
        $member->refresh();
        $this->assertSame('active', $member->membershipStatus());
        $this->assertNull($member->revoked_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'team.member_reactivated', 'entity_id' => (string) $member->id]);
    }

    public function test_cannot_suspend_self_or_last_super_admin(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->post(route('team.members.status', [$admin, 'suspend']))
            ->assertSessionHasErrors('member_form');
        $this->assertTrue($admin->fresh()->is_active);

        $deputy = $this->member(['m09.screen', 'm09.members.manage']);
        $this->actingAs($deputy)->post(route('team.members.status', [$admin, 'suspend']))
            ->assertSessionHasErrors('member_form');
        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_member_actions_require_management_permission_and_same_organization(): void
    {
        $viewer = $this->member(['m09.screen']);
        $member = User::where('email', 'registrar@example.test')->firstOrFail();

        $this->actingAs($viewer)->post(route('team.members.status', [$member, 'suspend']))->assertForbidden();
        $this->actingAs($viewer)->post(route('team.invitations.store'), ['name' => 'x', 'email' => 'x@example.test', 'role_id' => 1, 'all_branches' => 1])->assertForbidden();
        $this->actingAs($viewer)->post(route('team.members.store'), ['name' => 'x', 'email' => 'x2@example.test'])->assertForbidden();
        $this->assertTrue($member->fresh()->is_active);

        $rival = $this->member(['m09.screen', 'm09.record'], null, $this->otherOrg());
        $this->actingAs($rival)->post(route('team.members.status', [$member, 'suspend']))->assertForbidden();
        $this->assertTrue($member->fresh()->is_active);
    }

    public function test_open_work_is_reassigned_through_module_services(): void
    {
        $admin = $this->superAdmin();
        $from = $this->member(['m02.screen', 'm02.record'], null, null, 'المغادر');
        $to = User::where('email', 'registrar@example.test')->firstOrFail();

        $opp = $this->freshOpportunity();
        app(OpportunityService::class)->assign($admin, $opp, $from->id);
        $task = app(TaskService::class)->create($admin, $opp->fresh(), ['title' => 'اتصال', 'due_at' => now()->addDay()->toDateTimeString()]);
        $root = app(InquiryService::class)->addMessage($admin, $opp, ['channel' => 'whatsapp', 'content' => 'سؤال']);
        app(InquiryService::class)->assign($admin, $root, $from->id);
        [$visit] = $this->visit(['responsible_id' => $from->id]);

        $this->actingAs($admin)->post(route('team.members.status', [$from, 'suspend']));

        $this->actingAs($admin)->get(route('team.index'))
            ->assertSee(__('m09m10.members.open_breakdown', ['o' => 1, 't' => 1, 'i' => 1, 'v' => 1]));

        // الهدف يجب أن يكون نشطاً من المؤسسة نفسها.
        $this->actingAs($admin)->post(route('team.members.reassign', $from), ['to_user_id' => $from->id])
            ->assertSessionHasErrors('to_user_id');

        $this->actingAs($admin)->post(route('team.members.reassign', $from), ['to_user_id' => $to->id])
            ->assertSessionHas('sf_toast');

        $this->assertSame($to->id, (int) $opp->fresh()->assigned_to);
        $this->assertSame($to->id, (int) $task->fresh()->assigned_to);
        $this->assertSame($to->id, (int) $root->fresh()->assigned_to);
        $this->assertSame($to->id, (int) $visit->fresh()->responsible_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'team.work_reassigned', 'entity_id' => (string) $from->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'visit.reassigned', 'entity_id' => (string) $visit->id]);
        // النشاط التاريخي لا يُمس.
        $this->assertDatabaseHas('audit_logs', ['action' => 'team.member_suspended', 'entity_id' => (string) $from->id]);
    }

    public function test_members_export_requires_export_permission_and_is_audited(): void
    {
        $viewer = $this->member(['m09.screen']);
        $this->actingAs($viewer)->get(route('team.members.export'))->assertForbidden();

        $exporter = $this->member(['m09.screen', 'm09.export']);
        $response = $this->actingAs($exporter)->get(route('team.members.export'));
        $response->assertOk();
        $this->assertStringContainsString('registrar@example.test', $response->streamedContent());
        $this->assertDatabaseHas('audit_logs', ['action' => 'team.members_exported', 'user_id' => $exporter->id]);
    }

    public function test_last_login_is_recorded_on_login(): void
    {
        $member = User::where('email', 'registrar@example.test')->firstOrFail();
        $member->update(['password' => 'secret-pass-9']);

        $this->post('/login', ['email' => $member->email, 'password' => 'secret-pass-9']);

        $this->assertNotNull($member->fresh()->last_login_at);
    }
}
