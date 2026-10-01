<?php

namespace App\Exceptions;

/**
 * استثناء ناقل للـ API يحمل كود خطأ قابلاً للقراءة آلياً وحالة HTTP.
 *
 * الغرض: فصل «نوع الخطأ» عن نصّه. النص قابل للتغيير والتعريب،
 * لكن الكود ثابت ولا يُلزم العميل بتحليل رسائل عربية.
 */
class ApiException extends \Exception
{
    /**
     * @param  array<int, array{code: string, field?: string|null, messages: array<int, string>}>  $errors
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public readonly string $errorCode,
        public readonly int $status = 409,
        public readonly array $errors = [],
        public readonly array $meta = [],
        string $message = '',
    ) {
        parent::__construct($message !== '' ? $message : $errorCode);
    }

    public static function conflict(string $code, array $meta = []): self
    {
        return new self($code, 409, [], $meta);
    }

    public static function forbidden(string $code, array $meta = []): self
    {
        return new self($code, 403, [], $meta);
    }

    public static function notFound(string $code = ErrorCode::NOT_FOUND, array $meta = []): self
    {
        return new self($code, 404, [], $meta);
    }

    public static function unauthorized(string $code = ErrorCode::UNAUTHENTICATED): self
    {
        return new self($code, 401);
    }

    public static function badRequest(string $code, array $errors = []): self
    {
        return new self($code, 400, $errors);
    }

    /** خطأ حقل واحد (مثل «سنة دراسية غير موجودة»). */
    public static function field(string $code, string $field, string $message = ''): self
    {
        return new self(ErrorCode::VALIDATION_FAILED, 422, [[
            'code' => $code,
            'field' => $field,
            'messages' => [$message !== '' ? $message : $code],
        ]]);
    }

    /**
     * خطأ حقل واحد مع بيانات تشرحه.
     *
     * الحاجة: `filter_not_applicable` لا يكفي أن يقول «الحقل خطأ» —
     * يجب أن يسمّي البُعد ويعدد ما يقبله المورد فعلاً، وإلا أعاد
     * العميل الطلب ذاته إلى الأبد. وجود meta مع خطأ حقل لا يعني
     * كوداً فاقداً لها.
     *
     * @param  array<string, mixed>  $meta
     */
    public static function fieldWithMeta(string $code, string $field, array $meta = [], string $message = ''): self
    {
        return new self(ErrorCode::VALIDATION_FAILED, 422, [[
            'code' => $code,
            'field' => $field,
            'messages' => [$message !== '' ? $message : $code],
        ]], $meta);
    }

    /**
     * تحويل مخالفة قاعدة عمل إلى ApiException.
     *
     * على خلاف fromValidation: الكود هنا مُعطى صراحةً من الخدمة لا
     * مُشتقّ من نصّ مترجم، فلا يسقط إلى 422 بالخطأ.
     */
    public static function fromDomain(DomainRuleViolation $e): self
    {
        $errors = [];

        foreach ($e->errors() as $field => $messages) {
            $errors[] = [
                'code' => $e->ruleCode,
                'field' => $field,
                'messages' => array_values($messages),
            ];
        }

        if ($errors === []) {
            $errors[] = ['code' => $e->ruleCode, 'field' => null, 'messages' => [$e->getMessage()]];
        }

        return new self(ErrorCode::BUSINESS_CONFLICT, $e->status, $errors);
    }

    /**
     * تحويل ValidationException إلى ApiException.
     *
     * التحقق في هذا المشروع مضمّن داخل المتحكمات (لا توجد Form Requests)، لذا
     * نصّ رسالة التحقق نفسه هو ما يحمل اسم القاعدة. نبني منه كوداً ثابتاً.
     *
     * تمييز مهم: قيمة منطقية النطاق (Rule::in) ليست خطأ صياغة بل تعارض عمل
     * مع حالة المستأجر — لذلك تصير 409 لا 422.
     */
    public static function fromValidation(\Illuminate\Validation\ValidationException $e): self
    {
        $fieldErrors = [];
        $conflictErrors = [];

        foreach ($e->errors() as $field => $messages) {
            $code = self::codeForRule($messages);

            $entry = [
                'code' => $code,
                'field' => $field,
                'messages' => array_values($messages),
            ];

            if (in_array($code, ErrorCode::CONFLICT_CODES, true)) {
                $conflictErrors[] = $entry;
            } else {
                $fieldErrors[] = $entry;
            }
        }

        if ($conflictErrors !== [] && $fieldErrors === []) {
            return new self(ErrorCode::BUSINESS_CONFLICT, 409, $conflictErrors);
        }

        return new self(ErrorCode::VALIDATION_FAILED, 422, array_merge($fieldErrors, $conflictErrors));
    }

    /**
     * اشتقاق كود ثابت من بادئة نص قاعدة التحقق كما تنتجها Laravel.
     *
     * أمثلة: "The selected branch_id is invalid." => invalid_reference
     *        "The first name field is required."   => required
     */
    private static function codeForRule(array $messages): string
    {
        foreach ($messages as $message) {
            foreach (ErrorCode::RULE_PREFIX_MAP as $prefix => $code) {
                if (str_starts_with($message, $prefix)) {
                    return $code;
                }
            }
        }

        return ErrorCode::INVALID_FIELD;
    }
}
