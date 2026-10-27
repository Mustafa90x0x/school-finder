<?php

namespace App\Http\Resources;

/**
 * فرصة مختصرة (M02) — للوحات المعلومات والقوائم الجانبية.
 *
 * لا تُعاد استفسارات ولا طلبات ولا زيارات: شاشة اللوحة لا تحمل
 * هذه القوائم، وإعادتها يجعل كل بطاقة من 200 حقل.
 */
class OpportunityBriefResource extends Resource
{
    public function toArray($request): array
    {
        return [
            'id' => (int) $this->id,
            'full_name' => $this->full_name,
            'grade' => $this->grade,
            'status' => $this->status,
            'stage_label' => $this->stage_label,
            'stage_color' => $this->stage_color,
            'branch_id' => $this->branch_id !== null ? (int) $this->branch_id : null,
            'branch' => Refs::branch($this->whenLoaded('branch')),
            // تطبيق الهاتف (مضاف): هوية صاحب المحادثة في القوائم بلا نداء إضافي.
            'reference' => $this->reference,
            'phone' => $this->phone,
            'guardian_name' => $this->guardian_name,
            'guardian_relation' => $this->guardian_relation,
            'contact_name' => $this->contact_name,
            'guardian_role_label' => $this->guardian_role_label,
            'assigned_to' => $this->assigned_to !== null ? (int) $this->assigned_to : null,
            'assignee' => Refs::user($this->whenLoaded('assignee')),
            'next_follow_up_at' => $this->iso($this->next_follow_up_at),
            'last_activity_at' => $this->iso($this->last_activity_at),
        ];
    }
}
