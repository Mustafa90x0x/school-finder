<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** M09 الفريق والصلاحيات — الأعضاء والأدوار ونطاق الوصول وسجل التدقيق. */
class TeamM09Test extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function superAdmin(): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
    }

    private function otherOrgMember(string $tag = 'x'): User
    {
        $otherOrg = Organization::create([
            'name' => 'مؤسسة أخرى',
            'slug' => 'other-org-'.$tag.'-'.str()->random(6),
            'status' => 'active',
            'timezone' => 'Asia/Riyadh',
            'locale' => 'ar',
        ]);

        $user = User::factory()->create([
            'organization_id' => $otherOrg->id,
            'is_active' => true,
        ]);

        RoleUser::create([
            'user_id' => $user->id,
            'organization_id' => $otherOrg->id,
            'role_id' => Role::where('key', 'super-admin')->value('id'),
            'branch_scope' => null,
        ]);

        return $user;
    }

    public function test_guests_are_redirected_to_login_on_team(): void
    {
        $this->get('/team')->assertRedirect('/login');
    }

    public function test_super_admin_can_view_team_index_with_all_tabs(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('team.index'))
            ->assertOk()
            ->assertSee('M09', false)
            ->assertSee(__('messages.team.tabs.members'))
            ->assertSee(__('messages.team.tabs.roles'))
            ->assertSee(__('messages.team.tabs.scope'))
            ->assertSee(__('messages.team.tabs.audit'))
            // لوحة التصميم (ص 53) أزالت بطاقات المؤشرات؛ شريط حالات العضوية يحل محلها.
            ->assertSee(__('m09m10.members.strip'));
    }

    public function test_unknown_tab_falls_back_to_members(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('team.index', ['tab' => 'unknown']))
            ->assertOk()
            ->assertSee(__('messages.team.tabs.members'));
    }

    public function test_member_can_be_created_with_audit(): void
    {
        $this->actingAs($this->superAdmin())
            ->from(route('team.index'))
            ->post(route('team.members.store'), [
                'name' => 'موظف جديد',
                'email' => 'new.staff@example.test',
                'password' => 'secret-pass-1',
                'locale' => 'ar',
            ])
            ->assertRedirect(route('team.index'))
            ->assertSessionHas('sf_toast');

        $this->assertDatabaseHas('users', [
            'email' => 'new.staff@example.test',
            'is_active' => true,
        ]);

        $member = User::where('email', 'new.staff@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('secret-pass-1', $member->password));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'team.member_created',
            'module' => 'M09',
            'entity_id' => (string) $member->id,
        ]);
    }

    public function test_member_creation_requires_valid_data(): void
    {
        $this->actingAs($this->superAdmin())
            ->from(route('team.index'))
            ->post(route('team.members.store'), ['name' => '', 'email' => 'not-an-email'])
            ->assertRedirect(route('team.index'))
            ->assertSessionHasErrors('member_form');

        $this->actingAs($this->superAdmin())
            ->from(route('team.index'))
            ->post(route('team.members.store'), ['name' => 'مكرر', 'email' => 'registrar@example.test'])
            ->assertRedirect()
            ->assertSessionHasErrors('member_form');
    }

    public function test_member_can_be_updated_with_audit(): void
    {
        $member = User::create([
            'name' => 'عضو قديم',
            'email' => 'old.member@example.test',
            'password' => 'secret-pass-1',
            'organization_id' => $this->superAdmin()->organization_id,
            'is_active' => true,
        ]);

        $this->actingAs($this->superAdmin())
            ->from(route('team.index'))
            ->patch(route('team.members.update', $member), ['name' => 'عضو محدث', 'locale' => 'en'])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertSame('عضو محدث', $member->fresh()->name);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'team.member_updated',
            'module' => 'M09',
            'entity_id' => (string) $member->id,
        ]);
    }

    public function test_member_can_be_deactivated_and_reactivated_with_audit(): void
    {
        $member = User::create([
            'name' => 'عضو عادي',
            'email' => 'plain.member@example.test',
            'password' => 'secret-pass-1',
            'organization_id' => $this->superAdmin()->organization_id,
            'is_active' => true,
        ]);

        $this->actingAs($this->superAdmin())
            ->from(route('team.index'))
            ->post(route('team.members.toggle', $member))
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertFalse($member->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'team.member_deactivated', 'module' => 'M09']);

        $this->actingAs($this->superAdmin())
            ->post(route('team.members.toggle', $member))
            ->assertRedirect();

        $this->assertTrue($member->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'team.member_activated', 'module' => 'M09']);
    }

    public function test_member_cannot_deactivate_self(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)
            ->from(route('team.index'))
            ->post(route('team.members.toggle', $admin))
            ->assertRedirect()
            ->assertSessionHasErrors('member_form');

        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_removing_last_active_super_admin_is_blocked(): void
    {
        // مدير مساعد يملك صلاحية شاشة M09 لكنه ليس مديراً عاماً.
        $manager = User::create([
            'name' => 'مدير مساعد',
            'email' => 'deputy.manager@example.test',
            'password' => 'secret-pass-1',
            'organization_id' => $this->superAdmin()->organization_id,
            'is_active' => true,
        ]);

        RoleUser::create([
            'user_id' => $manager->id,
            'organization_id' => $this->superAdmin()->organization_id,
            'role_id' => Role::where('key', 'acceptance-coordinator')->value('id'),
            'branch_scope' => null,
        ]);

        // إدارة الأعضاء صارت تتطلب m09.record أو m09.members.manage (لا m09.screen وحده)؛
        // يُمنح المدير المساعد المفتاح الإداري حتى يبقى الاختبار عن قاعدة «آخر مدير» لا عن الصلاحية.
        Role::where('key', 'acceptance-coordinator')->whereNotNull('organization_id')->firstOrFail()
            ->permissions()->attach(\App\Models\Permission::where('key', 'm09.members.manage')->value('id'));

        $this->actingAs($manager)
            ->from(route('team.index'))
            ->post(route('team.members.toggle', $this->superAdmin()))
            ->assertRedirect()
            ->assertSessionHasErrors('member_form');

        $this->assertTrue($this->superAdmin()->fresh()->is_active);
    }

    public function test_member_password_can_be_reset_with_audit(): void
    {
        $member = User::create([
            'name' => 'يُعيد كلمة المرور',
            'email' => 'reset.pass@example.test',
            'password' => 'old-password-1',
            'organization_id' => $this->superAdmin()->organization_id,
            'is_active' => true,
        ]);

        $this->actingAs($this->superAdmin())
            ->from(route('team.index'))
            ->post(route('team.members.password', $member), [
                'password' => 'new-password-1',
                'password_confirmation' => 'new-password-1',
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertTrue(Hash::check('new-password-1', $member->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'team.member_password_reset', 'module' => 'M09']);
    }

    public function test_role_can_be_created_with_audit(): void
    {
        $this->actingAs($this->superAdmin())
            ->from(route('team.index'))
            ->post(route('team.roles.store'), [
                'name' => 'مسؤول مبيعات',
                'key' => 'sales-officer',
                'description' => 'متابعة العملاء المحتملين.',
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertDatabaseHas('roles', ['key' => 'sales-officer', 'is_system' => false]);

        $role = Role::where('key', 'sales-officer')->firstOrFail();
        $this->assertDatabaseHas('audit_logs', ['action' => 'team.role_created', 'module' => 'M09', 'entity_id' => (string) $role->id]);
    }

    public function test_role_creation_requires_name_and_unique_key(): void
    {
        $this->actingAs($this->superAdmin())
            ->from(route('team.index'))
            ->post(route('team.roles.store'), ['name' => '', 'key' => 'bad key!'])
            ->assertRedirect()
            ->assertSessionHasErrors('role_form');

        $this->actingAs($this->superAdmin())
            ->from(route('team.index'))
            ->post(route('team.roles.store'), ['name' => 'مكرر', 'key' => 'acceptance-coordinator'])
            ->assertRedirect()
            ->assertSessionHasErrors('role_form');
    }

    public function test_role_can_be_updated_with_audit(): void
    {
        $role = Role::where('key', 'acceptance-coordinator')->whereNotNull('organization_id')->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->from(route('team.index'))
            ->patch(route('team.roles.update', $role), ['name' => 'منسق القبول — تحديث', 'description' => 'وصف جديد.'])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertSame('منسق القبول — تحديث', $role->fresh()->name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'team.role_updated', 'module' => 'M09', 'entity_id' => (string) $role->id]);
    }

    public function test_system_roles_are_read_only(): void
    {
        $systemRole = Role::where('key', 'super-admin')->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->patch(route('team.roles.update', $systemRole), ['name' => 'محاولة تعديل'])
            ->assertStatus(403);

        $this->actingAs($this->superAdmin())
            ->delete(route('team.roles.destroy', $systemRole))
            ->assertStatus(403);
    }

    public function test_role_permissions_can_be_synced_with_audit(): void
    {
        $role = Role::where('key', 'acceptance-coordinator')->whereNotNull('organization_id')->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->from(route('team.index'))
            ->post(route('team.roles.permissions', $role), [
                'permissions' => [
                    'm01.screen' => 1,
                    'm04.screen' => 1,
                    'm04.record' => 1,
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertTrue($role->permissions()->where('key', 'm04.record')->exists());
        $this->assertFalse($role->permissions()->where('key', 'm02.screen')->exists());

        $this->assertDatabaseHas('audit_logs', ['action' => 'team.role_permissions_updated', 'module' => 'M09']);
    }

    public function test_assigned_role_cannot_be_deleted(): void
    {
        $role = Role::where('key', 'acceptance-coordinator')->whereNotNull('organization_id')->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->from(route('team.index'))
            ->delete(route('team.roles.destroy', $role))
            ->assertRedirect()
            ->assertSessionHasErrors('role_form');

        $this->assertDatabaseHas('roles', ['id' => $role->id]);
    }

    public function test_unassigned_role_can_be_deleted_with_audit(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('team.roles.store'), ['name' => 'دور للحذف', 'key' => 'to-delete']);

        $role = Role::where('key', 'to-delete')->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->from(route('team.index'))
            ->delete(route('team.roles.destroy', $role))
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'team.role_deleted', 'module' => 'M09']);
    }

    public function test_scope_can_be_created_for_all_branches_with_audit(): void
    {
        $role = Role::where('organization_id', $this->superAdmin()->organization_id)->first();

        // لإبعاد تعارض نطاق، استخدم عضواً جديداً للتعيين.
        $target = User::create([
            'name' => 'مستلم نطاق',
            'email' => 'scope.holder@example.test',
            'password' => 'secret-pass-1',
            'organization_id' => $this->superAdmin()->organization_id,
            'is_active' => true,
        ]);

        $this->actingAs($this->superAdmin())
            ->from(route('team.index'))
            ->post(route('team.scopes.store'), [
                'user_id' => $target->id,
                'role_id' => $role->id,
                'branches' => ['_all' => 1],
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $assignment = RoleUser::where('user_id', $target->id)->where('role_id', $role->id)->firstOrFail();
        $this->assertNull($assignment->branch_scope);

        $this->assertDatabaseHas('audit_logs', ['action' => 'team.scope_created', 'module' => 'M09']);
    }

    public function test_scope_can_be_created_with_selected_branches(): void
    {
        $target = User::create([
            'name' => 'مستلم نطاق فرع',
            'email' => 'scope.branch@example.test',
            'password' => 'secret-pass-1',
            'organization_id' => $this->superAdmin()->organization_id,
            'is_active' => true,
        ]);

        $role = Role::where('organization_id', $this->superAdmin()->organization_id)->first();
        $nk = Branch::where('code', 'NK')->value('id');

        $this->actingAs($this->superAdmin())
            ->from(route('team.index'))
            ->post(route('team.scopes.store'), [
                'user_id' => $target->id,
                'role_id' => $role->id,
                'branches' => [$nk => 1],
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $assignment = RoleUser::where('user_id', $target->id)->firstOrFail();
        $this->assertSame([(string) $nk], $assignment->branch_scope);
    }

    public function test_scope_can_be_updated_with_audit(): void
    {
        $assignment = RoleUser::whereHas('user', fn ($q) => $q->where('email', 'registrar@example.test'))->firstOrFail();
        $newRole = Role::where('key', 'super-admin')->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->from(route('team.index'))
            ->patch(route('team.scopes.update', $assignment), [
                'role_id' => $newRole->id,
                // S-1: «كل الفروع» إشارة صريحة. كانت هنا [] تُفسَّر «كل الفروع» — ذلك هو الخلل المُصلَح؛
                // رفض القائمة الفارغة مُختبَر في Tests\Feature\Security\BranchScopeAssignmentTest.
                'branches' => ['_all' => 1],
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertSame($newRole->id, $assignment->fresh()->role_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'team.scope_updated', 'module' => 'M09']);
    }

    public function test_scope_cannot_remove_last_super_admin_assignment(): void
    {
        $admin = $this->superAdmin();
        $assignment = RoleUser::where('user_id', $admin->id)
            ->whereHas('role', fn ($q) => $q->where('key', 'super-admin'))
            ->firstOrFail();

        $this->actingAs($admin)
            ->from(route('team.index'))
            ->delete(route('team.scopes.destroy', $assignment))
            ->assertRedirect()
            ->assertSessionHasErrors('scope_form');

        $this->assertDatabaseHas('role_user', ['id' => $assignment->id]);
    }

    public function test_scope_can_be_removed_with_audit(): void
    {
        $member = User::where('email', 'registrar@example.test')->firstOrFail();
        $assignment = RoleUser::where('user_id', $member->id)->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->from(route('team.index'))
            ->delete(route('team.scopes.destroy', $assignment))
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertDatabaseMissing('role_user', ['id' => $assignment->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'team.scope_removed', 'module' => 'M09']);
    }

    public function test_audit_tab_filters_by_module_and_stays_in_scope(): void
    {
        $admin = $this->superAdmin();
        $other = $this->otherOrgMember('audit');

        AuditLog::create([
            'organization_id' => $other->organization_id,
            'user_id' => $other->id,
            'action' => 'some.foreign.action',
            'module' => 'M09',
            'created_at' => now(),
        ]);

        AuditLog::create([
            'organization_id' => $admin->organization_id,
            'user_id' => $admin->id,
            'action' => 'some.local.action',
            'module' => 'M09',
            'created_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('team.index', ['tab' => 'audit', 'module' => 'M09']))
            ->assertOk()
            ->assertSee('some.local.action')
            ->assertDontSee('some.foreign.action');

        $this->actingAs($admin)
            ->get(route('team.index', ['tab' => 'audit', 'search' => 'some.local']))
            ->assertOk()
            ->assertSee('some.local.action');

        $this->actingAs($admin)
            ->get(route('team.index', ['tab' => 'audit', 'search' => 'some.foreign']))
            ->assertOk()
            ->assertDontSee('some.foreign.action');
    }

    public function test_record_actions_denied_to_user_of_another_organization(): void
    {
        $other = $this->otherOrgMember('deny');

        $member = User::where('email', 'registrar@example.test')->firstOrFail();
        $assignment = RoleUser::where('user_id', $member->id)->firstOrFail();

        $this->actingAs($other)
            ->patch(route('team.members.update', $member), ['name' => 'تعديل خارج النطاق'])
            ->assertStatus(403);

        $this->actingAs($other)
            ->post(route('team.members.toggle', $member))
            ->assertStatus(403);

        $this->actingAs($other)
            ->patch(route('team.scopes.update', $assignment), ['role_id' => $assignment->role_id])
            ->assertStatus(403);

        $this->actingAs($other)
            ->delete(route('team.scopes.destroy', $assignment))
            ->assertStatus(403);

        $role = Role::where('organization_id', $this->superAdmin()->organization_id)->first();
        if ($role !== null) {
            $this->actingAs($other)
                ->delete(route('team.roles.destroy', $role))
                ->assertStatus(403);
        }
    }
}