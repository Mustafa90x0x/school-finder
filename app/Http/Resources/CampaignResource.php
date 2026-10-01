<?php

namespace App\Http\Resources;

use App\Services\CampaignService;

/**
 * حملة إعلانية (M07).
 */
class CampaignResource extends Resource
{
    public function toArray($request): array
    {
        $status = (string) $this->status;

        return [
            'id' => (int) $this->id,
            'name' => $this->name,

            'status' => $status,
            'status_label' => CampaignService::statusLabel($status),
            'is_terminal' => in_array($status, CampaignService::terminals(), true),

            'objective' => $this->objective,
            'objective_label' => CampaignService::objectiveLabel($this->objective),

            'channels' => $this->channels,

            'target_grades' => $this->target_grades,
            'target_branches' => $this->target_branches,

            'budget' => $this->budget !== null ? (float) $this->budget : null,
            'currency' => $this->currency,
            'goal_leads' => $this->goal_leads !== null ? (int) $this->goal_leads : null,

            'start_at' => $this->iso($this->start_at),
            'end_at' => $this->iso($this->end_at),
            'notes' => $this->notes ?? null,

            'author_id' => $this->author_id !== null ? (int) $this->author_id : null,
            'author' => Refs::user($this->whenLoaded('author')),

            // متطلبات الإطلاق الناقصة — يبنيها CampaignService::missingForLaunch().
            //
            // من الحاوية لا new: باني CampaignService يطلب
            // AuditLogService، فـ new CampaignService كان خطأ قاتل
            // «Too few arguments» يردّ 500 على أي قراءة تحمل
            // with_launch_requirements — والحقل يُطلب في كل عرض
            // حملة، فالعطل كان في المسار الأكثر استعمالاً.
            'missing_for_launch' => $this->when(
                $request->boolean('with_launch_requirements'),
                fn () => app(CampaignService::class)->missingForLaunch($this->resource),
            ),

            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
