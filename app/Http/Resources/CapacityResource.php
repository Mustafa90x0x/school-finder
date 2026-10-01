<?php

namespace App\Http\Resources;

use App\Services\SeatService;

/**
 * سعة مقاعد (M05) مع معادلة السعة authoritative.
 *
 *   available = approved − enrolled − active_holds
 *
 * كل الأرقام تأتي من SeatService وهي المرجع الوحيد.
 * ReportService::capacity() يحسبها بطريقة مختلفة (بلا تصفية status ولا
 * decision_type ولا year) — لذلك لا يُعاد هنا إلا ما تحسبه SeatService،
 * ويبقى M08 تبعياً لـ M05 لا العكس.
 */
class CapacityResource extends Resource
{
    public function toArray($request): array
    {
        $approved = (int) $this->approved;
        $registered = SeatService::registeredFor($this->resource);
        $holds = SeatService::activeHoldsFor($this->resource);
        $committed = SeatService::committedFor($this->resource);
        $available = SeatService::availableFor($this->resource);

        return [
            'id' => (int) $this->id,

            'branch_id' => $this->branch_id !== null ? (int) $this->branch_id : null,
            'branch' => Refs::branch($this->whenLoaded('branch')),
            'academic_year_id' => $this->academic_year_id !== null ? (int) $this->academic_year_id : null,
            'academic_year' => Refs::academicYear($this->whenLoaded('academicYear')),
            'grade' => $this->grade,

            'approved' => $approved,
            'registered' => $registered,
            'holds' => $holds,
            'committed' => $committed,
            'available' => $available,
            'is_exhausted' => $available <= 0,
            'is_overcommitted' => $available < 0,

            'exception_note' => $this->exception_note ?? null,

            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
