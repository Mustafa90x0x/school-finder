<?php

namespace App\Http\Middleware;

use App\Services\PermissionScopeService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * فحص صلاحية الشاشة (المستوى 1 من الصلاحيات).
 * عند نقص الصلاحية تُعرض حالة "نقص صلاحية" بدل حجب الموديول من القائمة.
 */
class EnsureModuleAccess
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        $user = $request->user();

        if ($user === null || ! PermissionScopeService::canViewModule($user, $module)) {
            return response()->view('errors.permission', [
                'module' => $module,
                'requiredPermission' => PermissionScopeService::permissionKey($module, 'screen'),
            ], 403);
        }

        return $next($request);
    }
}