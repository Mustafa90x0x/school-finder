<?php

namespace App\Http\Requests\Filters;

use App\Http\Controllers\ApplicationController;
use Illuminate\Validation\Rule;

/**
 * مرشحات قائمة الطلبات M04 (GET /applications و GET /applications/export).
 * الحالة من ApplicationController::LIST_STATUSES (حالات فعلية + مشتقة قائمة)؛ المصدر من قنوات الفرصة.
 */
class ApplicationIndexRequest extends ListFilterRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:200'],
            'status' => ['nullable', 'string', Rule::in(ApplicationController::LIST_STATUSES)],
            'source' => ['nullable', 'string', Rule::in((array) config('schoolfinder.opportunity.channels', []))],
            'branch' => $this->scopedBranchRule(),
            'year' => $this->ownYearRule(),
            'assignee' => $this->ownMemberOrNoneRule(),
            'grade' => ['nullable', 'string', 'max:80'],
            // M04 (لوحة التصميم ص 6، 20–23): شرائح المعالجة والعروض ومرشحات الطوابير.
            'stage' => ['nullable', 'string', Rule::in(\App\Services\M04\AdmissionState::STAGES)],
            'view' => ['nullable', 'string', 'max:20'],
            'type' => ['nullable', 'string', Rule::in(array_column((array) config('schoolfinder.application.documents', []), 'key'))],
            'kind' => ['nullable', 'string', Rule::in((array) config('m04.assessment.components', []))],
            'assessor' => $this->ownMemberOrNoneRule(),
            'application' => ['nullable', 'integer'],
        ];
    }
}
