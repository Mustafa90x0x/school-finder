<?php

namespace App\Services\M04;

use App\Models\Application;
use App\Models\Interview;
use App\Models\User;
use App\Services\ApplicationService;
use App\Services\AuditLogService;
use App\Services\SettingService;

/**
 * سجلّات التقييم والمقابلة (لوحة التصميم ص 18 و21).
 * «التقييم والمقابلة خطوتان اختياريتان، وقد تجريان بالتوازي. نجاحهما لا يحجز مقعدًا
 * ولا يصدر قبولًا» — والمُقيّم يوصي ولا يقرّر.
 */
class AssessmentService
{
    public function __construct(
        private AuditLogService $audit,
        private ApplicationService $applications,
    ) {}

    /** إرسال الطلب للتقييم: لا يدخل التقييم إلا «جاهز للتقييم». */
    public function sendToEvaluation(User $user, Application $application): Application
    {
        $application->loadMissing('documents');
        $stage = AdmissionState::stage($application);

        if ($stage !== 'ready_for_eval') {
            $why = $stage === 'in_eval'
                ? AdmissionState::t('why.app_in_eval_already')
                : (AdmissionState::evaluationBlocker($application) ?? AdmissionState::t('why.app_past_eval'));
            throw M04Rule::fail(M04Rule::NOT_READY_FOR_EVALUATION, 'status', $why);
        }

        return $this->applications->transition($user, $application, 'evaluation');
    }

    /** جدولة سجلّ تقييم لمكوّن (ص 18 «جدولة»). */
    public function schedule(User $user, Application $application, array $data): Interview
    {
        $application->loadMissing(['documents', 'interviews']);

        if ($why = AdmissionState::evaluationBlocker($application)) {
            throw M04Rule::fail(M04Rule::NOT_READY_FOR_EVALUATION, 'status', $why);
        }

        $kind = $data['kind'];
        if (AdmissionState::activeAssessments($application)->contains(fn ($i) => $i->kind === $kind && AdmissionState::assessmentState($i) !== 'done')) {
            throw M04Rule::fail(M04Rule::ASSESSMENT_STATE, 'kind', AdmissionState::t('why.assess_already_scheduled'));
        }

        if (AdmissionState::stage($application) === 'ready_for_eval') {
            $application = $this->applications->transition($user, $application, 'evaluation');
        }

        $interview = Interview::create([
            'organization_id' => $application->organization_id,
            'application_id' => $application->id,
            'kind' => $kind,
            'scheduled_at' => $data['scheduled_at'],
            'duration_minutes' => $data['duration_minutes'] ?? app(SettingService::class)->appointmentDuration($application->organization),
            'location' => $data['location'] ?? null,
            'interviewer_id' => $data['interviewer_id'] ?? null,
            'result' => 'pending',
            'notes' => $data['notes'] ?? null,
        ]);

        $application->update(['last_activity_at' => now()]);

        $this->audit->log(
            'interview.scheduled', 'M04', $interview->getMorphClass(), $interview->id, null,
            [
                'application_id' => $application->id,
                'kind' => $kind,
                'scheduled_at' => $interview->scheduled_at->toDateTimeString(),
                'interviewer_id' => $interview->interviewer_id,
            ],
            $user->id, $user->organization_id,
        );

        return $interview;
    }

    private function assertAction(Interview $interview, Application $application, string $action): void
    {
        $application->loadMissing(['documents', 'interviews']);
        M04Rule::assertAllowed(AdmissionState::assessmentActions($interview, $application, true)[$action], M04Rule::ASSESSMENT_STATE);
    }

    public function reschedule(User $user, Application $application, Interview $interview, array $data): Interview
    {
        $this->assertAction($interview, $application, 'rebook');

        $old = ['scheduled_at' => $interview->scheduled_at?->toDateTimeString(), 'result' => $interview->result];
        $interview->update([
            'scheduled_at' => $data['scheduled_at'],
            'location' => array_key_exists('location', $data) ? $data['location'] : $interview->location,
            'result' => 'pending',
            'attended_at' => null,
            'attendance_recorded_by' => null,
        ]);

        $this->touch($application);
        $this->audit->log('assessment.rescheduled', 'M04', $interview->getMorphClass(), $interview->id, $old,
            ['scheduled_at' => $interview->scheduled_at->toDateTimeString(), 'application_id' => $application->id], $user->id, $user->organization_id);

        return $interview->fresh();
    }

    /** تسجيل الحضور: حضر · لم يحضر. بلا حضور لا تُسجَّل نتيجة موعد لم يقع. */
    public function recordAttendance(User $user, Application $application, Interview $interview, bool $attended): Interview
    {
        $this->assertAction($interview, $application, 'attend');

        $interview->update($attended
            ? ['attended_at' => now(), 'attendance_recorded_by' => $user->id]
            : ['result' => 'no_show', 'attendance_recorded_by' => $user->id]);

        $this->touch($application);
        $this->audit->log('assessment.attendance', 'M04', $interview->getMorphClass(), $interview->id, null,
            ['attended' => $attended, 'application_id' => $application->id], $user->id, $user->organization_id);

        return $interview->fresh();
    }

    public function recordResult(User $user, Application $application, Interview $interview, array $data): Interview
    {
        $this->assertAction($interview, $application, 'result');

        $interview->update([
            'outcome' => $data['outcome'],
            'recommendation' => $data['recommendation'],
            'internal_note' => $data['internal_note'] ?? null,
            'result' => 'completed',
            'outcome_recorded_by' => $user->id,
            'outcome_recorded_at' => now(),
        ]);

        $this->touch($application);
        $this->audit->log('assessment.result', 'M04', $interview->getMorphClass(), $interview->id, null,
            ['outcome' => $data['outcome'], 'recommendation' => $data['recommendation'], 'application_id' => $application->id],
            $user->id, $user->organization_id);

        return $interview->fresh();
    }

    /** اعتماد النتيجة. NEEDS_DECISION: صاحب صلاحية الاعتماد — يُطبَّق m04.record حالياً. */
    public function approveResult(User $user, Application $application, Interview $interview): Interview
    {
        $this->assertAction($interview, $application, 'approve');

        $interview->update(['outcome_approved_by' => $user->id, 'outcome_approved_at' => now()]);

        $this->touch($application);
        $this->audit->log('assessment.approved', 'M04', $interview->getMorphClass(), $interview->id, null,
            ['application_id' => $application->id], $user->id, $user->organization_id);

        return $interview->fresh();
    }

    public function assignAssessor(User $user, Application $application, Interview $interview, int $assessorId): Interview
    {
        $this->assertAction($interview, $application, 'assign');

        $interview->update(['interviewer_id' => $assessorId]);

        $this->touch($application);
        $this->audit->log('assessment.assigned', 'M04', $interview->getMorphClass(), $interview->id, null,
            ['interviewer_id' => $assessorId, 'application_id' => $application->id], $user->id, $user->organization_id);

        return $interview->fresh();
    }

    /** «رفع للقرار»: يستلزم اكتمال كل تقييمات الطلب، لا هذا وحده. */
    public function sendToDecision(User $user, Application $application): Application
    {
        $application->loadMissing(['documents', 'interviews']);

        if ($why = AdmissionState::sendToDecisionBlocker($application)) {
            throw M04Rule::fail(M04Rule::ASSESSMENTS_INCOMPLETE, 'status', $why);
        }

        return $this->applications->transition($user, $application, 'decision');
    }

    private function touch(Application $application): void
    {
        $application->update(['last_activity_at' => now()]);
    }
}
