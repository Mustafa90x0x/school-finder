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

            // نوع الموعد وتأكيده وحالة العرض (تقويم M03): محجوزة · مؤكدة · تمت · لم يحضر · ملغاة.
            'type' => $this->type ?: 'school_visit',
            'type_label' => $this->type_label,
            'confirmed_at' => $this->iso($this->confirmed_at),
            'display_status' => $this->display_status,
            'display_status_label' => $this->display_status_label,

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

            // M03 S02/S03 (إضافة فقط): رقم الموعد، إعادة الجدولة المؤرخة، الحضور والنتيجة، طرف الإلغاء.
            'reference' => $this->reference,
            'expected_attendees' => $this->expected_attendees !== null ? (int) $this->expected_attendees : null,
            'previous_scheduled_at' => $this->iso($this->previous_scheduled_at),
            'rescheduled_count' => (int) ($this->rescheduled_count ?? 0),
            'outcome_notes' => $this->outcome_notes,
            'outcome_recorded_at' => $this->iso($this->outcome_recorded_at),
            'cancelled_at' => $this->iso($this->cancelled_at),
            'cancelled_by_party' => $this->cancelled_by_party,

            'branch_id' => $this->branch_id !== null ? (int) $this->branch_id : null,
            'branch' => Refs::branch($this->whenLoaded('branch')),

            'responsible_id' => $this->responsible_id !== null ? (int) $this->responsible_id : null,
            'responsible' => Refs::user($this->whenLoaded('responsible')),

            // تطبيق الهاتف (مضاف): أزرار الصف (تأكيد · تسجيل الحضور · …) وأسباب منعها من القواعد
            // نفسها في VisitService — لا يقرّر العميل متى يُسمح بالحضور.
            'actions' => $this->scheduled_at !== null ? VisitService::actionStates($this->resource) : null,
            'can_remind' => $this->resource->isLive() && $this->scheduled_at !== null && $this->scheduled_at->isFuture(),

            'opportunity' => $this->whenLoaded('opportunity')
                ? new OpportunityBriefResource($this->opportunity)
                : null,

            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
