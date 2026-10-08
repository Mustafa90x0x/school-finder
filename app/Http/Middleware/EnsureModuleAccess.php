<?php

namespace App\Http\Middleware;

use App\Services\PermissionScopeService;
use App\Support\ModuleCatalog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * فحص صلاحية الشاشة (المستوى 1 من الصلاحيات).
 * عند نقص الصلاحية تُعرض حالة "نقص صلاحية" بدل حجب الموديول من القائمة.
 *
 * المعامل الثاني الاختياري "first" (module:M01,first) يخص صفحة الهبوط: من لا يملك
 * الموديول يُوجَّه بطلب GET إلى أول موديول يملك شاشته بدل صفحة منع، ولا يُمنح شيئاً
 * جديداً. إن لم يملك أي موديول تبقى صفحة "نقص صلاحية" (403) كما هي.
 */
class EnsureModuleAccess
{
    public function handle(Request $request, Closure $next, string $module, ?string $fallback = null): Response
    {
        $user = $request->user();

        if ($user === null || ! PermissionScopeService::canViewModule($user, $module)) {
            if ($fallback === 'first' && $user !== null && $request->isMethod('GET')) {
                $target = PermissionScopeService::firstViewableModule($user, $module);
                $route = $target ? (ModuleCatalog::find($target)['route'] ?? null) : null;

                if ($route !== null) {
                    return redirect()->route($route);
                }
            }

            return response()->view('errors.permission', [
                'module' => $module,
                'requiredPermission' => PermissionScopeService::permissionKey($module, 'screen'),
            ], 403);
        }

        return $next($request);
    }
}
