<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Exceptions\ErrorCode;
use App\Http\Controllers\Api\V1\Concerns\Paginates;
use App\Http\Controllers\Api\V1\Concerns\ResolvesScope;
use App\Http\Controllers\Controller;
use App\Services\PermissionScopeService;
use Illuminate\Http\Request;

/**
 * Base لكل متحكمات /api/v1.
 *
 * يجمع Concerns النطاق والترقيم حتى لا يتكرر نصّان في 13 متحكماً.
 * لا يرث أي شيء Blade: كل استجابة JSON عبر ApiEnvelope.
 */
abstract class ApiController extends Controller
{
    use Paginates;
    use ResolvesScope;

    /**
     * مفتاح صلاحية شاشة الموديول (m{nn}.screen) — يُذكر في استجابة 403
     * حتى يستطيع العميل عرض رسالة "اطلب من المدير صلاحية X" بدل نص عام.
     */
    protected function screenPermission(string $module): string
    {
        return PermissionScopeService::permissionKey($module, 'screen');
    }

    /**
     * مفتاح صلاحية مستوى الموديول (m{nn}.record …).
     */
    protected function levelPermission(string $module, string $level): string
    {
        return PermissionScopeService::permissionKey($module, $level);
    }

    /**
     * يفرض صلاحية مستوى الموديول (m{nn}.record افتراضياً).
     *
     * هذه ليست تكراراً زائداً: بوابة الشاشة على مستوى المجموعة في
     * routes/api.php، أما الكتابة فمسؤولية المتحكم. المحدث الذي
     * يعرف m03.screen دون m03.record يجب أن يقرأ ولا يعدّل، وقبل هذا
     * الرفع لم يكن في الواجهة مكان واحد أضعف فيه الفحص — تكرار
     * النسخة الخاصة في متحكمين فقط يعني أن سبعة متحكماً قادمة
     * ستنسخه من جديد وتنسى أحد استدعاءاته.
     *
     * تُذكر required_permission في meta لأن العميل يحتاج أن يطلب
     * صلاحية بعينها من المدير، لا أن يعرف أن "شيئاً ما" ناقص.
     */
    protected function assertLevel(Request $request, string $module, string $level = 'record'): void
    {
        if (PermissionScopeService::can($request->user(), $module, $level)) {
            return;
        }

        throw ApiException::forbidden(ErrorCode::NO_MODULE_PERMISSION, [
            'reason' => ErrorCode::NO_MODULE_PERMISSION,
            'module' => $module,
            'level' => $level,
            'required_permission' => $this->levelPermission($module, $level),
        ]);
    }

    /**
     * يفرض صلاحية بمفتاح صريح (m11.settings.manage).
     *
     * مستوى مفرد لا مشتق من (module, level) — فالنموذج لا يغطيه.
     */
    protected function assertKey(Request $request, string $key, string $module): void
    {
        if (PermissionScopeService::canKey($request->user(), $key)) {
            return;
        }

        throw ApiException::forbidden(ErrorCode::NO_MODULE_PERMISSION, [
            'reason' => ErrorCode::NO_MODULE_PERMISSION,
            'module' => $module,
            'required_permission' => $key,
        ]);
    }
}
