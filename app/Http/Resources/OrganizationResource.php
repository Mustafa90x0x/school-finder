<?php

namespace App\Http\Resources;

use App\Services\OrgService;
use App\Services\SettingService;

/**
 * ملف المؤسسة (M06).
 */
class OrganizationResource extends Resource
{
    public function toArray($request): array
    {
        // من الحاوية لا new: بعد إضافة AuditLogService إلى منشئ
        // OrgService، الصيغة الأولى تفشل بـ ArgumentCountError.
        // كان هذا المورد غير مُختبَر لأن طبقة الويب لا تستعمله.
        $orgService = app(OrgService::class);
        $settings = app(SettingService::class);

        return [
            'id' => (int) $this->id,

            'name' => $this->name,
            'slug' => $this->slug,
            'status' => $this->status,
            'locale' => $settings->adoptedValue($this->resource, 'org_locale', $this->locale),
            'timezone' => $settings->adoptedValue($this->resource, 'org_timezone', $this->timezone),

            'tagline' => $this->tagline ?? null,
            'about' => $this->about ?? null,
            'description' => $this->description ?? null,
            'license_no' => $this->license_no ?? null,
            'founded_year' => $this->founded_year !== null ? (int) $this->founded_year : null,
            'accreditation' => $this->accreditation ?? null,
            'address' => $this->address ?? null,
            'website' => $this->website ?? null,
            'phone' => $this->phone ?? null,
            // حقل S01 مستقلّ عن `phone`: هاتف ющий المسؤول، لا
            // هاتف المدرسة. كان يُخزَّن بلا قارئ إطلاقاً — مكتوب في
            // شاشة الإعدادات ولا يظهر في أي استجابة، فقيمته تسقط
            // عند أول حفظ. هنا يُنشر ليُقرأ.
            'admin_contact_phone' => $settings->get($this->resource, 'admin_contact_phone'),
            'email' => $this->email ?? null,

            'currency' => Refs::organizationCurrency($request),
            'currency_symbol' => \App\Services\CurrencyService::symbol(Refs::organizationCurrency($request)),

            'logo_path' => $this->logo_path,

            // حالة النشر: العميل يحتاجها ليعرف إن كان زر «نشر»
            // سيتاح أصلاً (يتطلب اكتمالاً 100٪) أم لا.
            'is_published' => (bool) $this->is_published,
            'published_at' => $this->iso($this->published_at),
            'published_rev' => (int) $this->published_rev,
            // سير النشر (M06 S10): مسودة ← قيد المراجعة ← منشور. الطلب يُصفّر عند النشر.
            'review_requested_at' => $this->iso($this->review_requested_at ?? null),
            'review_requested_by' => $this->review_requested_by !== null ? (int) $this->review_requested_by : null,
            'publish_state' => $this->review_requested_at ? 'in_review' : ($this->is_published ? 'published' : 'draft'),

            'can_publish' => $orgService->completenessPercent($this->resource) === 100,

            // مفتاح => سبب نقصان. وجود كلي مفتاح يجعل العميل
            // يبني قائمة مهام بدل رسالة عامة.
            'completeness' => $orgService->completenessPercent($this->resource),
            'missing' => $orgService->completeness($this->resource),

            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
