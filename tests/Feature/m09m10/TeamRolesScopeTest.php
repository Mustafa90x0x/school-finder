<?php

namespace Tests\Feature\m09m10;

use App\Models\Branch;
use App\Models\Opportunity;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;

/** M09 S02 الأدوار + S03 نطاق الوصول (ص 54–55). */
class TeamRolesScopeTest extends M09M10TestCase
{
    private function coordinator(): Role
    {
        return Role::where('key', 'acceptance-coordinator')->whereNotNull('organization_id')->firstOrFail();
    }

    public function test_roles_screen_shows_active_holders_and_protection(): void
    {
        $this->actingAs($this->superAdmin())->get(route('team.index', ['tab' => 'roles']))
            ->assertOk()
            ->assertSee(__('m09m10.roles.strip'))
            ->assertSee(__('m09m10.roles.protected'))
            ->assertSee(__('m09m10.roles.editable'))
            ->assertSee(__('m09m10.roles.matrix_title'));

        $this->actingAs($this->superAdmin())->get(route('team.index', ['tab' => 'roles', 'impact' => $this->coordinator()->id]))
            ->assertOk()
            ->assertSee(__('m09m10.roles.impact_panel.title', ['name' => $this->coordinator()->name]))
            ->assertSee('منسقة التسجيل');
    }

    public function test_impact_preview_counts_affected_members_without_writing(): void
    {
        $role = $this->coordinator();
        $before = $role->permissions()->pluck('permissions.key')->sort()->values()->all();

        $response = $this->actingAs($this->superAdmin())->postJson(route('team.roles.impact', $role), [
            'permissions' => array_merge(array_diff($before, ['m03.record']), ['m05.screen']),
        ])->assertOk();

        $this->assertSame(['m05.screen'], array_column($response->json('added'), 'key'));
        $this->assertSame(['m03.record'], array_column($response->json('removed'), 'key'));
        $this->assertSame(1, $response->json('affected_count'));
        $this->assertSame($before, $role->fresh()->permissions()->pluck('permissions.key')->sort()->values()->all());
    }

    public function test_impact_preview_rejects_another_organizations_role(): void
    {
        $rivalOrg = $this->otherOrg();
        $rivalRole = Role::create(['organization_id' => $rivalOrg->id, 'name' => 'X', 'key' => 'x-role', 'is_system' => false]);

        $this->actingAs($this->superAdmin())->postJson(route('team.roles.impact', $rivalRole), ['permissions' => []])->assertNotFound();
    }

    public function test_role_permission_changes_respect_the_delegation_ceiling(): void
    {
        $manager = $this->member(['m09.screen', 'm09.roles.manage', 'm02.screen']);
        $role = Role::create(['organization_id' => $this->primaryOrg()->id, 'name' => 'Sales', 'key' => 'sales', 'is_system' => false]);

        $this->actingAs($manager)->from(route('team.index', ['tab' => 'roles']))
            ->post(route('team.roles.permissions', $role), ['permissions' => ['m02.screen' => 1, 'm10.record' => 1]])
            ->assertSessionHasErrors('permissions');
        $this->assertSame([], $role->fresh()->permissions()->pluck('permissions.key')->all());

        $this->actingAs($manager)->post(route('team.roles.permissions', $role), ['permissions' => ['m02.screen' => 1]])
            ->assertSessionHas('sf_toast');
        $this->assertSame(['m02.screen'], $role->fresh()->permissions()->pluck('permissions.key')->all());
    }

    public function test_role_management_requires_permission(): void
    {
        $viewer = $this->member(['m09.screen']);
        $this->actingAs($viewer)->post(route('team.roles.store'), ['name' => 'X'])->assertForbidden();
        $this->actingAs($viewer)->post(route('team.roles.permissions', $this->coordinator()), ['permissions' => []])->assertForbidden();
        $this->assertDatabaseMissing('roles', ['name' => 'X']);
    }

