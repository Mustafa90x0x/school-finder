<?php

namespace App\Http\Controllers\M05;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\DiscountEntitlement;
use App\Models\DiscountRule;
use App\Services\DiscountService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * M05 S04 — الخصومات والمنح: إضافة قاعدة · تعديل مسودة · اعتماد · إصدار جديد · ربط استحقاق بطلب · إثبات.
 * التحرير بـ m05.record؛ الاعتماد والربط والإثبات بالصلاحية المالية m05.finance.manage.
 */
class DiscountController extends Controller
{
    use GatesM05;

    public function __construct(private DiscountService $discounts) {}

    public static function ruleRules(int $organizationId): array
    {
        return [
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')->where('organization_id', $organizationId)],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('organization_id', $organizationId)],
            'stage' => ['nullable', Rule::in(config('schoolfinder.seats.stages'))],
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(config('schoolfinder.seats.discount_kinds'))],
            'value' => ['nullable', 'numeric', 'min:0', 'max:9999999', Rule::when(fn ($i) => in_array($i['kind'] ?? null, ['percentage', 'grant'], true), ['max:100'])],
            'eligibility' => ['required', Rule::in(config('schoolfinder.seats.discount_eligibility'))],
            'eligibility_text' => ['nullable', 'string', 'max:255'],
            'eligibility_deadline' => ['nullable', 'date'],
            'eligibility_min_children' => ['nullable', 'integer', 'min:2', 'max:20'],
            'usage_limit' => ['nullable', Rule::in(config('schoolfinder.seats.discount_limits'))],
            'usage_limit_count' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'lock_version' => ['nullable', 'integer'],
        ];
    }

    private function branchOk(Request $request, ?int $branchId): bool
    {
        return $branchId === null || in_array($branchId, \App\Services\SeatScreenService::branchIds($request->user()), true);
    }

    private function back(?int $yearId = null): string
    {
        return route('seats.index', array_filter(['tab' => 'discounts', 'year' => $yearId]));
    }

    public function store(Request $request): Response
    {
        if ($deny = $this->gate($request, null, null)) {
            return $deny;
        }

        $data = $request->validateWithBag('m05', self::ruleRules((int) $request->user()->organization_id));

        if (! $this->branchOk($request, isset($data['branch_id']) ? (int) $data['branch_id'] : null)) {
            return $this->deny('m05.record', true);
        }

        return $this->attempt(
            fn () => $this->discounts->create($request->user(), $data),
            __('m05.discounts.flash.created'),
            $this->back((int) $data['academic_year_id']),
        );
    }

    public function update(Request $request, DiscountRule $rule): Response
    {
        if ($deny = $this->gate($request, (int) $rule->organization_id, $rule->branch_id ? (int) $rule->branch_id : null)) {
            return $deny;
        }

        $data = $request->validateWithBag('m05', self::ruleRules((int) $request->user()->organization_id));

        if (! $this->branchOk($request, isset($data['branch_id']) ? (int) $data['branch_id'] : null)) {
            return $this->deny('m05.record', true);
        }

        return $this->attempt(
            fn () => $this->discounts->update($request->user(), $rule, $data, isset($data['lock_version']) ? (int) $data['lock_version'] : null),
            __('m05.discounts.flash.updated'),
        );
    }

    public function approve(Request $request, DiscountRule $rule): Response
    {
        if ($deny = $this->gate($request, (int) $rule->organization_id, $rule->branch_id ? (int) $rule->branch_id : null, 'finance')) {
            return $deny;
        }

        $lock = $request->input('lock_version');

        return $this->attempt(
            fn () => $this->discounts->approve($request->user(), $rule, $lock !== null && $lock !== '' ? (int) $lock : null),
            __('m05.discounts.flash.approved'),
        );
    }

    public function version(Request $request, DiscountRule $rule): Response
    {
        if ($deny = $this->gate($request, (int) $rule->organization_id, $rule->branch_id ? (int) $rule->branch_id : null)) {
            return $deny;
        }

        return $this->attempt(
            fn () => $this->discounts->newVersion($request->user(), $rule),
            __('m05.discounts.flash.versioned'),
        );
    }

    public function link(Request $request): Response
    {
        $orgId = (int) $request->user()->organization_id;
        $data = $request->validateWithBag('m05', [
            'discount_rule_id' => ['required', 'integer', Rule::exists('discount_rules', 'id')->where('organization_id', $orgId)],
            'application_id' => ['required', 'integer', Rule::exists('applications', 'id')->where('organization_id', $orgId)],
        ]);

        $application = Application::findOrFail($data['application_id']);
        $rule = DiscountRule::findOrFail($data['discount_rule_id']);

        if ($deny = $this->gate($request, (int) $application->organization_id, (int) $application->branch_id, 'finance')) {
            return $deny;
        }

        return $this->attempt(
            fn () => $this->discounts->link($request->user(), $rule, $application),
            __('m05.discounts.flash.linked'),
        );
    }

    public function resolve(Request $request, DiscountEntitlement $entitlement): Response
    {
        if ($deny = $this->gate($request, (int) $entitlement->organization_id, (int) $entitlement->branch_id, 'finance')) {
            return $deny;
        }

        $data = $request->validateWithBag('m05', [
            'status' => ['required', Rule::in(['applied', 'not_eligible'])],
            'note' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        return $this->attempt(
            fn () => $this->discounts->resolve($request->user(), $entitlement, $data['status'], $data['note']),
            __('m05.discounts.flash.resolved'),
        );
    }
}
