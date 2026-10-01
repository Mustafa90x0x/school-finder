<?php

namespace App\Http\Middleware;

use App\Exceptions\ErrorCode;
use App\Http\Api\ApiEnvelope;
use App\Services\PermissionScopeService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * صلاحية شاشة الموديول لمستهلك الـ API (النسخة JSON من EnsureModuleAccess).
 *
 * الفرق الجوهري عن نسخة الويب: يُرجع 403 JSON، ويذكر-required permission
 * في meta، ويميّز reason = no_screen_permission.
 */
class EnsureApiModuleAccess
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        $user = $request->user();

        if ($user === null) {
            return ApiEnvelope::unauthorized();
        }

        if (! PermissionScopeService::canViewModule($user, $module)) {
            return ApiEnvelope::denied(ErrorCode::NO_SCREEN_PERMISSION, [
                'reason' => ErrorCode::NO_SCREEN_PERMISSION,
                'module' => $module,
                'required_permission' => PermissionScopeService::permissionKey($module, 'screen'),
            ]);
        }

        return $next($request);
    }
}
