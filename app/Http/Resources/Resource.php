<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Base لكل موارد الـ API.
 *
 * ناتج الموارد يدخل في data ضمن الغلاف الموحّد، لذا أطفئ هنا
 * تغليف JsonResource الافتراضي (data/data) حتى لا يتكرر.
 */
abstract class Resource extends JsonResource
{
    public static $wrap = null;

    /**
     * تحويل طوابع زمنية إلى ISO-8601.
     *
     * الويب يعرض Blade بصيغة محلية؛ العميل يحتاج صيغة قابلة للقراءة آلياً.
     * أوصاف Laravel تسبقCarbon::serialize() خطأ "Serialization of Carbon is not allowed".
     */
    protected function iso(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return $value->toIso8601String();
    }
}
