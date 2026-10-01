<?php

namespace App\Http\Resources;

use App\Services\VisitService;

/**
 * زيارة (M03).
 *
 * الزيارة اختيارية في رحلة العميل: لذلك لا يُفترض وجودها
 * لأي فرصة، ولا تُحسب ضمن عدّاد مرحلة الزيارة.
 */
class VisitResource extends Resource
{
    public function toArray($request): array
    {
        $result = $this->result;
        $status = (string) $this->status;

        return [
            'id' => (int) $this->id,
            'opportunity_id' => (int) $this->opportunity_id,

            'status' => $status,
            'status_label' => $this->status_label ?? VisitService::statusLabel($status),
            'status_color' => $this->status_color ?? VisitService::statusColor($status),
            'is_terminal' => VisitService::statusIsTerminal($status),

            'scheduled_at' => $this->iso($this->scheduled_at),
            'duration_minutes' => $this->duration_minutes !== null ? (int) $this->duration_minutes : null,
            'location' => $this->location,
            'notes' => $this->notes,

            // result افتراضيه 'pending' في الجدول، فلا يعني وجود قيمة
            // أن الزيارة اكتملت — لا يوجد عمود completed_at، وحالة
            // الزيارة هي التي تقرر ذلك.
            'result' => $result,
            'result_label' => $result ? VisitService::resultLabel($result) : null,
            'has_result' => $result !== null && $result !== 'pending',

            'cancel_reason' => $this->cancel_reason,

            'branch_id' => $this->branch_id !== null ? (int) $this->branch_id : null,
            'branch' => Refs::branch($this->whenLoaded('branch')),

            'responsible_id' => $this->responsible_id !== null ? (int) $this->responsible_id : null,
            'responsible' => Refs::user($this->whenLoaded('responsible')),

            'opportunity' => $this->whenLoaded('opportunity')
                ? new OpportunityBriefResource($this->opportunity)
                : null,

            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
