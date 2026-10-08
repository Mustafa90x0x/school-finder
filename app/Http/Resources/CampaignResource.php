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

            // M07 S01: الحالة المعروضة (منها «blocked» لحملة نشطة/موقوفة يتعذر تشغيلها) وسببها، ورقم الإصدار.
            'display_state' => ($display = app(\App\Services\Ads\CampaignOpsService::class)->displayState($this->resource))['key'],
            'blocked_reason' => $display['reason'],
            'version' => (int) ($this->version ?? 1),
            'copied_from_id' => $this->copied_from_id !== null ? (int) $this->copied_from_id : null,
            'pending_package' => $this->pending_package ?? null,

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

            // معالج الويب — الخطوة 1: الاستهداف والنتيجة.
            'outcome' => $this->outcome ?? null,
            'outcome_label' => $this->outcome ? __('messages.campaigns.outcomes.'.$this->outcome) : null,
            'branch_id' => $this->branch_id !== null ? (int) $this->branch_id : null,
            'academic_year_id' => $this->academic_year_id !== null ? (int) $this->academic_year_id : null,
            'governorate' => $this->governorate ?? null,
            'area' => $this->area ?? null,
            'neighborhoods' => $this->neighborhoods ?? [],
            'stages' => $this->stages ?? [],
            'curricula' => $this->curricula ?? [],

            // الخطوة 2: المحتوى الإبداعي.
            'headline' => $this->headline ?? null,
            'body' => $this->body ?? null,
            'cta' => $this->cta ?? null,
            'cta_label' => $this->cta ? __('messages.campaigns.ctas.'.$this->cta) : null,
            'landing_url' => $this->landing_url ?? null,
            'image_url' => $this->image_path ? route('api.v1.campaigns.image', ['id' => $this->id]) : null,

            // الخطوة 3: الباقة والجدولة والدفع.
            'package' => $this->package ?? null,
            'package_name' => $this->package ? __('messages.campaigns.packages.'.$this->package.'.name') : null,
            'placements' => $this->package ? (CampaignService::packages()[$this->package]['placements'] ?? []) : [],
            'amount_due' => CampaignService::amountFor($this->package ?? null, $this->start_at, $this->end_at),
            'payment' => [
                'state' => $this->paid_at ? 'paid' : ($this->payment_requested_at ? 'requested' : 'unpaid'),
                'paid_at' => $this->iso($this->paid_at ?? null),
                'paid_amount' => $this->paid_amount !== null ? (float) $this->paid_amount : null,
                'paid_by' => $this->paid_by !== null ? (int) $this->paid_by : null,
                'invoice_id' => $this->invoice_id !== null ? (int) $this->invoice_id : null,
                'payment_method_id' => $this->payment_method_id !== null ? (int) $this->payment_method_id : null,
                'requested_at' => $this->iso($this->payment_requested_at ?? null),
                'requested_by' => $this->payment_requested_by !== null ? (int) $this->payment_requested_by : null,
            ],

            // الخطوة 4: شروط الإطلاق (مع with_launch_requirements) — لحملة المعالج فقط.
            'launch_checks' => $this->when(
                $request->boolean('with_launch_requirements') && filled($this->outcome),
                fn () => app(CampaignService::class)->launchChecks($this->resource),
            ),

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
