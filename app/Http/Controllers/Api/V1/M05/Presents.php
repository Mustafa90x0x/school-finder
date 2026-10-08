<?php

namespace App\Http\Controllers\Api\V1\M05;

use App\Models\DiscountEntitlement;
use App\Models\DiscountRule;
use App\Models\FeeSchedule;
use App\Models\FeeScheduleItem;
use App\Models\SeatHold;
use App\Services\DiscountService;
use App\Services\FeeScheduleService;
use App\Services\SeatHoldService;

/** تمثيل JSON لكيانات M05 الجديدة (أسماء حقول ثابتة؛ التواريخ ISO-8601). */
trait Presents
{
    protected function iso($date): ?string
    {
        return $date?->toIso8601String();
    }

    protected function holdJson(SeatHold $h): array
    {
        return [
            'id' => $h->id,
            'number' => $h->number,
            'status' => $h->status,
            'application_id' => $h->application_id,
            'application_reference' => $h->application?->reference,
            'student' => $h->application?->full_name,
            'branch_id' => $h->branch_id,
            'academic_year_id' => $h->academic_year_id,
            'grade' => $h->grade,
            'starts_at' => $this->iso($h->starts_at),
            'ends_at' => $this->iso($h->ends_at),
            'original_ends_at' => $this->iso($h->original_ends_at),
            'extension_count' => (int) $h->extension_count,
            'extension_reason' => $h->extension_reason,
            'released_at' => $this->iso($h->released_at),
            'release_reason' => $h->release_reason,
            'converted_at' => $this->iso($h->converted_at),
            'registration_number' => $h->registration_number,
            'expiring' => SeatHoldService::isExpiring($h),
            'actions' => SeatHoldService::actionStates($h),
        ];
    }

    protected function scheduleJson(FeeSchedule $s, bool $withItems = false): array
    {
        $data = [
            'id' => $s->id,
            'academic_year_id' => $s->academic_year_id,
            'label' => FeeScheduleService::label($s),
            'version' => $s->version,
            'status' => $s->status,
            'published' => $s->published_at !== null,
            'effective_from' => $s->effective_from?->toDateString(),
            'approved_at' => $this->iso($s->approved_at),
            'approved_by' => $s->approved_by,
            'published_at' => $this->iso($s->published_at),
            'published_by' => $s->published_by,
            'copied_from_id' => $s->copied_from_id,
            'lock_version' => (int) $s->lock_version,
        ];

        if ($withItems) {
            $s->loadMissing('items.amounts');
            $data['items'] = $s->items->map(fn (FeeScheduleItem $i) => $this->itemJson($i))->values()->all();
            $data['approval_gaps'] = $s->isDraft() ? FeeScheduleService::approvalGaps($s) : [];
        }

        return $data;
    }

    protected function itemJson(FeeScheduleItem $i): array
    {
        return [
            'id' => $i->id,
            'name' => $i->name,
            'amount' => $i->amount !== null ? (float) $i->amount : null,
            'periodicity' => $i->periodicity,
            'mandatory' => (bool) $i->mandatory,
            'effective_from' => $i->effective_from?->toDateString(),
            'scope' => $i->scope,
            'scope_note' => $i->scope_note,
            'collect_online' => (bool) $i->collect_online,
            'amounts' => $i->variesByGrade()
                ? $i->amounts->map(fn ($a) => ['branch_id' => $a->branch_id, 'grade' => $a->grade, 'amount' => (float) $a->amount])->values()->all()
                : [],
        ];
    }

    protected function ruleJson(DiscountRule $r): array
    {
        return [
            'id' => $r->id,
            'academic_year_id' => $r->academic_year_id,
            'branch_id' => $r->branch_id,
            'stage' => $r->stage,
            'name' => $r->name,
            'kind' => $r->kind,
            'value' => $r->value !== null ? (float) $r->value : null,
            'value_label' => DiscountService::valueLabel($r),
            'eligibility' => $r->eligibility,
            'eligibility_text' => $r->eligibility_text,
            'eligibility_label' => DiscountService::eligibilityLabel($r),
            'eligibility_deadline' => $r->eligibility_deadline?->toDateString(),
            'eligibility_min_children' => $r->eligibility_min_children,
            'usage_limit' => $r->usage_limit,
            'usage_limit_count' => $r->usage_limit_count,
            'usage_limit_label' => DiscountService::limitLabel($r),
            'status' => $r->status,
            'version' => $r->version,
            'supersedes_id' => $r->supersedes_id,
            'approved_at' => $this->iso($r->approved_at),
            'approval_gaps' => $r->status === 'draft' ? DiscountService::approvalGaps($r) : [],
            'lock_version' => (int) $r->lock_version,
        ];
    }

    protected function entitlementJson(DiscountEntitlement $e): array
    {
        return [
            'id' => $e->id,
            'discount_rule_id' => $e->discount_rule_id,
            'application_id' => $e->application_id,
            'application_reference' => $e->application?->reference,
            'branch_id' => $e->branch_id,
            'fee_schedule_id' => $e->fee_schedule_id,
            'status' => $e->status,
            'result_code' => $e->result_code,
            'result_note' => $e->result_note,
            'decided_at' => $this->iso($e->decided_at),
        ];
    }
}
