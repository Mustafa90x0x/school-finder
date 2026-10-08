<?php

namespace App\Http\Controllers\Api\V1\M05;

use App\Http\Api\ApiEnvelope;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\M05\DiscountController as WebDiscountController;
use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\DiscountEntitlement;
use App\Models\DiscountRule;
use App\Services\DiscountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * M05 S04 الخصومات والمنح عبر /api/v1. التحرير m05.record؛ الاعتماد والربط والإثبات m05.finance.manage.
 */
class DiscountController extends ApiController
{
    use Presents;

    public function __construct(private readonly DiscountService $discounts) {}

    private function find(Request $request, int $id): DiscountRule
    {
        $rule = DiscountRule::find($id);
        $this->authorizeRecord($request, $rule, 'M05', 'discount_rule');

        return $rule;
    }

    private function lock(Request $request): ?int
    {
        $v = $request->input('lock_version');

        return $v === null || $v === '' ? null : (int) $v;
    }

    /** GET /seats/discounts */
    public function index(Request $request): JsonResponse
    {
        $orgId = $this->organizationId($request);
        $yearId = $this->filterId($request, 'academic_year_id', AcademicYear::where('organization_id', $orgId)->pluck('id')->map('intval')->all());
        $status = $this->filterIn($request, 'status', ['draft', 'approved', 'superseded']);
        $branchIds = $this->scopedBranchIds($request);

        $rules = DiscountRule::where('organization_id', $orgId)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhereIn('branch_id', $branchIds))
            ->when($yearId, fn ($q) => $q->where('academic_year_id', $yearId))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderBy('name')->get();

        $entitlements = DiscountEntitlement::where('organization_id', $orgId)
            ->whereIn('branch_id', $branchIds)
            ->whereIn('discount_rule_id', $rules->pluck('id'))
            ->with('application')->orderByDesc('id')->get();

        return ApiEnvelope::item([
            'rules' => $rules->map(fn ($r) => $this->ruleJson($r))->values()->all(),
            'entitlements' => $entitlements->map(fn ($e) => $this->entitlementJson($e))->values()->all(),
        ], ['impact_value' => null, 'impact_value_note' => __('m05.discounts.bracket.impact_value')]);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate(WebDiscountController::ruleRules($this->organizationId($request)));

        if (isset($data['branch_id'])) {
            $this->assertBranchInScope($request, (int) $data['branch_id']);
        }

        return $data;
    }

    /** POST /seats/discounts */
    public function store(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M05');

        return ApiEnvelope::created($this->ruleJson($this->discounts->create($request->user(), $this->validated($request))));
    }

    /** PATCH /seats/discounts/{id} */
    public function update(Request $request, int $id): JsonResponse
    {
        $rule = $this->find($request, $id);
        $this->assertLevel($request, 'M05');

        return ApiEnvelope::item($this->ruleJson($this->discounts->update($request->user(), $rule, $this->validated($request), $this->lock($request))));
    }

    /** POST /seats/discounts/{id}/approve */
    public function approve(Request $request, int $id): JsonResponse
    {
        $rule = $this->find($request, $id);
        $this->assertKey($request, 'm05.finance.manage', 'M05');
        $request->validate(['lock_version' => ['nullable', 'integer']]);

        return ApiEnvelope::item($this->ruleJson($this->discounts->approve($request->user(), $rule, $this->lock($request))));
    }

    /** POST /seats/discounts/{id}/version */
    public function version(Request $request, int $id): JsonResponse
    {
        $rule = $this->find($request, $id);
        $this->assertLevel($request, 'M05');

        return ApiEnvelope::created($this->ruleJson($this->discounts->newVersion($request->user(), $rule)));
    }

    /** POST /seats/discounts/entitlements */
    public function link(Request $request): JsonResponse
    {
        $orgId = $this->organizationId($request);
        $data = $request->validate([
            'discount_rule_id' => ['required', 'integer', Rule::exists('discount_rules', 'id')->where('organization_id', $orgId)],
            'application_id' => ['required', 'integer'],
        ]);

        $application = Application::find($data['application_id']);
        $this->authorizeRecord($request, $application, 'M05', 'application');
        $this->assertKey($request, 'm05.finance.manage', 'M05');

        $entitlement = $this->discounts->link($request->user(), DiscountRule::findOrFail($data['discount_rule_id']), $application);

        return ApiEnvelope::created($this->entitlementJson($entitlement->load('application')));
    }

    /** POST /seats/discounts/entitlements/{id}/resolve */
    public function resolve(Request $request, int $id): JsonResponse
    {
        $entitlement = DiscountEntitlement::with('application')->find($id);
        $this->authorizeRecord($request, $entitlement, 'M05', 'discount_entitlement');
        $this->assertKey($request, 'm05.finance.manage', 'M05');

        $data = $request->validate([
            'status' => ['required', Rule::in(['applied', 'not_eligible'])],
            'note' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        return ApiEnvelope::item($this->entitlementJson($this->discounts->resolve($request->user(), $entitlement, $data['status'], $data['note'])->load('application')));
    }
}
