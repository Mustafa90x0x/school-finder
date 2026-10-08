<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Exceptions\ErrorCode;
use App\Http\Api\ApiEnvelope;
use App\Models\Branch;
use App\Models\User;
use App\Models\VisitAvailabilityException;
use App\Models\VisitCoordinator;
use App\Services\VisitAvailabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * M03 S04 — توافر الفرع عبر /api/v1: القراءة بنطاق الشاشة، والكتابة بصلاحية m03.record،
 * والفرع داخل نطاق المستخدم دائماً. القواعد في VisitAvailabilityService (نفسها في الويب).
 */
class VisitAvailabilityController extends ApiController
{
    public function __construct(private readonly VisitAvailabilityService $availability) {}

    private function branch(Request $request, mixed $id, string $field = 'branch_id'): Branch
    {
        if (! is_numeric($id)) {
            throw ApiException::field(ErrorCode::REQUIRED, $field);
        }

        $branch = Branch::find((int) $id);
        $this->authorizeRecord($request, $branch ? (object) ['organization_id' => $branch->organization_id, 'branch_id' => $branch->id] : null, 'M03', 'branch');

        return $branch;
    }

    private function payload(Branch $branch): array
    {
        $settings = $this->availability->settingsFor($branch);
        $weekly = $this->availability->weeklyHours($branch);

        return [
            'branch_id' => $branch->id,
            'configured' => $weekly->isNotEmpty(),
            'week' => collect(VisitAvailabilityService::WEEKDAYS)->map(fn ($d) => [
                'weekday' => $d,
                'is_open' => (bool) $weekly->get($d)?->is_open,
                'opens_at' => $weekly->get($d)?->opens_at,
                'closes_at' => $weekly->get($d)?->closes_at,
                'close_blocker' => $weekly->get($d)?->is_open ? $this->availability->closeDayBlocker($branch, $d) : null,
            ])->values()->all(),
            'exceptions' => $this->availability->exceptions($branch)->map(fn (VisitAvailabilityException $e) => [
                'id' => $e->id,
                'date' => $e->date->toDateString(),
                'starts_at' => $e->starts_at,
                'ends_at' => $e->ends_at,
                'full_day' => $e->isFullDay(),
                'reason' => $e->reason,
            ])->values()->all(),
            'concurrent_capacity' => $settings->concurrent_capacity,
            'capacity_floor' => $this->availability->capacityFloor($branch),
            'booking_paused' => $settings->isPaused(),
            'booking_paused_at' => $settings->booking_paused_at?->toIso8601String(),
            'coordinators' => $this->availability->coordinators($branch)->map(fn ($c) => [
                'id' => $c['row']?->id,
                'user_id' => $c['user']->id,
                'name' => $c['user']->name,
                'configured' => $c['configured'],
                'concurrent_capacity' => $c['capacity'],
                'accepting_new' => $c['accepting'],
                'live' => $c['live']->count(),
                'peak' => $c['peak'],
            ])->values()->all(),
            'conflicts' => $this->availability->conflicts($branch),
            'appointment' => [
                'buffer_minutes' => $this->availability->bufferMinutes($branch->organization),
                'max_advance_days' => $this->availability->maxAdvanceDays($branch->organization),
            ],
        ];
    }

    /** GET /visits/availability?branch_id= */
    public function show(Request $request): JsonResponse
    {
        return ApiEnvelope::item($this->payload($this->branch($request, $request->query('branch_id'))));
    }

    /** POST /visits/availability/setup */
    public function setup(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M03');
        $branch = $this->branch($request, $request->input('branch_id'));
        $this->availability->setupWeek($request->user(), $branch);

        return ApiEnvelope::item($this->payload($branch));
    }

