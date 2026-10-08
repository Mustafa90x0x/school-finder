<?php

namespace App\Http\Controllers\M04;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\ApplicationExceptionRecord;
use App\Models\Interview;
use App\Services\AuditLogService;
use App\Services\DocumentFileService;
use App\Services\M04\AdmissionState;
use App\Services\M04\AssessmentService;
use App\Services\M04\DecisionService;
use App\Services\M04\DocumentReviewService;
use App\Services\M04\EnrollmentService;
use App\Services\PermissionScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * M04 — إجراءات الويب على الطلب (لوحة التصميم ص 6، 16–23).
 *
 * كل إجراء: (1) الطلب من مؤسسة المستخدم وداخل نطاق فروعه، (2) صلاحية m04.record للكتابة
 * (m04.document للمعاينة) — الشاشة وحدها لا تكفي، (3) المستند/السجلّ يتبع الطلب نفسه،
 * (4) القاعدة في الخدمة؛ خرقها DomainRuleViolation يعود بالسبب إلى الشاشة.
 */
class ApplicationActionController extends Controller
{
    public function __construct(
        private DocumentReviewService $docs,
        private AssessmentService $assessments,
        private DecisionService $decisions,
        private EnrollmentService $enrollment,
    ) {}

    /* ------------------------------------------------------------------ */
    /* البوابة                                                              */
    /* ------------------------------------------------------------------ */

    private function gate(Request $request, Application $application, string $level = 'record'): ?Response
    {
        $user = $request->user();

        $inScope = $application->organization_id === $user->organization_id
            && (PermissionScopeService::coversAllBranches($user, $user->organization_id)
                || in_array((int) $application->branch_id, array_map('intval', PermissionScopeService::branchScope($user, $user->organization_id) ?? []), true));

        if (! $inScope) {
            return response()->view('errors.permission', [
                'module' => 'M04', 'requiredPermission' => 'm04.record', 'record' => true, 'outOfScope' => true,
            ], 403);
        }

        if (! PermissionScopeService::can($user, 'M04', $level)) {
            return response()->view('errors.permission', [
                'module' => 'M04', 'requiredPermission' => PermissionScopeService::permissionKey('M04', $level),
            ], 403);
        }

        return null;
    }

