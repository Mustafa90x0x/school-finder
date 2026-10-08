<?php

namespace Tests\Feature\Security;

use App\Models\Permission;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\Feature\Api\ApiTestCase;

/**
 * S-2 (docs/PDF_PAGES_1_26_AUDIT.md §6): الرئيسية في الويب تحت m01.screen،
 * كما هي في /api/v1 تحت api.module:M01.
 */
class DashboardModuleGateTest extends ApiTestCase
{
    /** مستخدم بدور مخصّص يحمل مفاتيح الصلاحيات المعطاة فقط، على كل الفروع. */
    private function userWith(array $permissionKeys): User
    {
        $org = $this->primaryOrg();

        $user = User::create([
            'name' => 'Gate Probe',
            'email' => 'gate-'.Str::lower(Str::random(6)).'@example.test',
            'password' => 'password',
            'organization_id' => $org->id,
            'is_active' => true,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $role = Role::create([
            'organization_id' => $org->id,
            'name' => 'Gate Role',
            'key' => 'gate-role-'.Str::random(4),
            'is_system' => false,
        ]);
        $role->permissions()->attach(Permission::whereIn('key', $permissionKeys)->pluck('id'));

        RoleUser::create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'role_id' => $role->id,
            'branch_scope' => null,
        ]);

        return $user;
    }

    public function test_user_with_m01_screen_sees_the_dashboard(): void
    {
        $this->actingAs($this->userWith(['m01.screen']))
            ->get(route('dashboard'))
            ->assertOk();
    }

    public function test_super_admin_still_sees_the_dashboard(): void
    {
        $this->actingAs($this->primaryAdmin())
            ->get(route('dashboard'))
            ->assertOk();
    }

    public function test_user_without_m01_is_sent_to_the_first_permitted_module(): void
    {
        $this->actingAs($this->userWith(['m03.screen', 'm05.screen']))
            ->get(route('dashboard'))
            ->assertRedirect(route('visits.index'));
    }

    public function test_user_without_m01_never_sees_dashboard_numbers(): void
    {
        $response = $this->actingAs($this->userWith(['m02.screen']))
            ->followingRedirects()
            ->get(route('dashboard'));

        $response->assertOk();
        $this->assertSame(route('leads.index'), url()->current());
    }

    public function test_user_without_any_module_gets_the_permission_page(): void
    {
        $this->actingAs($this->userWith([]))
            ->get(route('dashboard'))
            ->assertStatus(403)
            ->assertSee('m01.screen');
    }

    public function test_m01_is_not_granted_implicitly_by_other_modules(): void
    {
        $user = $this->userWith(['m02.screen', 'm02.record']);

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('leads.index'));
        $this->assertFalse(\App\Services\PermissionScopeService::canViewModule($user, 'M01'));
    }

    public function test_login_lands_a_user_without_m01_on_a_permitted_module(): void
    {
        $user = $this->userWith(['m04.screen']);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));

        $this->get(route('dashboard'))->assertRedirect(route('applications.index'));
    }

    // بوابة /api/v1 مُختبَرة أصلاً في ModuleGateApiTest؛ هذان يثبتان أنها لم تتغير (403 لا تحويل).
    public function test_api_m01_gate_still_denies_without_m01(): void
    {
        $this->getJson('/api/v1/dashboard', $this->tokenFor($this->userWith(['m02.screen'])))
            ->assertForbidden();
    }

    public function test_api_m01_gate_still_allows_with_m01(): void
    {
        $this->getJson('/api/v1/dashboard', $this->tokenFor($this->userWith(['m01.screen'])))
            ->assertOk();
    }
}
