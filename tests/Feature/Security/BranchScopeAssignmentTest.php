<?php

namespace Tests\Feature\Security;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use App\Services\PermissionScopeService;
use Illuminate\Support\Str;
use Tests\Feature\Api\ApiTestCase;

/**
 * S-1 (docs/PDF_PAGES_1_26_AUDIT.md §6): القائمة الفارغة لا تتسع إلى «كل الفروع» أبداً.
 * «كل الفروع» تحتاج إشارة صريحة: branches[_all] في الويب، all_branches في /api/v1.
 */
class BranchScopeAssignmentTest extends ApiTestCase
{
    private function member(): User
    {
        $user = User::create([
            'name' => 'Scoped Member',
            'email' => 'scoped-'.Str::lower(Str::random(6)).'@example.test',
            'password' => 'password',
            'organization_id' => $this->primaryOrg()->id,
            'is_active' => true,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    private function role(): Role
    {
        return Role::create([
            'organization_id' => $this->primaryOrg()->id,
            'name' => 'Scoped Role',
            'key' => 'scoped-role-'.Str::random(4),
            'is_system' => false,
        ]);
    }

    /** تعيين قائم مقصور على الفرع الأول. */
    private function scopedAssignment(): RoleUser
    {
        return RoleUser::create([
            'organization_id' => $this->primaryOrg()->id,
            'user_id' => $this->member()->id,
            'role_id' => $this->role()->id,
            'branch_scope' => [(string) $this->branch()->id],
        ]);
    }

    private function secondBranch(): Branch
    {
        return Branch::where('organization_id', $this->primaryOrg()->id)
            ->where('id', '!=', $this->branch()->id)->orderBy('id')->firstOrFail();
    }

    /* ------------------------------------------------------------------ */
    /* الويب                                                               */
    /* ------------------------------------------------------------------ */

    public function test_web_specific_branch_limits_scope_to_that_branch(): void
    {
        $member = $this->member();
        $branch = $this->branch();

        $this->actingAs($this->primaryAdmin())->from(route('team.index'))
            ->post(route('team.scopes.store'), [
                'user_id' => $member->id,
                'role_id' => $this->role()->id,
                'branches' => [$branch->id => $branch->id],
            ])->assertSessionHasNoErrors();

        $assignment = RoleUser::where('user_id', $member->id)->firstOrFail();
        $this->assertSame([(string) $branch->id], $assignment->branch_scope);
        $this->assertFalse(PermissionScopeService::coversAllBranches($member->fresh(), $member->organization_id));
        $this->assertSame([(string) $branch->id], PermissionScopeService::branchScope($member->fresh(), $member->organization_id));
    }

    public function test_web_update_with_empty_branches_is_rejected_and_scope_is_unchanged(): void
    {
        $assignment = $this->scopedAssignment();
        $before = $assignment->branch_scope;

        $this->actingAs($this->primaryAdmin())->from(route('team.index'))
            ->patch(route('team.scopes.update', $assignment), [
                'role_id' => $assignment->role_id,
                'branches' => [],
            ])
            ->assertRedirect(route('team.index'))
            ->assertSessionHasErrors(['branches', 'scope_form']);

        $this->assertSame($before, $assignment->fresh()->branch_scope);
        $this->assertNotNull($assignment->fresh()->branch_scope);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'team.scope_updated', 'entity_id' => (string) $assignment->id]);
    }

    public function test_web_update_with_no_branch_field_at_all_is_rejected(): void
    {
        // كل المربعات غير مؤشرة: المتصفح لا يرسل branches إطلاقاً.
        $assignment = $this->scopedAssignment();

        $this->actingAs($this->primaryAdmin())->from(route('team.index'))
            ->patch(route('team.scopes.update', $assignment), ['role_id' => $assignment->role_id])
            ->assertSessionHasErrors('branches');

        $this->assertSame([(string) $this->branch()->id], $assignment->fresh()->branch_scope);
    }

    public function test_web_store_with_empty_branches_is_rejected(): void
    {
        $member = $this->member();

        $this->actingAs($this->primaryAdmin())->from(route('team.index'))
            ->post(route('team.scopes.store'), [
                'user_id' => $member->id,
                'role_id' => $this->role()->id,
            ])->assertSessionHasErrors('branches');

        $this->assertDatabaseMissing('role_user', ['user_id' => $member->id]);
    }

    public function test_web_explicit_all_branches_grants_all_with_audit(): void
    {
        $assignment = $this->scopedAssignment();

        $this->actingAs($this->primaryAdmin())->from(route('team.index'))
            ->patch(route('team.scopes.update', $assignment), [
                'role_id' => $assignment->role_id,
                'branches' => ['_all' => 1],
            ])->assertSessionHasNoErrors();

        $this->assertNull($assignment->fresh()->branch_scope);

        $log = AuditLog::where('action', 'team.scope_updated')->where('entity_id', (string) $assignment->id)->latest('id')->firstOrFail();
        $this->assertSame([(string) $this->branch()->id], $log->old_values['branch_scope']);
        $this->assertNull($log->new_values['branch_scope']);
        $this->assertSame('M09', $log->module);
    }

    public function test_web_all_branches_combined_with_a_specific_branch_is_rejected(): void
    {
        $assignment = $this->scopedAssignment();
        $other = $this->secondBranch();

        $this->actingAs($this->primaryAdmin())->from(route('team.index'))
            ->patch(route('team.scopes.update', $assignment), [
                'role_id' => $assignment->role_id,
                'branches' => ['_all' => 1, $other->id => $other->id],
            ])->assertSessionHasErrors('branches');

        $this->assertSame([(string) $this->branch()->id], $assignment->fresh()->branch_scope);
    }

    public function test_web_unknown_branch_id_is_rejected(): void
    {
        $assignment = $this->scopedAssignment();

        $this->actingAs($this->primaryAdmin())->from(route('team.index'))
            ->patch(route('team.scopes.update', $assignment), [
                'role_id' => $assignment->role_id,
                'branches' => [999999 => 999999],
            ])->assertSessionHasErrors();

        $this->assertSame([(string) $this->branch()->id], $assignment->fresh()->branch_scope);
    }

    public function test_web_cross_organization_branch_id_is_rejected(): void
    {
        $rival = $this->rivalTenant(['M09']);
        $assignment = $this->scopedAssignment();

        $this->actingAs($this->primaryAdmin())->from(route('team.index'))
            ->patch(route('team.scopes.update', $assignment), [
                'role_id' => $assignment->role_id,
                'branches' => [$rival['branch']->id => $rival['branch']->id],
            ])->assertSessionHasErrors('branches');

        $this->assertSame([(string) $this->branch()->id], $assignment->fresh()->branch_scope);
    }

    /* ------------------------------------------------------------------ */
    /* /api/v1                                                             */
    /* ------------------------------------------------------------------ */

    public function test_api_specific_branch_limits_scope(): void
    {
        $member = $this->member();

        $this->postJson('/api/v1/team/scopes', [
            'user_id' => $member->id,
            'role_id' => $this->role()->id,
            'branches' => [$this->branch()->id],
        ], $this->admin())
            ->assertCreated()
            ->assertJsonPath('data.covers_all_branches', false)
            ->assertJsonPath('data.branch_count', 1);
    }

    public function test_api_empty_branch_list_is_rejected_on_create(): void
    {
        $member = $this->member();

        $this->postJson('/api/v1/team/scopes', [
            'user_id' => $member->id,
            'role_id' => $this->role()->id,
            'branches' => [],
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'branches');

        $this->assertDatabaseMissing('role_user', ['user_id' => $member->id]);
    }

    public function test_api_empty_branch_list_is_rejected_on_update(): void
    {
        $assignment = $this->scopedAssignment();

        $this->patchJson('/api/v1/team/scopes/'.$assignment->id, [
            'role_id' => $assignment->role_id,
            'branches' => [],
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'branches');

        $this->assertSame([(string) $this->branch()->id], $assignment->fresh()->branch_scope);
    }

    public function test_api_update_without_branches_keeps_the_current_scope(): void
    {
        // قبل S-1 كان PATCH للدور وحده يحوّل النطاق إلى «كل الفروع».
        $assignment = $this->scopedAssignment();
        $newRole = $this->role();

        $this->patchJson('/api/v1/team/scopes/'.$assignment->id, [
            'role_id' => $newRole->id,
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.role_id', $newRole->id)
            ->assertJsonPath('data.covers_all_branches', false);

        $this->assertSame([(string) $this->branch()->id], $assignment->fresh()->branch_scope);
    }

    public function test_api_explicit_all_branches_flag_grants_all(): void
    {
        $assignment = $this->scopedAssignment();

        $this->patchJson('/api/v1/team/scopes/'.$assignment->id, [
            'role_id' => $assignment->role_id,
            'all_branches' => true,
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.covers_all_branches', true);

        $this->assertNull($assignment->fresh()->branch_scope);
        $this->assertDatabaseHas('audit_logs', ['action' => 'team.scope_updated', 'entity_id' => (string) $assignment->id]);
    }

    public function test_api_all_branches_flag_with_a_branch_list_is_rejected(): void
    {
        $member = $this->member();

        $this->postJson('/api/v1/team/scopes', [
            'user_id' => $member->id,
            'role_id' => $this->role()->id,
            'all_branches' => true,
            'branches' => [$this->branch()->id],
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'branches');
    }

    public function test_api_legacy_omitted_branches_on_create_is_flagged_deprecated(): void
    {
        $member = $this->member();

        $this->postJson('/api/v1/team/scopes', [
            'user_id' => $member->id,
            'role_id' => $this->role()->id,
        ], $this->admin())
            ->assertCreated()
            ->assertJsonPath('data.covers_all_branches', true)
            ->assertHeader('Deprecation', 'true');
    }

    public function test_api_explicit_flag_is_not_flagged_deprecated(): void
    {
        $this->postJson('/api/v1/team/scopes', [
            'user_id' => $this->member()->id,
            'role_id' => $this->role()->id,
            'all_branches' => true,
        ], $this->admin())
            ->assertCreated()
            ->assertHeaderMissing('Deprecation');
    }

    public function test_api_unknown_and_cross_organization_branch_ids_are_rejected(): void
    {
        $rival = $this->rivalTenant(['M09']);
        $assignment = $this->scopedAssignment();

        foreach ([999999, $rival['branch']->id] as $id) {
            $this->patchJson('/api/v1/team/scopes/'.$assignment->id, [
                'role_id' => $assignment->role_id,
                'branches' => [$id],
            ], $this->admin())
                ->assertStatus(422)
                ->assertJsonPath('errors.0.field', 'branches');
        }

        $this->assertSame([(string) $this->branch()->id], $assignment->fresh()->branch_scope);
    }
}
