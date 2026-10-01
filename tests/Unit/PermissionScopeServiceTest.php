<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\PermissionScopeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionScopeServiceTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function superAdmin(): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
    }

    private function limitedUser(): User
    {
        return User::where('email', env('SF_LIMITED_EMAIL', 'admissions@example.test'))->firstOrFail();
    }

    public function test_permission_key_normalizes_module_codes(): void
    {
        $this->assertSame('m02.screen', PermissionScopeService::permissionKey('M02'));
        $this->assertSame('m04.record', PermissionScopeService::permissionKey('m04', 'record'));
        $this->assertSame('m11.export', PermissionScopeService::permissionKey('M11', 'export'));
        $this->assertSame('m12.document', PermissionScopeService::permissionKey('M12', 'document'));
    }

    public function test_super_admin_can_view_all_modules(): void
    {
        foreach (array_keys(config('schoolfinder.modules')) as $module) {
            $this->assertTrue(PermissionScopeService::canViewModule($this->superAdmin(), $module));
        }
    }

    public function test_limited_user_can_view_granted_module_only(): void
    {
        $this->assertTrue(PermissionScopeService::canViewModule($this->limitedUser(), 'M04'));
        $this->assertFalse(PermissionScopeService::canViewModule($this->limitedUser(), 'M06'));
    }

    public function test_level_permissions_are_independent(): void
    {
        $user = $this->limitedUser();

        $this->assertTrue(PermissionScopeService::can($user, 'M04', 'record'));
        $this->assertFalse(PermissionScopeService::can($user, 'M04', 'export'));
        $this->assertFalse(PermissionScopeService::can($user, 'M04', 'document'));
    }

    public function test_guest_has_no_permissions(): void
    {
        $this->assertFalse(PermissionScopeService::canViewModule(null, 'M01'));
        $this->assertFalse(PermissionScopeService::coversAllBranches(null));
    }

    public function test_super_admin_covers_all_branches(): void
    {
        $this->assertTrue(PermissionScopeService::coversAllBranches($this->superAdmin()));
    }

    public function test_branch_scope_defaults_to_all(): void
    {
        $this->assertSame([], PermissionScopeService::branchScope($this->limitedUser()));
        $this->assertTrue(PermissionScopeService::coversAllBranches($this->limitedUser()));
    }
}