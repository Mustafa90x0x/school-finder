<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * S-0: جلسة ويب قائمة لمستخدم صار معطّلاً تُنهى في أول طلب تالٍ.
 *
 * يعمل ضمن مجموعة web فقط (جلسات المتصفح). /api/v1 لا يمر به: رموز
 * الـ API تتحقق من is_active في TokenService بالفعل، فلا يتغير سلوكها.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');
        $user = $guard->user();

        // المستخدم في الجلسة يُحمَّل من قاعدة البيانات في كل طلب، والعمود NOT NULL
        // بقيمة افتراضية true؛ فالمعطّل هو false صراحةً فقط (لا خاصية غير محمّلة).
        if ($user !== null && $user->getAttribute('is_active') === false) {
            $guard->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson()) {
                return response()->json(['message' => __('messages.auth.account_inactive')], 401);
            }

            return redirect()->guest(route('login'))
                ->withErrors(['email' => __('messages.auth.account_inactive')]);
        }

        return $next($request);
    }
}
