<?php

namespace App\Http\Resources;

use App\Models\User;
use App\Services\PermissionScopeService;
use App\Support\ModuleCatalog;
use App\Services\TeamService;

/**
 * هوية المستدعي وقدراته — ما يحتاجه العميل لبناء شريط تنقّل.
 *
 * لا يوجد في الويب أي نقطة نهاية تعيد هذه المعلومة (القالب يحسبها
 * في كل تصيير)، فبدونها لا يستطيع عميل بلا واجهة معرفة ما يُسمح له به.
 *
 * `modules` هي المفهرس الحقيقي: تربط كود الموديول بما إذا كان مفتوحاً
 * لك، فيستطيع العميل إخفاء ما لا يملك بدل اكتشاف 403 عند الضغط.
 */
final class MePayload
{
    /** @return array<string, mixed> */
    public static function for(User $user, string $locale = 'ar'): array
    {
        $modules = self::modules($user);
        $permissions = self::permissionKeys($user);

        return [
            'user' => [
                'id' => (int) $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'locale' => $user->locale ?? $locale,
                'is_active' => (bool) $user->is_active,
                // The client is told to prompt for a password change:
                // the flag is recorded, the policy that enforces it is
                // a decision, and without this the flag is invisible.
                'must_change_password' => (bool) $user->must_change_password,
                'is_super_admin' => $user->isSuperAdmin(),
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            ],

            'organization' => [
                'id' => (int) $user->organization_id,
                'name' => $user->organization?->name,
                'slug' => $user->organization?->slug,
                'status' => $user->organization?->status,
                'currency' => $user->organization
                    ? (new \App\Services\SettingService)->get($user->organization, 'currency')
                    : null,
            ],

            // الأعمدة مُسبَّقة بجدولها: الاستعلام انضمام مع role_user،
            // و«id» بلا بادئة يصبح غامضاً في SQLite.
            'roles' => $user->roles()->get(['roles.id', 'roles.name', 'roles.key', 'roles.is_system'])
                ->map(fn ($role) => [
                    'id' => (int) $role->id,
                    'key' => $role->key,
                    'name' => $role->name,
                    'is_system' => (bool) $role->is_system,
                ])->values()->all(),

            // نطاق الفروع على مستوى الدور (null = كل الفروع).
            'branch_scope' => $user->roleAssignments()
                ->where('organization_id', $user->organization_id)
                ->get(['id', 'role_id', 'branch_scope'])
                ->map(fn ($a) => [
                    'assignment_id' => (int) $a->id,
                    'role_id' => (int) $a->role_id,
                    'branch_scope' => $a->branch_scope,
                    'covers_all_branches' => $a->branch_scope === null,
                ])->values()->all(),

            'covers_all_branches' => PermissionScopeService::coversAllBranches($user, $user->organization_id),

            'permissions' => $permissions,

            'modules' => $modules,

            // مفاتيح إدارية صريحة (m09.*.manage, m11.settings.manage).
            'admin_keys' => self::adminKeys($user),
        ];
    }

    /**
     * حالة كل موديول: مفتوح أم لا، وبأي صلاحية.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function modules(User $user): array
    {
        $out = [];

        foreach (ModuleCatalog::all() as $code => $module) {
            $canOpen = PermissionScopeService::canViewModule($user, $code);

            $levels = [];
            foreach (['record', 'link', 'export', 'document'] as $level) {
                $levels[$level] = $canOpen && PermissionScopeService::can($user, $code, $level);
            }

            $out[$code] = [
                'code' => $code,
                'key' => $module['key'] ?? null,
                'name' => $module['name'] ?? null,
                'group' => $module['group'] ?? null,
                'can_open' => $canOpen,
                'required_permission' => PermissionScopeService::permissionKey($code, 'screen'),
                'levels' => $levels,
            ];
        }

        return $out;
    }

    /**
     * كل مفاتيح الصلاحيات الممنوحة فعلياً (لا المتوقعة).
     *
     * @return array<int, string>
     */
    public static function permissionKeys(User $user): array
    {
        return $user->roles()
            ->with('permissions:id,key')
            ->get()
            ->flatMap(fn ($role) => $role->permissions->pluck('key'))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * مفاتيح إدارية صريحة (m09.users.manage مثلاً) بحالة كل منها.
     *
     * تُبنى من كتالوج الصلاحيات الفعلي في القاعدة لا من قائمة ثابتة،
     * فما هو محذوف أو مضاف يظهر تلقائياً.
     *
     * @return array<string, bool>
     */
    public static function adminKeys(User $user): array
    {
        return TeamService::permissionCatalog()
            ->flatten()
            ->filter(fn ($permission) => $permission->key !== null)
            ->mapWithKeys(fn ($permission) => [
                $permission->key => PermissionScopeService::canKey($user, $permission->key),
            ])
            ->sortKeys()
            ->all();
    }
}
