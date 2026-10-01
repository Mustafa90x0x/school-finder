<?php

namespace App\Exceptions;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * مخالفة قاعدة عمل — ليست خطأ صياغة.
 *
 * لماذا هذا الصنف موجود:
 *
 * الخدمات كانت ترمي ValidationException::withMessages([...]) برسالة
 * معرّبة. معالج الـ API يشتق الكود من *نص* رسالة التحقق (بادئات
 * Laravel الإنجليزية) فيصير نص «لا يمكن إلغاء زيارة مكتملة» غير
 * معروف، فيسقط إلى invalid_field بـ 422.
 *
 * النتيجة: العميل لا يميّز «طلب خطأ» عن «طلب يخالف حالة العمل».
 * عليه إعادة الإرسال دوماً، بينما الخطأ معروف مسبقاً ولا إصلاح
 * في الإدخال يصلحه. والأسوأ أن 409 صُنِّف كـ conflict ثم رُدّ إلى
 * 422، وهو تمييز بُني له قائمة Conflict_CODES كاملة.
 *
 * الحل: الاستثناء يحمل كوداً ثابتاً بجانب الرسالة المترجمة.
 * والحقل واحد — التحقق والحقول والتدقيق والرسالة لم تتغيّر، فسلوك
 * الويب مطابق تماماً.
 */
class DomainRuleViolation extends ValidationException
{
    /**
     * اسم httpStatus لا status: الصنف الأب ValidationException يملك
     * $status أصلاً، وإعادة إعلانه readonly يسبّب خطأ fatal عند
     * تحميل الصنف.
     *
     * @param  array<string, array<int, string>|string>  $messages
     */
    public function __construct(
        public readonly string $ruleCode,
        public readonly int $httpStatus,
        array $messages,
    ) {
        $validator = Validator::make([], []);

        foreach ($messages as $field => $msgs) {
            foreach ((array) $msgs as $message) {
                $validator->errors()->add($field, $message);
            }
        }

        parent::__construct($validator);
    }

    /**
     * @param  array<string, array<int, string>|string>  $messages
     */
    public static function make(string $ruleCode, array $messages, int $status = 409): self
    {
        return new self($ruleCode, $status, $messages);
    }
}
