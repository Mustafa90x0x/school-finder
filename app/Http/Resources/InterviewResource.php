<?php

namespace App\Http\Resources;

/**
 * مقابلة طلب (M04).
 *
 * المدة الافتراضية هنا 30 دقيقة (من ApplicationService)،
 * بينما زيارة العميل 45 دقيقة (visit_duration_minutes) —
 * مفهومان مختلفان فلا يخلط بينهما.
 */
class InterviewResource extends Resource
{
    public function toArray($request): array
    {
        // interviews.result موجود وافتراضيه 'pending' (خلاف
        // visits). إخفاؤه كان يجعل العميل يعامل «تمت جدولة» كأنها
        // «تمت المقابلة» — لا حالة له فرادى.
        $result = $this->result;

        return [
            'id' => (int) $this->id,
            'application_id' => (int) $this->application_id,

            'scheduled_at' => $this->iso($this->scheduled_at),
            'duration_minutes' => $this->duration_minutes !== null ? (int) $this->duration_minutes : null,
            'location' => $this->location,
            'notes' => $this->notes,

            'result' => $result,
            'has_result' => $result !== null && $result !== 'pending',

            'interviewer_id' => $this->interviewer_id !== null ? (int) $this->interviewer_id : null,
            'interviewer' => Refs::user($this->whenLoaded('interviewer')),

            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
