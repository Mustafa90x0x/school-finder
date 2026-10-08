<?php

namespace App\Http\Requests\Filters;

use App\Models\Branch;
use App\Services\PermissionScopeService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * أساس صغير لمرشحات قوائم الويب (S-3 / S-4، docs/PHASE_1_IMPLEMENTATION.md).
 *
 * القاعدة: مرشح غير صالح لا يتحول بصمت إلى استعلام بلا ترشيح. الطلب الذي يحمل
 * قيمة غير صالحة لا يُرجع بيانات؛ يُعاد توجيهه إلى الشاشة نفسها بعد حذف المفاتيح
 * المرفوضة وحدها (فلا حلقة إعادة توجيه)، ومعه رسالة تسمّي المرشح المرفوض في حقيبة
 * الأخطاء «filters» تعرضها <x-error-summary bag="filters">.
 *
 * معاملات التنقل (tab/view/when/date) خارج هذا الأساس عمداً: قيمتها الاحتياطية هي
 * العرض الافتراضي نفسه، والروابط القديمة المحفوظة (?tab=tasks …) تبقى صالحة.
 */
abstract class ListFilterRequest extends FormRequest
{
    public const ERROR_BAG = 'filters';

    protected $errorBag = self::ERROR_BAG;

    /** بوابة الشاشة على المسار (module:Mxx)؛ هذا الطلب يتحقق من القيم فقط. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * فروع نطاق المستخدم داخل مؤسسته — المصدر نفسه الذي تستعمله المتحكمات
     * (scopeBranches): كل فروع المؤسسة لمن يغطيها، وإلا branch_scope.
     *
     * @return array<int, int>
     */
    protected function scopedBranchIds(): array
    {
        $user = $this->user();

        if ($user === null || $user->organization_id === null) {
            return [];
        }

        $ids = PermissionScopeService::coversAllBranches($user, $user->organization_id)
            ? Branch::where('organization_id', $user->organization_id)->pluck('id')->all()
            : (PermissionScopeService::branchScope($user, $user->organization_id) ?? []);

        return array_values(array_map('intval', $ids));
    }

    /** فرع داخل نطاق المستخدم فقط — فرع مؤسسة أخرى أو خارج النطاق مرفوض (S-4). */
    protected function scopedBranchRule(): array
    {
        return ['nullable', 'integer', Rule::in($this->scopedBranchIds())];
    }

    /** عام دراسي يخص مؤسسة المستخدم. */
    protected function ownYearRule(): array
    {
        return ['nullable', 'integer', Rule::exists('academic_years', 'id')
            ->where('organization_id', $this->user()?->organization_id)];
    }

    /** عضو من مؤسسة المستخدم، أو «none» = غير مُسند. */
    protected function ownMemberOrNoneRule(): array
    {
        return ['nullable', function (string $attribute, mixed $value, \Closure $fail) {
            if ($value === 'none') {
                return;
            }

            $orgId = $this->user()?->organization_id;
            $valid = is_scalar($value) && ctype_digit((string) $value)
                && \App\Models\User::where('organization_id', $orgId)->whereKey((int) $value)->exists();

            if (! $valid) {
                $fail(__('messages.filters.invalid_value', ['filter' => $this->attributeLabel($attribute)]));
            }
        }];
    }

    public function attributes(): array
    {
        return (array) __('messages.filters.attributes');
    }

    public function messages(): array
    {
        return [
            '*.in' => __('messages.filters.invalid_value_generic'),
            '*.exists' => __('messages.filters.invalid_value_generic'),
            '*.integer' => __('messages.filters.invalid_value_generic'),
        ];
    }

    protected function attributeLabel(string $attribute): string
    {
        return (string) (__('messages.filters.attributes')[$attribute] ?? $attribute);
    }

    protected function failedValidation(Validator $validator): void
    {
        if ($this->expectsJson()) {
            parent::failedValidation($validator);
        }

        $rejected = array_unique(array_map(
            fn (string $key) => explode('.', $key)[0],
            array_keys($validator->errors()->messages()),
        ));

        $query = array_diff_key($this->query(), array_flip($rejected));
        $url = $this->url().($query ? '?'.http_build_query($query) : '');

        throw new HttpResponseException(
            redirect()->to($url)->withErrors($validator, self::ERROR_BAG),
        );
    }
}
