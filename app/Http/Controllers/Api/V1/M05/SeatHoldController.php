<?php

namespace App\Http\Controllers\Api\V1\M05;

use App\Http\Api\ApiEnvelope;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\Application;
use App\Models\Capacity;
use App\Models\SeatHold;
use App\Services\SeatHoldService;
use App\Services\SeatScreenService;
use App\Services\SeatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * M05 S01/S02 عبر /api/v1 — مصفوفة المقاعد (قراءة + حفظ دفعة) والحجوزات بدورة حياتها.
 * القراءة بصلاحية الشاشة (بوابة المجموعة)؛ الكتابة m05.record داخل النطاق.
 */
class SeatHoldController extends ApiController
{
    use Presents;

    public function __construct(
        private readonly SeatScreenService $screens,
        private readonly SeatHoldService $holds,
        private readonly SeatService $seats,
    ) {}

    /** @return array{year: ?int, branch: ?int, stage: ?string} */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'academic_year_id' => ['nullable', 'integer', Rule::exists('academic_years', 'id')->where('organization_id', $this->organizationId($request))],
            'branch_id' => ['nullable', 'integer', Rule::in($this->scopedBranchIds($request))],
            'stage' => ['nullable', Rule::in([...config('schoolfinder.seats.stages', []), 'none'])],
        ]);

        return [
            'year' => isset($data['academic_year_id']) ? (int) $data['academic_year_id'] : null,
            'branch' => isset($data['branch_id']) ? (int) $data['branch_id'] : null,
            'stage' => $data['stage'] ?? null,
        ];
    }

    /** GET /seats/matrix */
    public function matrix(Request $request): JsonResponse
    {
        $m = $this->screens->matrix($request->user(), $this->filters($request));

        return ApiEnvelope::item([
            'groups' => $m['groups']->map(fn ($g) => [
                'stage' => $g['stage'] === 'none' ? null : $g['stage'],
                'label' => $g['label'],
                'approved' => $g['approved'],
                'registered' => $g['registered'],
                'holds' => $g['holds'],
                'available' => $g['available'],
                'rows' => $g['rows']->map(fn ($r) => [
                    'capacity_id' => $r['capacity']->id,
                    'branch_id' => $r['capacity']->branch_id,
                    'academic_year_id' => $r['capacity']->academic_year_id,
                    'grade' => $r['capacity']->grade,
                    'approved' => (int) $r['capacity']->approved,
                    'continuing' => $r['continuing'],
                    'new_enrolled' => $r['new'],
                    'registered' => $r['registered'],
                    'holds' => $r['holds'],
                    'minimum' => $r['min'],
                    'available' => $r['available'],
                    'occupancy_pct' => $r['pct'],
                    'low' => $r['low'],
                ])->values()->all(),
            ])->values()->all(),
            'totals' => $m['totals'],
            'low_threshold' => $m['threshold'],
        ], ['equation' => 'available = approved - (continuing + new_enrolled) - holds']);
    }

    /** PATCH /seats/matrix — حفظ السعة دفعة (لا خفض تحت الحدّ الأدنى). */
    public function updateMatrix(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M05');

        $data = $request->validate([
            'capacities' => ['required', 'array', 'min:1', 'max:500'],
            'capacities.*' => ['required', 'integer', 'min:0', 'max:100000'],
        ]);

        $allowed = Capacity::query()
            ->where('organization_id', $this->organizationId($request))
            ->whereIn('branch_id', $this->scopedBranchIds($request))
            ->whereIn('id', array_map('intval', array_keys($data['capacities'])))
            ->get();

        foreach (array_keys($data['capacities']) as $id) {
            if (! $allowed->contains('id', (int) $id)) {
                $this->authorizeRecord($request, Capacity::find($id), 'M05', 'capacity');
            }
        }

        $changed = $this->seats->updateCapacities($request->user(), $data['capacities'], $allowed);

        return ApiEnvelope::item(['changed' => $changed]);
    }

    /** GET /seats/holds */
    public function index(Request $request): JsonResponse
    {
        $view = $this->filterIn($request, 'view', SeatScreenService::HOLD_VIEWS) ?? 'all';
        $h = $this->screens->holds($request->user(), $this->filters($request) + ['view' => $view]);

        return ApiEnvelope::item(
            $h['rows']->map(fn ($r) => $this->holdJson($r['hold']) + ['capacity' => $r['capacity']])->values()->all(),
            [
                'view' => $view,
                'views' => $h['views'],
                'policy' => ['hold_days' => $h['holdDays'], 'extension_max' => $h['extMax'], 'extension_days' => $h['extDays'], 'auto_release' => $h['autoRelease']],
                'pipeline' => $h['pipeline'],
            ],
        );
    }

    /** POST /seats/holds */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['application_id' => ['required', 'integer']]);
        $application = Application::find($data['application_id']);
        $this->authorizeRecord($request, $application, 'M05', 'application');
        $this->assertLevel($request, 'M05');

        $hold = $this->holds->create($request->user(), $application);

        return ApiEnvelope::created($this->holdJson($hold->load('application')));
    }

    private function findHold(Request $request, int $id): SeatHold
    {
        $hold = SeatHold::with('application')->find($id);
        $this->authorizeRecord($request, $hold, 'M05', 'seat_hold');
        $this->assertLevel($request, 'M05');

        return $hold;
    }

    /** POST /seats/holds/{id}/extend */
    public function extend(Request $request, int $id): JsonResponse
    {
        $hold = $this->findHold($request, $id);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);

        return ApiEnvelope::item($this->holdJson($this->holds->extend($request->user(), $hold, $data['reason'])->load('application')));
    }

    /** POST /seats/holds/{id}/release */
    public function release(Request $request, int $id): JsonResponse
    {
        $hold = $this->findHold($request, $id);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);

        return ApiEnvelope::item($this->holdJson($this->holds->release($request->user(), $hold, $data['reason'])->load('application')));
    }

    /** POST /seats/holds/{id}/convert */
    public function convert(Request $request, int $id): JsonResponse
    {
        $hold = $this->findHold($request, $id);
        $data = $request->validate(['registration_number' => ['nullable', 'string', 'max:40']]);

        return ApiEnvelope::item($this->holdJson($this->holds->convert($request->user(), $hold, $data['registration_number'] ?? null)->load('application')));
    }
}
