<?php

namespace App\Http\Resources;

use App\Services\ApplicationService;

/**
 * طلب مختصر (M04) — للوحات المعلومات.
 *
 * لا تُعاد المستندات ولا المقابلات: عدّاد المستندات الناقصة وحده
 * يكفي لقائمة جانبية.
 */
class ApplicationBriefResource extends Resource
{
    public function toArray($request): array
    {
        $status = (string) $this->status;

        return [
            'id' => (int) $this->id,
            'opportunity_id' => (int) $this->opportunity_id,
            'full_name' => $this->full_name,
            'grade' => $this->grade,
            'status' => $status,
            'status_label' => ApplicationService::statusLabel($status),
            'is_terminal' => ApplicationService::statusIsTerminal($status),
            'branch' => Refs::branch($this->whenLoaded('branch')),
            'academic_year' => Refs::academicYear($this->whenLoaded('academicYear')),
            'seat_hold_until' => $this->iso($this->seat_hold_until),
            'last_activity_at' => $this->iso($this->last_activity_at),
        ];
    }
}
