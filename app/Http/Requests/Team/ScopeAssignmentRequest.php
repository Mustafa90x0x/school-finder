<?php

namespace App\Http\Requests\Team;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * نموذج «نطاق الوصول» في الويب (M09) — إنشاء وتحديث.
 *
 * S-1: الإشارة الصريحة إلى «كل الفروع» هي branches[_all]=1 (مربع الاختيار في
 * team/tabs/scope.blade.php). النموذج يمثّل الحالة المطلوبة كاملة، فغياب أي فرع
 * محدد يعني قائمة فارغة — وTeamService يرفضها بدل أن يوسّعها إلى كل الفروع.
 */
class ScopeAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // بوابة الشاشة module:M09 على المسار؛ وإدارة النطاق إجراء إداري (m09.record أو m09.scope.manage).
        // عزل المؤسسة في المتحكم والخدمة.
        return \App\Support\M09M10\Access::can($this->user(), 'scope');
    }

    protected function prepareForValidation(): void
    {
        $branches = $this->input('branches');
        $branches = is_array($branches) ? $branches : [];

        $this->merge([
            'all_branches' => filter_var($branches['_all'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'branches' => array_diff_key($branches, ['_all' => true]),
        ]);
    }

    public function rules(): array
    {
        $rules = [
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'all_branches' => ['boolean'],
            'branches' => ['present', 'array'],
            'branches.*' => ['integer', 'exists:branches,id'],
            // M09 S03: نسخة السجل عند فتحه — لاكتشاف تعارض التحرير المتزامن.
            'expected_updated_at' => ['nullable', 'date'],
        ];

        if ($this->isMethod('post')) {
            $rules['user_id'] = ['required', 'integer', 'exists:users,id'];
        }

        return $rules;
    }

    /**
     * ما يُمرَّر إلى TeamService::storeScope/updateScope.
     *
     * @return array{user_id?: int, role_id: int, all_branches: bool, branches: array<int|string, mixed>}
     */
    public function scopeData(): array
    {
        $data = $this->validated();
        $data['all_branches'] = (bool) ($data['all_branches'] ?? false);
        $data['branches'] = (array) ($data['branches'] ?? []);

        return $data;
    }

    /** يحافظ على مفتاح scope_form الذي تعرضه team/tabs/scope.blade.php فوق النموذج. */
    protected function failedValidation(Validator $validator): void
    {
        $validator->errors()->add('scope_form', collect($validator->errors()->all())->implode(' • '));

        parent::failedValidation($validator);
    }
}
