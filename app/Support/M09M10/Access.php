<?php

namespace App\Support\M09M10;

use App\Models\User;
use App\Services\PermissionScopeService as P;
use Symfony\Component\HttpFoundation\Response;

/**
 * صلاحيات M09/M10 لكل إجراء (docs/PERMISSIONS.md):
 *  - القراءة: m09.screen / m10.screen (بوابة module على المسار).
 *  - إدارة الأعضاء/الأدوار/النطاق: m09.record (عقد الـ API القائم) أو المفتاح الإداري الأدق
 *    m09.members.manage · m09.roles.manage · m09.scope.manage.
 *  - سجل التدقيق: m09.audit.view أو m09.record — «قراءة سجل التدقيق تحتاج تفويضًا إداريًا خاصًا».
 *  - التصدير: mXX.export (إذن مستقل).
 *  - الإجراءات المالية (تغيير الخطة، التجديد، تسجيل سداد، وسائل الدفع): m10.record = «تفويض مالي».
 */
final class Access
{
    public const REQUIRED = [
        'members' => 'm09.members.manage',
        'roles' => 'm09.roles.manage',
        'scope' => 'm09.scope.manage',
        'audit' => 'm09.audit.view',
        'team_export' => 'm09.export',
        'finance' => 'm10.record',
        'billing_export' => 'm10.export',
    ];

    public static function can(?User $user, string $ability): bool
    {
        if ($user === null) {
            return false;
        }

        return match ($ability) {
            'members' => P::can($user, 'M09', 'record') || P::canKey($user, 'm09.members.manage'),
            'roles' => P::can($user, 'M09', 'record') || P::canKey($user, 'm09.roles.manage'),
            'scope' => P::can($user, 'M09', 'record') || P::canKey($user, 'm09.scope.manage'),
            'audit' => P::can($user, 'M09', 'record') || P::canKey($user, 'm09.audit.view'),
            'team_export' => P::can($user, 'M09', 'export'),
            'finance' => P::can($user, 'M10', 'record'),
            'billing_export' => P::can($user, 'M10', 'export'),
            default => false,
        };
    }

    public static function deny(string $ability, string $module = 'M09'): Response
    {
        return response()->view('errors.permission', [
            'module' => $module,
            'requiredPermission' => self::REQUIRED[$ability] ?? null,
        ], 403);
    }

    /** نص السبب لزر معطّل. */
    public static function reason(string $ability): string
    {
        return __('messages.ui.permission_required', ['permission' => self::REQUIRED[$ability] ?? $ability]);
    }
}
