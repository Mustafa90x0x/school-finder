<?php

namespace App\Http\Controllers\Api\V1\M05;

use App\Exceptions\ApiException;
use App\Exceptions\ErrorCode;
use App\Http\Api\ApiEnvelope;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\AcademicYear;
use App\Models\FeeSchedule;
use App\Models\FeeScheduleItem;
use App\Services\FeeScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * M05 S03 دليل الرسوم عبر /api/v1. التحرير على المسودة m05.record؛
 * الاعتماد والإتاحة للنشر m05.finance.manage.
 */
class FeeScheduleController extends ApiController
{
    use Presents;

    public function __construct(private readonly FeeScheduleService $fees) {}

    private function find(Request $request, int $id): FeeSchedule
    {
        $schedule = FeeSchedule::with('academicYear')->find($id);
        $this->authorizeRecord($request, $schedule, 'M05', 'fee_schedule');

        return $schedule;
    }

    private function item(FeeSchedule $schedule, int $itemId): FeeScheduleItem
    {
        $item = FeeScheduleItem::where('fee_schedule_id', $schedule->id)->find($itemId);

        if (! $item) {
            throw ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => 'fee_schedule_item', 'module' => 'M05']);
        }

        return $item;
    }

    private function lock(Request $request): ?int
    {
        $v = $request->input('lock_version');

        return $v === null || $v === '' ? null : (int) $v;
    }

    /** GET /seats/fee-schedules */
    public function index(Request $request): JsonResponse
    {
        $yearId = $this->filterId($request, 'academic_year_id', AcademicYear::where('organization_id', $this->organizationId($request))->pluck('id')->map('intval')->all());
        $status = $this->filterIn($request, 'status', ['draft', 'approved', 'superseded']);

        $rows = FeeSchedule::where('organization_id', $this->organizationId($request))
            ->when($yearId, fn ($q) => $q->where('academic_year_id', $yearId))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->with('academicYear')
            ->orderByDesc('academic_year_id')->orderByDesc('version')
            ->get();

        return ApiEnvelope::item($rows->map(fn ($s) => $this->scheduleJson($s))->values()->all());
    }

    /** GET /seats/fee-schedules/{id} */
    public function show(Request $request, int $id): JsonResponse
    {
        $schedule = $this->find($request, $id);

        return ApiEnvelope::item($this->scheduleJson($schedule, true), [
            'bound_applications' => \App\Models\Application::where('organization_id', $schedule->organization_id)->where('fee_schedule_id', $schedule->id)->count(),
        ]);
    }

    /** POST /seats/fee-schedules — مسودة فارغة لعام. */
    public function store(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M05');
        $data = $request->validate([
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')->where('organization_id', $this->organizationId($request))],
        ]);

        $draft = $this->fees->createDraft($request->user(), AcademicYear::findOrFail($data['academic_year_id']));

        return ApiEnvelope::created($this->scheduleJson($draft->load('academicYear'), true));
    }

    /** POST /seats/fee-schedules/{id}/copy */
    public function copy(Request $request, int $id): JsonResponse
    {
        $schedule = $this->find($request, $id);
        $this->assertLevel($request, 'M05');

        if ($schedule->status === 'draft') {
            throw \App\Exceptions\DomainRuleViolation::make(FeeScheduleService::NOT_APPROVED, ['schedule' => __('m05.fees.why.copy_needs_approved')]);
        }

        $draft = $this->fees->createDraft($request->user(), $schedule->academicYear, $schedule);

        return ApiEnvelope::created($this->scheduleJson($draft->load('academicYear'), true));
    }

    /** POST /seats/fee-schedules/{id}/approve */
    public function approve(Request $request, int $id): JsonResponse
    {
        $schedule = $this->find($request, $id);
        $this->assertKey($request, 'm05.finance.manage', 'M05');
        $request->validate(['lock_version' => ['nullable', 'integer']]);

        return ApiEnvelope::item($this->scheduleJson($this->fees->approve($request->user(), $schedule, $this->lock($request))->load('academicYear'), true));
    }

    /** POST /seats/fee-schedules/{id}/publish */
    public function publish(Request $request, int $id): JsonResponse
    {
        $schedule = $this->find($request, $id);
        $this->assertKey($request, 'm05.finance.manage', 'M05');

        return ApiEnvelope::item($this->scheduleJson($this->fees->publish($request->user(), $schedule)->load('academicYear')));
    }

    private function itemRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999', 'required_unless:scope,per_branch_grade'],
            'periodicity' => ['required', Rule::in(config('schoolfinder.seats.fee_periodicities'))],
            'mandatory' => ['required', 'boolean'],
            'effective_from' => ['nullable', 'date'],
            'scope' => ['required', Rule::in(config('schoolfinder.seats.fee_scopes'))],
            'scope_note' => ['nullable', 'string', 'max:160'],
            'collect_online' => ['nullable', 'boolean'],
            'lock_version' => ['nullable', 'integer'],
        ];
    }

    private function itemData(array $data): array
    {
        return [
            'name' => $data['name'],
            'amount' => $data['amount'] ?? null,
            'periodicity' => $data['periodicity'],
            'mandatory' => (bool) $data['mandatory'],
            'effective_from' => $data['effective_from'] ?? null,
            'scope' => $data['scope'],
            'scope_note' => $data['scope_note'] ?? null,
            'collect_online' => (bool) ($data['collect_online'] ?? false),
        ];
    }

    /** POST /seats/fee-schedules/{id}/items */
    public function storeItem(Request $request, int $id): JsonResponse
    {
        $schedule = $this->find($request, $id);
        $this->assertLevel($request, 'M05');
        $data = $request->validate($this->itemRules());

        return ApiEnvelope::created($this->itemJson($this->fees->saveItem($request->user(), $schedule, $this->itemData($data), null, $this->lock($request))));
    }

    /** PATCH /seats/fee-schedules/{id}/items/{item} */
    public function updateItem(Request $request, int $id, int $item): JsonResponse
    {
        $schedule = $this->find($request, $id);
        $row = $this->item($schedule, $item);
        $this->assertLevel($request, 'M05');
        $data = $request->validate($this->itemRules());

        return ApiEnvelope::item($this->itemJson($this->fees->saveItem($request->user(), $schedule, $this->itemData($data), $row, $this->lock($request))));
    }

    /** DELETE /seats/fee-schedules/{id}/items/{item} */
    public function destroyItem(Request $request, int $id, int $item): JsonResponse
    {
        $schedule = $this->find($request, $id);
        $row = $this->item($schedule, $item);
        $this->assertLevel($request, 'M05');

        $this->fees->deleteItem($request->user(), $schedule, $row, $this->lock($request));

        return ApiEnvelope::ok();
    }

    /** PUT /seats/fee-schedules/{id}/items/{item}/amounts — amounts[branch_id][grade] = amount|null */
    public function amounts(Request $request, int $id, int $item): JsonResponse
    {
        $schedule = $this->find($request, $id);
        $row = $this->item($schedule, $item);
        $this->assertLevel($request, 'M05');

        $data = $request->validate([
            'amounts' => ['required', 'array'],
            'amounts.*' => ['array'],
            'amounts.*.*' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'lock_version' => ['nullable', 'integer'],
        ]);

        foreach (array_keys($data['amounts']) as $branchId) {
            $this->assertBranchInScope($request, (int) $branchId, 'amounts');
        }

        $this->fees->saveGradeAmounts($request->user(), $schedule, $row, $data['amounts'], $this->scopedBranchIds($request), $this->lock($request));

        return ApiEnvelope::item($this->itemJson($row->fresh('amounts')));
    }
}