    /** PUT /visits/availability/week */
    public function week(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M03');
        $branch = $this->branch($request, $request->input('branch_id'));

        $rules = ['branch_id' => ['required', 'integer'], 'days' => ['required', 'array']];
        foreach (VisitAvailabilityService::WEEKDAYS as $d) {
            $rules["days.$d.is_open"] = ['nullable', 'boolean'];
            $rules["days.$d.opens_at"] = ['nullable', 'regex:'.VisitAvailabilityService::TIME_REGEX];
            $rules["days.$d.closes_at"] = ['nullable', 'regex:'.VisitAvailabilityService::TIME_REGEX];
        }
        $data = $request->validate($rules);

        $this->availability->saveWeek($request->user(), $branch, $data['days']);

        return ApiEnvelope::item($this->payload($branch));
    }

    /** POST /visits/availability/days/{weekday} — إغلاق اليوم / إعادة فتحه. */
    public function toggleDay(Request $request, string $weekday): JsonResponse
    {
        $this->assertLevel($request, 'M03');
        $branch = $this->branch($request, $request->input('branch_id'));
        $this->availability->toggleDay($request->user(), $branch, $weekday);

        return ApiEnvelope::item($this->payload($branch));
    }

    /** POST /visits/availability/exceptions */
    public function storeException(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M03');
        $branch = $this->branch($request, $request->input('branch_id'));

        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'starts_at' => ['nullable', 'regex:'.VisitAvailabilityService::TIME_REGEX],
            'ends_at' => ['nullable', 'regex:'.VisitAvailabilityService::TIME_REGEX],
            'reason' => ['required', 'string', 'max:120'],
        ]);

        $exception = $this->availability->addException($request->user(), $branch, $data);

        return ApiEnvelope::created(['id' => $exception->id] + $this->payload($branch));
    }

    /** DELETE /visits/availability/exceptions/{id} */
    public function destroyException(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M03');
        $exception = VisitAvailabilityException::find($id);
        $this->authorizeRecord($request, $exception, 'M03', 'availability_exception');
        $branch = $exception->branch;

        $this->availability->deleteException($request->user(), $exception);

        return ApiEnvelope::item($this->payload($branch));
    }

    /** PATCH /visits/availability/capacity */
    public function capacity(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M03');
        $branch = $this->branch($request, $request->input('branch_id'));
        $data = $request->validate(['branch_id' => ['required', 'integer'], 'capacity' => ['required', 'integer', 'min:0', 'max:50']]);

        $this->availability->setCapacity($request->user(), $branch, (int) $data['capacity']);

        return ApiEnvelope::item($this->payload($branch));
    }

    /** PATCH /visits/availability/pause */
    public function pause(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M03');
        $branch = $this->branch($request, $request->input('branch_id'));
        $data = $request->validate(['branch_id' => ['required', 'integer'], 'paused' => ['required', 'boolean']]);

        $this->availability->setPaused($request->user(), $branch, (bool) $data['paused']);

        return ApiEnvelope::item($this->payload($branch));
    }

    /** POST /visits/availability/coordinators */
    public function storeCoordinator(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M03');
        $branch = $this->branch($request, $request->input('branch_id'));
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'user_id' => ['required', 'integer', $this->orgUserRule($request)],
            'concurrent_capacity' => ['required', 'integer', 'min:1', 'max:20'],
        ]);

        $row = $this->availability->addCoordinator($request->user(), $branch, User::findOrFail($data['user_id']), (int) $data['concurrent_capacity']);

        return ApiEnvelope::created(['id' => $row->id] + $this->payload($branch));
    }

    /** PATCH /visits/availability/coordinators/{id} */
    public function updateCoordinator(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M03');
        $row = VisitCoordinator::find($id);
        $this->authorizeRecord($request, $row, 'M03', 'visit_coordinator');

        $data = $request->validate([
            'accepting_new' => ['sometimes', 'required', 'boolean'],
            'concurrent_capacity' => ['sometimes', 'required', 'integer', 'min:1', 'max:20'],
        ]);

        $this->availability->updateCoordinator($request->user(), $row, $data);

        return ApiEnvelope::item($this->payload($row->branch));
    }
}
