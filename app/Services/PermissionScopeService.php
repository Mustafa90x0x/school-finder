<?php

namespace App\Services;

/**
 * نطاق الوصول — M09 (نطاق الوصول) وM01 الواجهة.
 *
 * الصلاحيات تعمل على 4 مستويات في هذا النظام:
 *  1. الشاشة (screen)
 *  2. السجل والحقل (record/field) عبر نطاق الفروع
 *  3. الروابط (link)
 *  4. التصدير والمستندات (export/document)
 *
 * هذه الخدمة تحوّلها إلى استعلامات قابلة للاستخدام في Gates وPolicies.
 */
class PermissionScopeService
{
    /**
     * مفاتيح الصلاحيات لكل موديول ومستوى.
     */
    public static function permissionKey(string $module, string $level = 'screen'): string
    {
        return 'm' . ltrim($module, 'mM') . '.' . $level;
    }

    /**
     * هل يمر المستخدم لشاشة موديول؟
     */
    public static function canViewModule($user, string $module): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->roles()
            ->whereHas('permissions', fn ($q) => $q->where('key', self::permissionKey($module)))
            ->exists();
    }

    /**
     * أول موديول يستطيع المستخدم فتح شاشته، بترتيب الكتالوج (ترتيب القائمة الجانبية).
     * تستعمله EnsureModuleAccess لتوجيه من لا يملك m01.screen بعيداً عن الرئيسية (S-2)
     * بدل تركه على صفحة منع. null = لا موديول مسموح.
     */
    public static function firstViewableModule($user, ?string $except = null): ?string
    {
        if ($user === null) {
            return null;
        }

        foreach (array_keys(\App\Support\ModuleCatalog::all()) as $code) {
            if ($code !== $except && self::canViewModule($user, $code)) {
                return $code;
            }
        }

        return null;
    }

    /**
     * هل يملك المستخدم صلاحية مستقلة (تصدير/مستند)؟
     */
    public static function can($user, string $module, string $level): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->roles()
            ->whereHas('permissions', fn ($q) => $q->where('key', self::permissionKey($module, $level)))
            ->exists();
    }

    /**
     * هل يملك المستخدم صلاحية بمفتاح صريح (كقراءة/تدقيق مخصوص مثل m11.settings.manage)؟
     */
    public static function canKey($user, string $key): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->roles()
            ->whereHas('permissions', fn ($q) => $q->where('key', $key))
            ->exists();
    }

    /**
     * تحديد نطاق الفروع المسموح للمستخدم داخل مؤسسة.
     * null يعني كل الفروع.
     */
    public static function branchScope($user, ?int $organizationId = null): ?array
    {
        if ($user === null) {
            return [];
        }

        $assignments = $user->roleAssignments()
            ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId))
            ->get();

        $scopes = $assignments->pluck('branch_scope')
            ->filter(fn ($scope) => $scope !== null)
            ->flatten()
            ->unique()
            ->values()
            ->all();

        return $scopes;
    }

    /**
     * هل المستخدم يغطي كل الفروع في مؤسسته؟
     */
    public static function coversAllBranches($user, ?int $organizationId = null): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->roleAssignments()
            ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId))
            ->whereNull('branch_scope')
            ->exists();
    }
}