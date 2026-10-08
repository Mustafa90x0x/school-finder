<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\ApiEnvelope;
use App\Http\Resources\VisitResource;
use App\Models\Visit;
use App\Services\VisitAvailabilityService;
use App\Services\VisitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * M03 S02/S03 — دورة حياة الموعد عبر /api/v1 (الإجراءات نفسها التي في الويب، والقواعد في VisitService):
 * تسجيل الحضور (بعد بدء الموعد) · لم يحضر (بعد انتهائه) · النتيجة · إعادة الجدولة (من التوافر)
 * · تعديل بيانات الحجز (بفحص التعارض المتزامن) · حالة الإجراءات وأسباب المنع · فترات اليوم.
 */
class VisitLifecycleController extends ApiController
{
    public function __construct(
        private readonly VisitService $visits,
        private readonly VisitAvailabilityService $availability,
    ) {}

    private function findVisit(Request $request, int $id): Visit
    {
        $visit = Visit::find($id);
        $this->authorizeRecord($request, $visit, 'M03', 'visit');

        return $visit;
    }

    private function respond(Visit $visit): JsonResponse
    {
        return ApiEnvelope::item(
            VisitResource::make($visit->load(['opportunity', 'branch', 'responsible'])),
            ['actions' => VisitService::actionStates($visit)],
        );
    }

    /**
     * GET /visits/{id}/actions — كل إجراء: مسموح الآن؟ وسبب المنع إن لم يكن.
     */
    public function actions(Request $request, int $id): JsonResponse
    {
        $visit = $this->findVisit($request, $id);

        return ApiEnvelope::item([
            'id' => $visit->id,
            'reference' => $visit->reference,
            'display_status' => $visit->display_status,
            'actions' => VisitService::actionStates($visit),
        ]);
    }

    /** POST /visits/{id}/attend */
    public function attend(Request $request, int $id): JsonResponse
    {
        $visit = $this->findVisit($request, $id);
        $this->assertLevel($request, 'M03');

        $data = $request->validate([
            'outcome_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->respond($this->visits->attend($request->user(), $visit, $data['outcome_notes'] ?? null));
    }

    /** POST /visits/{id}/no-show */
    public function noShow(Request $request, int $id): JsonResponse
    {
        $visit = $this->findVisit($request, $id);
        $this->assertLevel($request, 'M03');

        return $this->respond($this->visits->noShow($request->user(), $visit));
    }

    /** PATCH /visits/{id}/outcome */
    public function outcome(Request $request, int $id): JsonResponse
    {
        $visit = $this->findVisit($request, $id);
        $this->assertLevel($request, 'M03');

        $data = $request->validate([
            'outcome_notes' => ['required', 'string', 'max:2000'],
        ]);

        return $this->respond($this->visits->recordOutcome($request->user(), $visit, $data['outcome_notes']));
    }

    /** PATCH /visits/{id}/reschedule */
    public function reschedule(Request $request, int $id): JsonResponse
    {
        $visit = $this->findVisit($request, $id);
        $this->assertLevel($request, 'M03');

        $data = $request->validate([
            'scheduled_at' => ['required', 'date'],
        ]);

        return $this->respond($this->visits->reschedule($request->user(), $visit, $data['scheduled_at']));
    }

    /** PATCH /visits/{id} — بيانات الحجز؛ version = updated_at كما قُرئ (تعارض متزامن → 409). */
    public function update(Request $request, int $id): JsonResponse
    {
        $visit = $this->findVisit($request, $id);
        $this->assertLevel($request, 'M03');

        $data = $request->validate([
            'type' => ['sometimes', 'required', Rule::in(VisitService::types())],
            'responsible_id' => ['sometimes', 'nullable', 'integer', $this->orgUserRule($request)],
            'expected_attendees' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:20'],
            'location' => ['sometimes', 'nullable', 'string', 'max:120'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'version' => ['nullable', 'string', 'max:40'],
        ]);

        return $this->respond($this->visits->updateDetails(
            $request->user(), $visit, collect($data)->except('version')->all(), $data['version'] ?? null,
        ));
    }

    /** GET /visits/{id}/slots?date=Y-m-d — فترات اليوم من توافر الفرع لإعادة الجدولة. */
    public function slots(Request $request, int $id): JsonResponse
    {
        $visit = $this->findVisit($request, $id);

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        $configured = $visit->branch && $this->availability->isConfigured($visit->branch);

        return ApiEnvelope::item([
            'configured' => $configured,
            'date' => $data['date'],
            'slots' => $configured
                ? $this->availability->slots($visit->branch, Carbon::createFromFormat('Y-m-d', $data['date'])->startOfDay(), (int) $visit->duration_minutes, $visit->responsible_id, $visit->id)
                : [],
        ]);
    }
}
