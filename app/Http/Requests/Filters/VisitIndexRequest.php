<?php

namespace App\Http\Requests\Filters;

use App\Services\VisitService;
use Illuminate\Validation\Rule;

/**
 * مرشحات الزيارات M03 (GET /visits و GET /visits/export): الفرع · المنسق · نوع الموعد · الحالة.
 * الحالة هنا حالة العرض المشتقة (محجوزة · مؤكدة · تمت · لم يحضر · ملغاة).
 */
class VisitIndexRequest extends ListFilterRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:200'],
            'branch' => $this->scopedBranchRule(),
            'coordinator' => $this->ownMemberOrNoneRule(),
            'type' => ['nullable', 'string', Rule::in(VisitService::types())],
            'status' => ['nullable', 'string', Rule::in(VisitService::displayStatuses())],
            // M03 S02: مرشح «التاريخ» في قائمة الزيارات.
            'period' => ['nullable', 'string', Rule::in(\App\Http\Controllers\VisitController::PERIODS)],
        ];
    }
}
