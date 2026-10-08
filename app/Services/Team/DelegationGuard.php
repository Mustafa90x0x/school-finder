<?php

namespace App\Services\Team;

use App\Exceptions\DomainRuleViolation;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\PermissionScopeService;

/**
 * حدود التفويض — M09 (لوحة التصميم ص 53–54: «لا يمنح أحد صلاحية أعلى من تفويضه»).
 *
 * - المدير العام (super-admin) يملك كل المفاتيح، فلا قيد عليه.
 * - غيره لا يمنح مفتاح صلاحية لا يملكه هو: لا بإضافته إلى دور، ولا بإسناد دور يحمله.
 * - دور «مدير عام» لا يُسند إلا من مدير عام.
 * - من نطاقه فروع محددة لا يمنح «كل الفروع» ولا فرعاً خارج نطاقه.
 *
 * الرفض 403 بكود ثابت ويذكر المفاتيح/الفروع الزائدة — لا إسقاط صامت.
 */
class DelegationGuard
{
    public const CODE = 'DELEGATION_EXCEEDED';

    /** @return array<int, string> */
    public static function heldKeys(User $actor): array
    {
        if ($actor->isSuperAdmin()) {
            return Permission::pluck('key')->all();
        }

        return Permission::query()
            ->whereHas('roles', fn ($q) => $q->whereIn('roles.id', $actor->roles()->pluck('roles.id')))
            ->pluck('key')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>  $keys
     */
    public function assertCanGrantKeys(User $actor, array $keys, string $field = 'permissions'): void
    {
        if ($actor->isSuperAdmin() || $keys === []) {
            return;
        }

        $missing = array_values(array_diff($keys, self::heldKeys($actor)));

        if ($missing !== []) {
            sort($missing);

            throw DomainRuleViolation::make(self::CODE, [
                $field => __('m09m10.delegation.keys_exceeded', ['keys' => implode('، ', $missing)]),
            ], 403);
        }
    }

    public function assertCanGrantRole(User $actor, Role $role, string $field = 'role_id'): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        if ($role->key === 'super-admin') {
            throw DomainRuleViolation::make(self::CODE, [
                $field => __('m09m10.delegation.super_admin_only'),
            ], 403);
        }

        $this->assertCanGrantKeys($actor, $role->permissions()->pluck('permissions.key')->all(), $field);
    }

    /**
     * $branchScope بدلالة role_user: null = كل الفروع.
     *
     * @param  array<int, string|int>|null  $branchScope
     */
    public function assertCanGrantBranches(User $actor, ?array $branchScope, string $field = 'branches'): void
    {
        if (PermissionScopeService::coversAllBranches($actor, $actor->organization_id)) {
            return;
        }

        if ($branchScope === null) {
            throw DomainRuleViolation::make(self::CODE, [
                $field => __('m09m10.delegation.all_branches_exceeded'),
            ], 403);
        }

        $own = array_map('strval', PermissionScopeService::branchScope($actor, $actor->organization_id) ?? []);
        $outside = array_values(array_diff(array_map('strval', $branchScope), $own));

        if ($outside !== []) {
            throw DomainRuleViolation::make(self::CODE, [
                $field => __('m09m10.delegation.branches_exceeded', ['ids' => implode('، ', $outside)]),
            ], 403);
        }
    }
}
