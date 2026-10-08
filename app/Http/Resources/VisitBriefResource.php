<?php

namespace App\Http\Resources;

use App\Services\VisitService;

/**
 * زيارة مختصرة (M03) — للوحات المعلومات والتنبيهات.
 *
 * لا تُعاد نتيجة الزيارة ولا ملاحظاتها: لا يظهّرها تنبيه «اليوم».
 */
class VisitBriefResource extends Resource
{
    public function toArray($request): array
    {
        return [
            'id' => (int) $this->id,
            'opportunity_id' => (int) $this->opportunity_id,
            'scheduled_at' => $this->iso($this->scheduled_at),
            'duration_minutes' => $this->duration_minutes !== null ? (int) $this->duration_minutes : null,
            'status' => $this->status,
            'status_label' => $this->status_label ?? VisitService::statusLabel((string) $this->status),
            'status_color' => $this->status_color ?? VisitService::statusColor((string) $this->status),
            'is_terminal' => VisitService::statusIsTerminal((string) $this->status),
            'type' => $this->type ?: 'school_visit',
            'display_status' => $this->display_status,
            'display_status_label' => $this->display_status_label,
            'child_name' => $this->whenLoaded('opportunity', fn () => $this->opportunity?->full_name),
            'branch' => Refs::branch($this->whenLoaded('branch')),
            'responsible' => Refs::user($this->whenLoaded('responsible')),
        ];
    }
}