    public function test_scope_tester_reports_real_counts_without_granting_anything(): void
    {
        $nk = Branch::where('code', 'NK')->firstOrFail();
        $viewer = $this->member(['m09.screen']);
        $total = Opportunity::where('organization_id', $this->primaryOrg()->id)->count();
        $inNk = Opportunity::where('organization_id', $this->primaryOrg()->id)->where('branch_id', $nk->id)->count();

        $this->actingAs($viewer)->get(route('team.index', ['tab' => 'scope', 'test_role' => $this->coordinator()->id, 'test_branch' => $nk->id]))
            ->assertOk()
            ->assertSee(__('m09m10.scope.tester.leads_value', ['n' => $inNk, 'total' => $total, 'where' => __('m09m10.scope.tester.in_branch', ['branch' => $nk->name])]))
            ->assertSee(__('m09m10.scope.tester.export_denied'))
            ->assertSee(__('m09m10.scope.records_pending'));

        // المختبِر لم يكسب شيئاً.
        $this->actingAs($viewer)->get(route('leads.index'))->assertForbidden();
    }

    public function test_concurrent_scope_edit_is_a_conflict_not_an_overwrite(): void
    {
        $admin = $this->superAdmin();
        $assignment = RoleUser::whereHas('user', fn ($q) => $q->where('email', 'branch-nk@example.test'))->firstOrFail();
        $opened = $assignment->updated_at->toIso8601String();

        // مستخدم آخر عدّل بعد الفتح.
        $this->travel(5)->seconds();
        $assignment->forceFill(['updated_at' => now()])->save();

        $this->actingAs($admin)->from(route('team.index', ['tab' => 'scope']))
            ->patch(route('team.scopes.update', $assignment), [
                'role_id' => $this->coordinator()->id,
                'branches' => ['_all' => 1],
                'expected_updated_at' => $opened,
                '_assignment' => $assignment->id,
            ])
            ->assertSessionHasErrors('scope_conflict');

        $this->assertNotNull($assignment->fresh()->branch_scope, 'scope was not widened');

        $this->actingAs($admin)->get(route('team.index', ['tab' => 'scope']))->assertOk();
    }

    public function test_scope_management_requires_permission_and_respects_delegation(): void
    {
        $viewer = $this->member(['m09.screen']);
        $target = User::where('email', 'registrar@example.test')->firstOrFail();

        $this->actingAs($viewer)->post(route('team.scopes.store'), ['user_id' => $target->id, 'role_id' => $this->coordinator()->id, 'branches' => ['_all' => 1]])
            ->assertForbidden();

        $nk = Branch::where('code', 'NK')->value('id');
        $scoped = $this->member(['m09.screen', 'm09.scope.manage', 'm02.screen'], [$nk]);
        $plain = Role::create(['organization_id' => $this->primaryOrg()->id, 'name' => 'Plain', 'key' => 'plain', 'is_system' => false]);
        $plain->permissions()->attach(\App\Models\Permission::where('key', 'm02.screen')->value('id'));

        // من نطاقه فرع واحد لا يمنح «كل الفروع».
        $this->actingAs($scoped)->post(route('team.scopes.store'), ['user_id' => $target->id, 'role_id' => $plain->id, 'branches' => ['_all' => 1]])
            ->assertSessionHasErrors('branches');
        // ولا دوراً «مدير عام».
        $this->actingAs($scoped)->post(route('team.scopes.store'), ['user_id' => $target->id, 'role_id' => Role::where('key', 'super-admin')->value('id'), 'branches' => [$nk => 1]])
            ->assertSessionHasErrors('role_id');
        // ضمن نطاقه ومفاتيحه: مسموح.
        $this->actingAs($scoped)->post(route('team.scopes.store'), ['user_id' => $target->id, 'role_id' => $plain->id, 'branches' => [$nk => 1]])
            ->assertSessionHas('sf_toast');
    }
}
