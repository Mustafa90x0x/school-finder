<?php

namespace App\Http\Resources;

/**
 * مستند طلب (M04).
 *
 * كان صف تحقّق لا مرفقاً: `has_file => false` مثبَّتة. الرفع
 * أضاف ملفاً اختيارياً فصارت الحمولة تصف الحالة والملف معاً.
 *
 * الفصل مقصود في الحقلين: `status` تصف دورة المراجعة
 * (missing → submitted → approved) و`file` تصف الرفع. دمجهما يجعل
 * حالة واحدة تحكم أمرين، فلا يبقى معلوماً أيّهما حيّ.
 *
 * `download_url` لا يُبنى هنا. الرابط موقّع وقصير العمر، وبناؤه في
 * الحمولة يعني رابطاً منتهياً في ذاكرة العميل: العميل يعرضه بعد
 * انتهاء الصلاحية فيفشل. يُطلب من مسارٍ مستقل كلما حُتاج.
 */
class ApplicationDocumentResource extends Resource
{
    public function toArray($request): array
    {
        return [
            'id' => (int) $this->id,
            'application_id' => (int) $this->application_id,

            'key' => $this->key,
            'name' => $this->name,
            'is_required' => (bool) $this->required,
            'status' => $this->status,

            'submitted_at' => $this->iso($this->submitted_at),
            'approved_at' => $this->iso($this->approved_at),

            // يُبقى على المستوى الأعلى لأن العملاء يستعملونه لعرض زر
            // التنزيل، وإزالته نقضٌ للعقد القائم بلا فائدة. كتلة
            // `file` تضيف التفاصيل تحت نفس المعنى.
            'has_file' => $this->hasFile(),

            'file' => $this->filePayload(),

            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
