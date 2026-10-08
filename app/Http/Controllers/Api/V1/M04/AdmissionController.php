<?php

namespace App\Http\Controllers\Api\V1\M04;

use App\Exceptions\ApiException;
use App\Exceptions\ErrorCode;
use App\Http\Api\ApiEnvelope;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\ApplicationExceptionRecord;
use App\Models\Interview;
use App\Services\ApplicationService;
use App\Services\AuditLogService;
use App\Services\M04\AdmissionQueueService;
use App\Services\M04\AdmissionState;
use App\Services\M04\AssessmentService;
use App\Services\M04\DecisionService;
use App\Services\M04\DocumentReviewService;
use App\Services\M04\EnrollmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * M04 — واجهة /api/v1 لشاشات لوحة التصميم ص 6، 16–23: الحالة المشتقة، الطوابير الأربعة،
 * ومراجعة المستندات والتقييم والقرار وإصداراته والحجز والتسجيل والاستثناءات.
 * القراءة بمستوى الشاشة (api.module:M04)، والكتابة بمستوى m04.record — نفس قواعد الويب (الخدمات نفسها).
 */
class AdmissionController extends ApiController
{
    public function __construct(
        private readonly DocumentReviewService $docs,
        private readonly AssessmentService $assessments,
        private readonly DecisionService $decisions,
        private readonly EnrollmentService $enrollment,
        private readonly ApplicationService $applications,
    ) {}

    private function findApplication(Request $request, int $id): Application
    {
        $application = Application::find($id);
        $this->authorizeRecord($request, $application, 'M04', 'application');

        return $application;
    }

