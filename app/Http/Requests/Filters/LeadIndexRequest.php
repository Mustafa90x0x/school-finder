<?php

namespace App\Http\Requests\Filters;

use App\Services\OpportunityService;
use Illuminate\Validation\Rule;

/**
 * مرشحات قائمة العملاء المحتملين M02 (GET /leads).
 *
 * «status» محوره حسب التبويب: حالة التسليم في تبويب «الاستفسارات»، ومرحلة الفرصة في غيره —
 * كما يقرؤه LeadController@index. القيم من المفردات القائمة في config/schoolfinder.php.
 * «view» (العرض المحفوظ) و«cols» معاملات تنقّل: قيمتها الاحتياطية هي العرض الافتراضي (ListFilterRequest).
 */
class LeadIndexRequest extends ListFilterRequest
{
    public function rules(): array
    {
        $statusVocabulary = $this->query('tab') === 'inquiries'
            ? (array) config('schoolfinder.opportunity.inquiry_statuses', [])
            : OpportunityService::validStages();

        return [
            'search' => ['nullable', 'string', 'max:200'],
            'status' => ['nullable', 'string', Rule::in($statusVocabulary)],
            'source' => ['nullable', 'string', Rule::in((array) config('schoolfinder.opportunity.channels', []))],
            'branch' => $this->scopedBranchRule(),
            'year' => $this->ownYearRule(),
            'assignee' => $this->ownMemberOrNoneRule(),
            'campaign' => ['nullable', function (string $attribute, mixed $value, \Closure $fail) {
                if ($value === 'none') {
                    return;
                }

                $valid = is_scalar($value) && ctype_digit((string) $value)
                    && \App\Models\AdsCampaign::where('organization_id', $this->user()?->organization_id)
                        ->whereKey((int) $value)->exists();

                if (! $valid) {
                    $fail(__('messages.filters.invalid_value', ['filter' => $this->attributeLabel($attribute)]));
                }
            }],
            'grade' => ['nullable', 'string', 'max:80'],
            'due' => ['nullable', 'boolean'],
            'preview' => ['nullable', 'integer', 'min:1'],
            // Phase 2 (C-1): مرحلة CRM والنتيجة واكتمال البيانات — من المفردات نفسها في config.
            'crm_stage' => ['nullable', 'string', Rule::in(OpportunityService::crmStageKeys())],
            'outcome' => ['nullable', 'string', Rule::in((array) config('schoolfinder.opportunity.outcomes', []))],
            'complete' => ['nullable', 'string', Rule::in(['yes', 'no'])],
            'inquiry' => ['nullable', 'integer', 'min:1'],
            // m01m02: «تاريخ الدخول» (ص 3) و«القناة» و«التاريخ» في الاستفسارات (ص 68) — فترات مسمّاة لا تواريخ حرة.
            'entered' => ['nullable', 'string', Rule::in(array_keys(\App\Support\M01M02\Periods::PERIODS))],
            'received' => ['nullable', 'string', Rule::in(array_keys(\App\Support\M01M02\Periods::PERIODS))],
            'channel' => ['nullable', 'string', Rule::in((array) config('schoolfinder.opportunity.channels', []))],
            // نتائج الحملات (ص 70).
            'period' => ['nullable', 'string', Rule::in(array_keys(\App\Support\M01M02\Periods::PERIODS))],
            'package' => ['nullable', 'string', 'max:40'],
            'goal' => ['nullable', 'string', 'max:40'],
            'run_status' => ['nullable', 'string', 'max:40'],
        ];
    }
}
