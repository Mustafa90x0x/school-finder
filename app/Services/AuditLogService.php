<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

/**
 * سجل التدقيق المركزي — M09 (سجل التدقيق).
 * يسجّل الإجراءات الحساسة: القرار، تغيير السعة، حجز المقعد، السياسات،
 * التصدير، المستندات، الإعدادات، الاشتراك.
 */
class AuditLogService
{
    public function log(
        string $action,
        ?string $module = null,
        ?string $entityType = null,
        string|int|null $entityId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?int $userId = null,
        ?int $organizationId = null,
    ): AuditLog {
        $user = Auth::user();

        return AuditLog::create([
            'organization_id' => $organizationId ?? $user?->organization_id,
            'user_id' => $userId ?? $user?->id,
            'action' => $action,
            'module' => $module,
            'entity_type' => $entityType,
            'entity_id' => $entityId !== null ? (string) $entityId : null,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip' => Request::ip(),
            'user_agent' => mb_substr((string) Request::userAgent(), 0, 255),
            'created_at' => now(),
        ]);
    }

    /**
     * تسجيل تغيير على نموذج عبر مقارنة القيم القديمة بالجديدة
     * مع تجاهل الحقول غير المعنية.
     */
    public function logModelChange(
        $model,
        string $action,
        array $old,
        array $new,
        array $except = ['updated_at'],
    ): AuditLog {
        foreach ($except as $key) {
            unset($old[$key], $new[$key]);
        }

        return $this->log(
            $action,
            module: method_exists($model, 'moduleCode') ? $model->moduleCode() : null,
            entityType: $model->getMorphClass(),
            entityId: $model->getKey(),
            oldValues: $old,
            newValues: $new,
        );
    }
}