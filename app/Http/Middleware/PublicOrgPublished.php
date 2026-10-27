<?php

namespace App\Http\Middleware;

use App\Support\SchoolsPublic;
use Closure;
use Illuminate\Http\Request;

/**
 * واقي الموقع العام (نقطة تبديل المؤسسة):
 * المفتاح sfpublic.public_org_slug يحدد المؤسسة المعروضة. إذا لم يُشر
 * إلى مؤسسة منشورة فلا تعمل الصفحات على بقاع قيم الكونفج الشبحية —
 * قاعدة «ما لا بيانات له يُخفى لا يُخمَّن» تشمل «ما لا مؤسسة له»: تولد
 * وجهة نزيهة واحدة وتنقطع قبل تشغيل الأقسام.
 */
class PublicOrgPublished
{
    public function handle(Request $request, Closure $next): mixed
    {
        if (SchoolsPublic::org() === null) {
            return response()->view('public.unpublished', [], 503);
        }

        return $next($request);
    }
}
