<?php

namespace App\Http\Resources;

use App\Services\ApplicationService;

/**
 * طلب (M04).
 *
 * القرار، حجز المقعد، والتسجيل ليست كيانات مستقلة في المخطط:
 * هي أعمدة على applications. لذلك تُعرَض كـ sub-resources داخل
 * المورد (decision/hold/enrollment) لا كمسارات مستقلة، ويبقى
 * سجل التدقيق (audit) تاريخها الوحيد.
 */
class ApplicationResource extends Resource
{
    public function toArray($request): array
    {
        $status = (string) $this->status;

        return [
            'id' => (int) $this->id,
            'opportunity_id' => (int) $this->opportunity_id,

            'status' => $status,
            'status_label' => ApplicationService::statusLabel($status),
            'status_order' => ApplicationService::statusOrder($status),
            'is_terminal' => in_array($status, ApplicationService::terminalStatuses(), true),

            'grade' => $this->grade,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'english_name' => $this->english_name,
            'full_name' => $this->full_name,

            'birth_date' => $this->birth_date?->toDateString(),
            'phone' => $this->phone,
            'email' => $this->email,
            'guardian_name' => $this->guardian_name,
            'guardian_relation' => $this->guardian_relation,
            'notes' => $this->notes,

            'branch_id' => $this->branch_id !== null ? (int) $this->branch_id : null,
            'branch' => Refs::branch($this->whenLoaded('branch')),
            'academic_year_id' => $this->academic_year_id !== null ? (int) $this->academic_year_id : null,
            'academic_year' => Refs::academicYear($this->whenLoaded('academicYear')),

            'assigned_to' => $this->assigned_to !== null ? (int) $this->assigned_to : null,
            'assignee' => Refs::user($this->whenLoaded('assignee')),

            // لا created_by على applications: المُدخل مبدئياً هو من
            // أنشأ الطلب عبر فرصة، وسجل التدقيق يحفظ من فعل ذلك.

            // القرار — مورد فرعي (عمود، لا كيان).
            'decision' => [
                'type' => $this->decision_type,
                'label' => $this->decision_type ? ApplicationService::decisionLabel($this->decision_type) : null,
                'decided_at' => $this->iso($this->decided_at),
                'decided_by' => $this->decided_by !== null ? (int) $this->decided_by : null,
            ],

            // حجز المقعد — مورد فرعي.
            'hold' => [
                'seat_hold_until' => $this->iso($this->seat_hold_until),
                'is_active' => $this->seat_hold_until !== null
                    && $this->status === 'decision'
                    && $this->decision_type === 'accept'
                    && $this->seat_hold_until->isFuture(),
                'hold_expired_at' => $this->iso($this->hold_expired_at),
            ],

            // التسجيل — مورد فرعي.
            'enrollment' => [
                'is_enrolled' => $this->registration_number !== null,
                'registration_number' => $this->registration_number,
                'registered_at' => $this->iso($this->registered_at),
            ],

            // عدد المستندات الناقصة (المطلوبة التي لم تُعتمد).
            // ليس عدد كل المستندات: المعنى مختلف تماماً للعميل
            // الذي يعرض «3 مستندات ناقصة».
            'documents_pending_count' => $this->when(
                $this->relationLoaded('documents') || array_key_exists('documents_count', $this->getAttributes()),
                fn () => $this->documents->filter(
                    fn ($d) => $d->required && $d->status !== 'approved'
                )->count(),
            ),

            // رقم الطلب للعرض (A-سنة-رقم) ومصدر الفرصة كما في قائمة M04 S01.
            'reference' => $this->reference,
            'source_label' => $this->when(
                $this->relationLoaded('opportunity'),
                fn () => \App\Http\Controllers\ApplicationController::sourceLabel($this->resource),
            ),

            // أعمدة القائمة المشتقة (M04 S01): المعالجة · الخطوة التالية · القرار · التسجيل · النواقص.
            // تُحسب من المستندات والمقابلات، فتظهر فقط عند تحميلهما (القائمة والملف).
            'list_state' => $this->when(
                $this->relationLoaded('documents') && $this->relationLoaded('interviews'),
                fn () => ApplicationService::listState($this->resource),
            ),

            'last_activity_at' => $this->iso($this->last_activity_at),
            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
