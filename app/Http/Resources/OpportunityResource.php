<?php

namespace App\Http\Resources;

use App\Services\OpportunityService;

/**
 * فرصة (M02 lead).
 *
 * الحالة تُعاد بمفتاحها (status) لا بنصّها العربي: العميل يعرض
 * الترجمة محلياً، والقيمة يجب أن تبقى قابلة للمقارنة والترتيب.
 */
class OpportunityResource extends Resource
{
    public function toArray($request): array
    {
        $status = (string) $this->status;

        return [
            'id' => (int) $this->id,
            'status' => $status,
            'status_label' => OpportunityService::stageLabel($status),
            'status_order' => OpportunityService::stageOrder($status),
            'is_terminal' => OpportunityService::stageIsTerminal($status),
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
            'preferred_language' => $this->preferred_language,
            'interests' => $this->interests,

            'source' => $this->source,
            'notes' => $this->notes,

            'branch_id' => $this->branch_id !== null ? (int) $this->branch_id : null,
            'branch' => Refs::branch($this->whenLoaded('branch')),
            'academic_year_id' => $this->academic_year_id !== null ? (int) $this->academic_year_id : null,
            'academic_year' => Refs::academicYear($this->whenLoaded('academicYear')),

            'assigned_to' => $this->assigned_to !== null ? (int) $this->assigned_to : null,
            'assignee' => Refs::user($this->whenLoaded('assignee')),
            'created_by' => $this->created_by !== null ? (int) $this->created_by : null,
            'campaign_id' => $this->campaign_id !== null ? (int) $this->campaign_id : null,

            'inquiries_count' => $this->whenCounted('inquiries'),

            /*
             * Phase 2 (C-1/C-2) — حقول مضافة لا تمس العقد القائم: `status` القديم يبقى كما هو أعلاه.
             * crm_stage = مرحلة CRM (new…converted)، outcome = open/closed، والاكتمال مشتق مركزياً.
             */
            'crm_stage' => (string) $this->crm_stage,
            'crm_stage_label' => OpportunityService::crmStageLabel((string) $this->crm_stage),
            'crm_stage_color' => OpportunityService::crmStageColor((string) $this->crm_stage),
            'crm_stage_order' => OpportunityService::crmStageOrder((string) $this->crm_stage),
            'outcome' => (string) $this->outcome,
            'close_reason' => $this->close_reason,
            'close_reason_label' => $this->close_reason_label,
            'closed_at' => $this->iso($this->closed_at),
            'closed_by' => $this->closed_by !== null ? (int) $this->closed_by : null,
            'ready_at' => $this->iso($this->ready_at),
            'completeness' => OpportunityService::completeness($this->resource),
            'reference' => $this->reference,

            'next_follow_up_at' => $this->iso($this->next_follow_up_at),
            'last_activity_at' => $this->iso($this->last_activity_at),
            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