    private function findDocument(Application $application, int $document): ApplicationDocument
    {
        $doc = ApplicationDocument::where('application_id', $application->id)->whereKey($document)->first();
        if ($doc === null) {
            throw ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => 'document', 'module' => 'M04']);
        }

        return $doc;
    }

    private function findRecord(Application $application, int $record): Interview
    {
        $interview = Interview::where('application_id', $application->id)->whereKey($record)->first();
        if ($interview === null) {
            throw ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => 'assessment', 'module' => 'M04']);
        }

        return $interview;
    }

    private function filters(Request $request): array
    {
        $data = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'grade' => ['nullable', 'string', 'max:80'],
            'academic_year_id' => ['nullable', 'integer'],
            'assigned_to' => ['nullable'],
            'type' => ['nullable', 'string', 'max:40'],
            'kind' => ['nullable', Rule::in(config('m04.assessment.components', []))],
            'assessor_id' => ['nullable', 'integer'],
        ]);

        return [
            'branch' => $data['branch_id'] ?? null, 'grade' => $data['grade'] ?? null, 'year' => $data['academic_year_id'] ?? null,
            'assignee' => $data['assigned_to'] ?? null, 'type' => $data['type'] ?? null, 'kind' => $data['kind'] ?? null,
            'assessor' => $data['assessor_id'] ?? null,
        ];
    }

    /* ------------------------------------------------------------------ */
    /* تمثيل                                                                */
    /* ------------------------------------------------------------------ */

    private function state(Request $request, Application $a): array
    {
        $a->loadMissing(['documents', 'interviews', 'exceptionRecords', 'decisions', 'organization']);
        $canWrite = \App\Services\PermissionScopeService::can($request->user(), 'M04', 'record');
        $canPreview = \App\Services\PermissionScopeService::can($request->user(), 'M04', 'document');
        $gaps = AdmissionState::gaps($a);

        return [
            'id' => (int) $a->id,
            'reference' => $a->reference,
            'status' => $a->status,
            'stage' => AdmissionState::stage($a),
            'stage_label' => AdmissionState::t('stage.'.AdmissionState::stage($a)),
            'gaps' => $gaps ? ['label' => $gaps['label'], 'count' => $gaps['count']] : null,
            'next_step' => AdmissionState::next($a),
            'decision_type' => $a->decision_type,
            'hold_state' => AdmissionState::holdState($a),
            'hold_number' => AdmissionState::holdNumber($a),
            'hold_ends_at' => AdmissionState::holdEnds($a)?->toIso8601String(),
            'enrollment_state' => AdmissionState::enrollmentState($a),
            'seats_consumed' => AdmissionState::seatsConsumed($a),
            'actions' => [
                'decision' => AdmissionState::decisionActions($a, $canWrite, $this->applications->acceptBlockedByMissingInterview($a)),
                'enrollment' => AdmissionState::enrollmentActions($a, $canWrite),
                'send_to_decision' => ['ok' => $canWrite && AdmissionState::sendToDecisionBlocker($a) === '', 'why' => AdmissionState::sendToDecisionBlocker($a)],
                'exception_kinds' => AdmissionState::exceptionKinds($a),
            ],
            'documents' => $a->documents->map(fn ($d) => $this->documentRow($d, $canWrite, $canPreview))->values()->all(),
        ];
    }

    private function documentRow(ApplicationDocument $d, bool $canWrite = true, bool $canPreview = true): array
    {
        return [
            'id' => (int) $d->id,
            'application_id' => (int) $d->application_id,
            'key' => $d->key,
            'name' => $d->name,
            'required' => (bool) $d->required,
            'status' => $d->status,
            'upload_state' => AdmissionState::uploadState($d),
            'review_state' => AdmissionState::reviewState($d),
            'rejection_reason' => $d->rejection_reason,
            'reviewed_at' => $d->reviewed_at?->toIso8601String(),
            'actions' => AdmissionState::documentActions($d, $canWrite, $canPreview),
        ];
    }

    private function recordRow(Interview $i, Application $a): array
    {
        return [
            'id' => (int) $i->id,
            'application_id' => (int) $i->application_id,
            'code' => AdmissionState::assessmentCode($i),
            'kind' => $i->kind,
            'kind_label' => AdmissionState::componentLabel($i->kind),
            'state' => AdmissionState::assessmentState($i),
            'scheduled_at' => $i->scheduled_at?->toIso8601String(),
            'location' => $i->location,
            'interviewer_id' => $i->interviewer_id !== null ? (int) $i->interviewer_id : null,
            'attended_at' => $i->attended_at?->toIso8601String(),
            'result' => $i->result,
            'outcome' => $i->outcome,
            'recommendation' => $i->recommendation,
            'internal_note' => $i->internal_note,
            'outcome_recorded_at' => $i->outcome_recorded_at?->toIso8601String(),
            'outcome_approved_at' => $i->outcome_approved_at?->toIso8601String(),
        ];
    }

    private function decisionRow($d): array
    {
        return [
            'version' => (int) $d->version,
            'decision_type' => $d->decision_type,
            'reason' => $d->reason,
            'source' => $d->source,
            'decided_by' => $d->decided_by !== null ? (int) $d->decided_by : null,
            'decided_at' => $d->decided_at?->toIso8601String(),
            'offer_valid_until' => $d->offer_valid_until?->toIso8601String(),
            'guardian_response' => $d->guardian_response,
            'superseded_at' => $d->superseded_at?->toIso8601String(),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* القراءة                                                              */
    /* ------------------------------------------------------------------ */

    /** GET /m04/applications/{id}/state — الحالة المشتقة وإجراءاتها المسموحة وأسباب منعها. */
    public function showState(Request $request, int $id): JsonResponse
    {
        return ApiEnvelope::item($this->state($request, $this->findApplication($request, $id)));
    }

    /** GET /m04/queues/{queue} — documents · assessments · decisions · enrollment. */
    public function queue(Request $request, string $queue): JsonResponse
    {
        $user = $request->user();
        $f = $this->filters($request);
        $per = $this->perPage($request);
        $page = max(1, (int) $request->query('page', 1));
        $view = (string) $request->query('view', '');

        $data = match ($queue) {
            'documents' => AdmissionQueueService::documents($user, $f, $view ?: 'review', $per),
            'assessments' => AdmissionQueueService::assessments($user, $f, $view ?: 'all', $per, $page),
            'decisions' => AdmissionQueueService::decisions($user, $f, $view ?: 'ready', $per),
            'enrollment' => AdmissionQueueService::enrollment($user, $f, $view ?: 'all', $per, $page),
        };

        $rows = collect($data['rows']->items())->map(fn ($row) => match ($queue) {
            'documents' => $this->documentRow($row) + ['application_reference' => $row->application->reference, 'student' => $row->application->full_name],
            'assessments' => [
                'application_id' => (int) $row['application']->id,
                'application_reference' => $row['application']->reference,
                'kind' => $row['kind'],
                'state' => $row['state'],
                'record' => $row['record'] ? $this->recordRow($row['record'], $row['application']) : null,
            ],
            default => $this->state($request, $row),
        })->values();

        return ApiEnvelope::item($rows->all(), [
            'queue' => $queue,
            'view' => $data['view'],
            'view_counts' => $data['counts'],
            'tab_counts' => AdmissionQueueService::tabCounts($user),
            'pagination' => [
                'total' => $data['rows']->total(), 'per_page' => $data['rows']->perPage(),
                'current_page' => $data['rows']->currentPage(), 'last_page' => $data['rows']->lastPage(),
            ],
        ] + array_intersect_key($data, array_flip(['totals', 'waiting_apps', 'ready_apps'])));
    }

    /** GET /m04/applications/{id}/decisions — الإصدارات (الأحدث أولاً). */
    public function decisionHistory(Request $request, int $id): JsonResponse
    {
        $a = $this->findApplication($request, $id);

        return ApiEnvelope::item(DecisionService::history($a)->map(fn ($d) => $this->decisionRow($d))->values()->all());
    }

    /** GET /m04/applications/{id}/assessments */
    public function assessmentIndex(Request $request, int $id): JsonResponse
    {
        $a = $this->findApplication($request, $id);
        $a->load(['interviews', 'documents', 'organization']);

        return ApiEnvelope::item([
            'records' => $a->interviews->map(fn ($i) => $this->recordRow($i, $a))->values()->all(),
            'enabled_components' => AdmissionState::enabledComponents($a->organization),
            'awaiting_components' => AdmissionState::awaitingComponents($a),
        ]);
    }

    /** GET /m04/applications/{id}/documents/{document}/versions */
    public function documentVersions(Request $request, int $id, int $document): JsonResponse
    {
        $doc = $this->findDocument($this->findApplication($request, $id), $document);

        return ApiEnvelope::item($doc->versions()->get()->map(fn ($v) => [
            'version' => (int) $v->version, 'original_name' => $v->original_name, 'uploaded_at' => $v->uploaded_at?->toIso8601String(),
            'uploaded_by' => $v->uploaded_by, 'review_status' => $v->review_status, 'rejection_reason' => $v->rejection_reason,
            'reviewed_at' => $v->reviewed_at?->toIso8601String(),
        ])->values()->all());
    }

    /* ------------------------------------------------------------------ */
    /* الكتابة (m04.record)                                                 */
    /* ------------------------------------------------------------------ */

    private function writable(Request $request, int $id): Application
    {
        $a = $this->findApplication($request, $id);
        $this->assertLevel($request, 'M04');

        return $a;
    }

    private function respond(Request $request, Application $a): JsonResponse
    {
        return ApiEnvelope::item($this->state($request, $a->fresh()));
    }

    public function assign(Request $request, int $id): JsonResponse
    {
        $a = $this->writable($request, $id);
        $data = $request->validate(['assigned_to' => ['present', 'nullable', 'integer', $this->orgUserRule($request)]]);
        if ($a->status === 'withdrawn') {
            throw \App\Services\M04\M04Rule::fail(\App\Services\M04\M04Rule::ACTION_BLOCKED, 'assigned_to', AdmissionState::t('why.app_withdrawn'));
        }
        $old = $a->assigned_to;
        $a->update(['assigned_to' => $data['assigned_to'], 'last_activity_at' => now()]);
        app(AuditLogService::class)->log('application.assigned', 'M04', $a->getMorphClass(), $a->id, ['assigned_to' => $old], ['assigned_to' => $data['assigned_to']], $request->user()->id, $request->user()->organization_id);

        return $this->respond($request, $a);
    }

    public function sendToEvaluation(Request $request, int $id): JsonResponse
    {
        $a = $this->writable($request, $id);

        return $this->respond($request, $this->assessments->sendToEvaluation($request->user(), $a));
    }

    public function sendToDecision(Request $request, int $id): JsonResponse
    {
        $a = $this->writable($request, $id);

        return $this->respond($request, $this->assessments->sendToDecision($request->user(), $a));
    }

    public function approveDocument(Request $request, int $id, int $document): JsonResponse
    {
        $a = $this->writable($request, $id);

        return ApiEnvelope::item($this->documentRow($this->docs->approve($request->user(), $a, $this->findDocument($a, $document))));
    }

    public function rejectDocument(Request $request, int $id, int $document): JsonResponse
    {
        $a = $this->writable($request, $id);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        return ApiEnvelope::item($this->documentRow($this->docs->reject($request->user(), $a, $this->findDocument($a, $document), trim($data['reason']))));
    }

    public function requestCompletion(Request $request, int $id, int $document): JsonResponse
    {
        $a = $this->writable($request, $id);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $req = $this->docs->requestCompletion($request->user(), $a, $this->findDocument($a, $document), $data['note'] ?? null);

        return ApiEnvelope::created([
            'id' => (int) $req->id, 'application_document_id' => (int) $req->application_document_id, 'note' => $req->note,
            'requested_at' => $req->requested_at->toIso8601String(), 'fulfilled_at' => null,
        ]);
    }

    public function scheduleAssessment(Request $request, int $id): JsonResponse
    {
        $a = $this->writable($request, $id);
        $data = $request->validate([
            'kind' => ['required', Rule::in(config('m04.assessment.components', []))],
            'scheduled_at' => ['required', 'date', 'after:now'],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:480'],
            'location' => ['nullable', 'string', 'max:120'],
            'interviewer_id' => ['nullable', 'integer', $this->orgUserRule($request)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $i = $this->assessments->schedule($request->user(), $a, $data);

        return ApiEnvelope::created($this->recordRow($i, $a));
    }

    public function rescheduleAssessment(Request $request, int $id, int $record): JsonResponse
    {
        $a = $this->writable($request, $id);
        $data = $request->validate(['scheduled_at' => ['required', 'date', 'after:now'], 'location' => ['nullable', 'string', 'max:120']]);

        return ApiEnvelope::item($this->recordRow($this->assessments->reschedule($request->user(), $a, $this->findRecord($a, $record), $data), $a));
    }

    public function attendance(Request $request, int $id, int $record): JsonResponse
    {
        $a = $this->writable($request, $id);
        $data = $request->validate(['attended' => ['required', 'boolean']]);

        return ApiEnvelope::item($this->recordRow($this->assessments->recordAttendance($request->user(), $a, $this->findRecord($a, $record), (bool) $data['attended']), $a));
    }

    public function result(Request $request, int $id, int $record): JsonResponse
    {
        $a = $this->writable($request, $id);
        $data = $request->validate([
            'outcome' => ['required', 'string', 'max:120'],
            'recommendation' => ['required', Rule::in(config('m04.assessment.recommendations', []))],
            'internal_note' => ['nullable', 'string', 'max:2000'],
        ]);

        return ApiEnvelope::item($this->recordRow($this->assessments->recordResult($request->user(), $a, $this->findRecord($a, $record), $data), $a));
    }

    public function approveResult(Request $request, int $id, int $record): JsonResponse
    {
        $a = $this->writable($request, $id);

        return ApiEnvelope::item($this->recordRow($this->assessments->approveResult($request->user(), $a, $this->findRecord($a, $record)), $a));
    }

    public function assignAssessor(Request $request, int $id, int $record): JsonResponse
    {
        $a = $this->writable($request, $id);
        $data = $request->validate(['interviewer_id' => ['required', 'integer', $this->orgUserRule($request)]]);

        return ApiEnvelope::item($this->recordRow($this->assessments->assignAssessor($request->user(), $a, $this->findRecord($a, $record), (int) $data['interviewer_id']), $a));
    }

    public function issueDecision(Request $request, int $id): JsonResponse
    {
        $a = $this->writable($request, $id);
        $data = $request->validate([
            'decision_type' => ['required', Rule::in(config('schoolfinder.application.decision_types', []))],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        return $this->respond($request, $this->decisions->issue($request->user(), $a, $data['decision_type'], trim($data['reason'])));
    }

    public function reviseDecision(Request $request, int $id): JsonResponse
    {
        $a = $this->writable($request, $id);
        $data = $request->validate([
            'decision_type' => ['required', Rule::in(config('schoolfinder.application.decision_types', []))],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        return $this->respond($request, $this->decisions->revise($request->user(), $a, $data['decision_type'], trim($data['reason'])));
    }

    public function hold(Request $request, int $id): JsonResponse
    {
        $a = $this->writable($request, $id);

        return $this->respond($request, $this->enrollment->hold($request->user(), $a));
    }

    public function extendHold(Request $request, int $id): JsonResponse
    {
        $a = $this->writable($request, $id);
        $data = $request->validate(['until' => ['required', 'date', 'after:now'], 'reason' => ['required', 'string', 'max:255']]);

        return $this->respond($request, $this->enrollment->extend($request->user(), $a, Carbon::parse($data['until'])->endOfDay(), trim($data['reason'])));
    }

    public function releaseHold(Request $request, int $id): JsonResponse
    {
        $a = $this->writable($request, $id);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        return $this->respond($request, $this->enrollment->release($request->user(), $a, trim($data['reason'])));
    }

    public function enroll(Request $request, int $id): JsonResponse
    {
        $a = $this->writable($request, $id);
        $data = $request->validate(['registration_number' => ['nullable', 'string', 'max:40', Rule::unique('applications', 'registration_number')]]);

        return $this->respond($request, $this->enrollment->enroll($request->user(), $a, $data['registration_number'] ?? null));
    }

    public function exceptionIndex(Request $request, int $id): JsonResponse
    {
        $a = $this->findApplication($request, $id);

        return ApiEnvelope::item($a->exceptionRecords()->get()->map(fn ($x) => [
            'id' => (int) $x->id, 'kind' => $x->kind, 'reason' => $x->reason, 'effect' => $x->effect,
            'recorded_by' => $x->recorded_by, 'recorded_at' => $x->recorded_at->toIso8601String(),
        ])->values()->all());
    }

    public function storeException(Request $request, int $id): JsonResponse
    {
        $a = $this->writable($request, $id);
        $data = $request->validate([
            'kind' => ['required', Rule::in(ApplicationExceptionRecord::KINDS)],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $x = $this->enrollment->recordException($request->user(), $a, $data['kind'], trim($data['reason']));

        return ApiEnvelope::created([
            'id' => (int) $x->id, 'kind' => $x->kind, 'reason' => $x->reason, 'effect' => $x->effect,
            'recorded_by' => $x->recorded_by, 'recorded_at' => $x->recorded_at->toIso8601String(),
        ]);
    }
}
