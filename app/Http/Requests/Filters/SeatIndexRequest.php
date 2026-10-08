<?php

namespace App\Http\Requests\Filters;

use Illuminate\Validation\Rule;

/**
 * مرشحات المقاعد والرسوم M05 (GET /seats): العام · الفرع · المرحلة · حالة القاعدة · إصدار الرسوم.
 * (العرض view وtab معاملات تنقل خارج التحقق — قيمتها الاحتياطية هي العرض الافتراضي.)
 */
class SeatIndexRequest extends ListFilterRequest
{
    public function rules(): array
    {
        return [
            'branch' => $this->scopedBranchRule(),
            'year' => $this->ownYearRule(),
            'stage' => ['nullable', Rule::in([...config('schoolfinder.seats.stages', []), 'none'])],
            'fee_version' => ['nullable', 'integer', Rule::exists('fee_schedules', 'id')
                ->where('organization_id', $this->user()?->organization_id)],
        ];
    }
}
