<?php

namespace App\Http\Controllers\M05;

use App\Services\PermissionScopeService;
use App\Services\SeatScreenService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * بوابة إجراءات الويب في M05 (نمط LeadActionController):
 * (1) السجل من مؤسسة المستخدم وداخل نطاق فروعه، (2) الصلاحية: m05.record للتحرير،
 * m05.finance.manage للاعتماد المالي — الشاشة وحدها لا تكفي للكتابة،
 * (3) القاعدة في الخدمة؛ خرقها يعود إلى الشاشة نفسها في حقيبة m05.
 */
trait GatesM05
{
    protected function deny(string $permission, bool $outOfScope = false): Response
    {
        return response()->view('errors.permission', [
            'module' => 'M05',
            'requiredPermission' => $permission,
            'record' => true,
            'outOfScope' => $outOfScope,
        ], 403);
    }

    /** null = مسموح. $branchId = null للسجلات على مستوى المؤسسة. */
    protected function gate(Request $request, ?int $organizationId, ?int $branchId, string $level = 'record'): ?Response
    {
        $user = $request->user();

        if ($organizationId !== null && $organizationId !== (int) $user->organization_id) {
            return $this->deny('m05.record', true);
        }

        if ($branchId !== null && ! in_array($branchId, SeatScreenService::branchIds($user), true)) {
            return $this->deny('m05.record', true);
        }

        $allowed = $level === 'finance'
            ? PermissionScopeService::canKey($user, 'm05.finance.manage')
            : PermissionScopeService::can($user, 'M05', $level);

        if (! $allowed) {
            return $this->deny($level === 'finance' ? 'm05.finance.manage' : PermissionScopeService::permissionKey('M05', $level));
        }

        return null;
    }

    protected function attempt(callable $action, string $message, ?string $redirect = null): RedirectResponse
    {
        try {
            $action();
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors(), 'm05')->withInput()
                ->with('sf_toast', ['type' => 'error', 'message' => collect($e->errors())->flatten()->first()]);
        }

        return ($redirect ? redirect($redirect) : back())
            ->with('sf_toast', ['type' => 'success', 'message' => $message]);
    }
}