    private function attempt(callable $action, callable $message): RedirectResponse
    {
        try {
            $result = $action();
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors(), 'm04')->withInput()
                ->with('sf_toast', ['type' => 'error', 'message' => collect($e->errors())->flatten()->first()]);
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => $message($result)]);
    }

    private function documentOf(Application $application, ApplicationDocument $document): ApplicationDocument
    {
        abort_unless($document->application_id === $application->id, 404);

        return $document;
    }

    private function recordOf(Application $application, Interview $interview): Interview
    {
        abort_unless($interview->application_id === $application->id, 404);

        return $interview;
    }

    private function orgUser(Request $request): \Illuminate\Validation\Rules\Exists
    {
        return Rule::exists('users', 'id')->where('organization_id', $request->user()->organization_id)->where('is_active', true);
    }

    /* ------------------------------------------------------------------ */
    /* الطلب: إسناد · إرسال للتقييم · رفع للقرار                              */
    /* ------------------------------------------------------------------ */

    public function assign(Request $request, Application $application): Response
    {
        if ($deny = $this->gate($request, $application)) {
            return $deny;
        }
        if (($request->input('assigned_to') ?? '') === '') {
            $request->merge(['assigned_to' => null]);
        }
        $data = $request->validateWithBag('m04', ['assigned_to' => ['nullable', 'integer', $this->orgUser($request)]]);

        if ($application->status === 'withdrawn') {
            return back()->withErrors(['assigned_to' => AdmissionState::t('why.app_withdrawn')], 'm04')
                ->with('sf_toast', ['type' => 'error', 'message' => AdmissionState::t('why.app_withdrawn')]);
        }

        $old = $application->assigned_to;
        $application->update(['assigned_to' => $data['assigned_to'], 'last_activity_at' => now()]);
        app(AuditLogService::class)->log('application.assigned', 'M04', $application->getMorphClass(), $application->id,
            ['assigned_to' => $old], ['assigned_to' => $data['assigned_to']], $request->user()->id, $request->user()->organization_id);

        $name = $application->fresh()->assignee?->name;

        return back()->with('sf_toast', ['type' => 'success', 'message' => $name
            ? __('m04.flash.assigned', ['ref' => $application->reference, 'name' => $name])
            : __('m04.flash.unassigned', ['ref' => $application->reference])]);
    }

    public function sendToEvaluation(Request $request, Application $application): Response
    {
        if ($deny = $this->gate($request, $application)) {
            return $deny;
        }

        return $this->attempt(
            fn () => $this->assessments->sendToEvaluation($request->user(), $application),
            fn () => __('m04.flash.sent_eval', ['ref' => $application->reference]),
        );
    }

    public function sendToDecision(Request $request, Application $application): Response
    {
        if ($deny = $this->gate($request, $application)) {
            return $deny;
        }

        return $this->attempt(
            fn () => $this->assessments->sendToDecision($request->user(), $application),
            fn () => __('m04.flash.sent_decision', ['ref' => $application->reference]),
        );
    }

    /* ------------------------------------------------------------------ */
    /* المستندات                                                            */
    /* ------------------------------------------------------------------ */

    /** معاينة: رابط موقّع قصير العمر (m04.document) — الحجر والفحص في DocumentFileService. */
    public function preview(Request $request, Application $application, ApplicationDocument $document): Response
    {
        if ($deny = $this->gate($request, $application, 'document')) {
            return $deny;
        }
        $document = $this->documentOf($application, $document);

        try {
            $url = app(DocumentFileService::class)->signedUrl($request->user(), $document);
        } catch (ApiException|\RuntimeException $e) {
            $why = AdmissionState::documentActions($document, true, true)['view']['why'] ?: AdmissionState::t('why.doc_not_readable');

            return back()->with('sf_toast', ['type' => 'error', 'message' => __('m04.flash.preview_failed', ['reason' => $why])]);
        }

        return redirect()->away($url);
    }

    public function approveDocument(Request $request, Application $application, ApplicationDocument $document): Response
    {
        if ($deny = $this->gate($request, $application)) {
            return $deny;
        }
        $document = $this->documentOf($application, $document);

        return $this->attempt(
            fn () => $this->docs->approve($request->user(), $application, $document),
            fn () => __('m04.flash.doc_approved', ['doc' => $document->name]),
        );
    }

    public function rejectDocument(Request $request, Application $application, ApplicationDocument $document): Response
    {
        if ($deny = $this->gate($request, $application)) {
            return $deny;
        }
        $document = $this->documentOf($application, $document);
        $data = $request->validateWithBag('m04', ['reason' => ['required', 'string', 'max:255']]);

        return $this->attempt(
            fn () => $this->docs->reject($request->user(), $application, $document, trim($data['reason'])),
            fn () => __('m04.flash.doc_rejected', ['doc' => $document->name]),
        );
    }

    public function requestCompletion(Request $request, Application $application, ApplicationDocument $document): Response
    {
        if ($deny = $this->gate($request, $application)) {
            return $deny;
        }
        $document = $this->documentOf($application, $document);
        $data = $request->validateWithBag('m04', ['note' => ['nullable', 'string', 'max:1000']]);

        return $this->attempt(
            fn () => $this->docs->requestCompletion($request->user(), $application, $document, $data['note'] ?? null),
            fn () => __('m04.flash.completion_requested', ['doc' => $document->name]),
        );
    }

    /* ------------------------------------------------------------------ */
    /* التقييم والمقابلة                                                     */
    /* ------------------------------------------------------------------ */

    public function schedule(Request $request, Application $application): Response
    {
        if ($deny = $this->gate($request, $application)) {
            return $deny;
        }
        $data = $request->validateWithBag('m04', [
            'kind' => ['required', Rule::in(config('m04.assessment.components', []))],
            'scheduled_at' => ['required', 'date', 'after:now'],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:480'],
            'location' => ['nullable', 'string', 'max:120'],
            'interviewer_id' => ['nullable', 'integer', $this->orgUser($request)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->attempt(
            fn () => $this->assessments->schedule($request->user(), $application, $data),
            fn () => __('m04.flash.scheduled', ['kind' => AdmissionState::componentLabel($data['kind'])]),
        );
    }

    public function reschedule(Request $request, Application $application, Interview $interview): Response
    {
        if ($deny = $this->gate($request, $application)) {
            return $deny;
        }
        $interview = $this->recordOf($application, $interview);
        $data = $request->validateWithBag('m04', [
            'scheduled_at' => ['required', 'date', 'after:now'],
            'location' => ['nullable', 'string', 'max:120'],
        ]);

        return $this->attempt(
            fn () => $this->assessments->reschedule($request->user(), $application, $interview, $data),
            fn () => __('m04.flash.rescheduled', ['kind' => AdmissionState::componentLabel($interview->kind)]),
        );
    }

    public function attendance(Request $request, Application $application, Interview $interview): Response
    {
        if ($deny = $this->gate($request, $application)) {
            return $deny;
        }
        $interview = $this->recordOf($application, $interview);
        $data = $request->validateWithBag('m04', ['attended' => ['required', 'boolean']]);
        $attended = (bool) $data['attended'];

        return $this->attempt(
            fn () => $this->assessments->recordAttendance($request->user(), $application, $interview, $attended),
            fn () => __($attended ? 'm04.flash.attendance' : 'm04.flash.no_show', ['kind' => AdmissionState::componentLabel($interview->kind)]),
        );
    }

    public function result(Request $request, Application $application, Interview $interview): Response
    {
        if ($deny = $this->gate($request, $application)) {
            return $deny;
        }
        $interview = $this->recordOf($application, $interview);
        $data = $request->validateWithBag('m04', [
            'outcome' => ['required', 'string', 'max:120'],
            'recommendation' => ['required', Rule::in(config('m04.assessment.recommendations', []))],
            'internal_note' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->attempt(
            fn () => $this->assessments->recordResult($request->user(), $application, $interview, $data),
            fn () => __('m04.flash.result', ['kind' => AdmissionState::componentLabel($interview->kind)]),
        );
    }

    public function approveResult(Request $request, Application $application, Interview $interview): Response
    {
        if ($deny = $this->gate($request, $application)) {
            return $deny;
        }
        $interview = $this->recordOf($application, $interview);

        return $this->attempt(
            fn () => $this->assessments->approveResult($request->user(), $application, $interview),
            fn () => __('m04.flash.approved_result', ['kind' => AdmissionState::componentLabel($interview->kind)]),
        );
    }

    public function assignAssessor(Request $request, Application $application, Interview $interview): Response
    {
        if ($deny = $this->gate($request, $application)) {
            return $deny;
        }
        $interview = $this->recordOf($application, $interview);
        $data = $request->validateWithBag('m04', ['interviewer_id' => ['required', 'integer', $this->orgUser($request)]]);

        return $this->attempt(
            fn () => $this->assessments->assignAssessor($request->user(), $application, $interview, (int) $data['interviewer_id']),
            fn () => __('m04.flash.assessor', ['kind' => AdmissionState::componentLabel($interview->kind)]),
        );
    }

    /* ------------------------------------------------------------------ */
    /* القرار                                                               */
    /* ------------------------------------------------------------------ */

    public function issueDecision(Request $request, Application $application): Response
    {
        if ($deny = $this->gate($request, $application)) {
            return $deny;
        }
        $data = $request->validateWithBag('m04', [
            'decision_type' => ['required', Rule::in(config('schoolfinder.application.decision_types', []))],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        return $this->attempt(
            fn () => $this->decisions->issue($request->user(), $application, $data['decision_type'], trim($data['reason'])),
            fn () => __('m04.flash.decision', ['type' => __('m04.decision.'.$data['decision_type'])]),
        );
    }

    public function reviseDecision(Request $request, Application $application): Response
    {
        if ($deny = $this->gate($request, $application)) {
            return $deny;
        }
        $data = $request->validateWithBag('m04', [
            'decision_type' => ['required', Rule::in(config('schoolfinder.application.decision_types', []))],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        return $this->attempt(
            fn () => $this->decisions->revise($request->user(), $application, $data['decision_type'], trim($data['reason'])),
            fn ($app) => __('m04.flash.revised', ['version' => __('m04.file.version_n', ['n' => $app->decisions()->max('version')])]),
        );
    }

    /* ------------------------------------------------------------------ */
    /* الحجز والتسجيل والاستثناءات                                            */
    /* ------------------------------------------------------------------ */

    public function hold(Request $request, Application $application): Response
    {
        if ($deny = $this->gate($request, $application)) {
            return $deny;
        }

        return $this->attempt(fn () => $this->enrollment->hold($request->user(), $application), fn () => __('m04.flash.hold'));
    }

    public function extendHold(Request $request, Application $application): Response
    {
        if ($deny = $this->gate($request, $application)) {
            return $deny;
        }
        $data = $request->validateWithBag('m04', [
            'until' => ['required', 'date', 'after:now'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        return $this->attempt(
            fn () => $this->enrollment->extend($request->user(), $application, \Illuminate\Support\Carbon::parse($data['until'])->endOfDay(), trim($data['reason'])),
            fn () => __('m04.flash.extended'),
        );
    }

    public function releaseHold(Request $request, Application $application): Response
    {
        if ($deny = $this->gate($request, $application)) {
            return $deny;
        }
        $data = $request->validateWithBag('m04', ['reason' => ['required', 'string', 'max:255']]);

        return $this->attempt(fn () => $this->enrollment->release($request->user(), $application, trim($data['reason'])), fn () => __('m04.flash.released'));
    }

    public function enroll(Request $request, Application $application): Response
    {
        if ($deny = $this->gate($request, $application)) {
            return $deny;
        }
        $data = $request->validateWithBag('m04', ['registration_number' => ['nullable', 'string', 'max:40', Rule::unique('applications', 'registration_number')]]);

        return $this->attempt(
            fn () => $this->enrollment->enroll($request->user(), $application, $data['registration_number'] ?? null),
            fn ($app) => __('m04.flash.enrolled', ['number' => $app->registration_number]),
        );
    }

    public function exception(Request $request, Application $application): Response
    {
        if ($deny = $this->gate($request, $application)) {
            return $deny;
        }
        $data = $request->validateWithBag('m04', [
            'kind' => ['required', Rule::in(ApplicationExceptionRecord::KINDS)],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        return $this->attempt(
            fn () => $this->enrollment->recordException($request->user(), $application, $data['kind'], trim($data['reason'])),
            fn () => __('m04.flash.exception', ['kind' => __('m04.exception.'.$data['kind'])]),
        );
    }
}
