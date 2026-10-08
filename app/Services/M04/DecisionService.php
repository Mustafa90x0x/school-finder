<?php

namespace App\Services\M04;

use App\Models\Application;
use App\Models\ApplicationDecision;
use App\Models\User;
use App\Services\ApplicationService;
use App\Services\AuditLogService;
use App\Services\SettingService;

/**
 * القرار وإصداراته (لوحة التصميم ص 19 و22).
 * «القرار فعل يدوي من صاحب صلاحيته: اكتمال المستندات ونجاح التقييم لا يصدران قبولًا،
 * ووجود مقعد لا يساوي قرارًا. وتعديل القرار لا يمحو السابق بل يُنشئ إصدارًا جديدًا.»
 */
class DecisionService
{
    public function __construct(
        private AuditLogService $audit,
        private ApplicationService $applications,
    ) {}

    private function actions(Application $application): array
    {
        $application->loadMissing(['documents', 'interviews']);

        return AdmissionState::decisionActions($application, true, $this->applications->acceptBlockedByMissingInterview($application));
    }

    /** إصدار القرار الأول (قبول · انتظار · رفض). يمرّ بقواعد ApplicationService::recordDecision نفسها. */
    public function issue(User $user, Application $application, string $type, string $reason): Application
    {
        M04Rule::assertAllowed($this->actions($application)[$type] ?? ['ok' => false, 'why' => __('messages.applications.invalid_decision')], M04Rule::DECISION_BLOCKED, 'decision_type');

        $decided = $this->applications->recordDecision($user, $application, [
            'decision_type' => $type,
            'reason' => $reason,
            'source' => 'manual',
        ]);
        AdmissionState::holdRecord($decided); // سجلّ الحجز (M05) يبدأ مع القبول.

        return $decided;
    }

    /**
     * تعديل القرار: إصدار جديد بسببه. القبول ← غيره يحرّر الحجز الفعّال؛
     * غيره ← القبول يبدأ حجزاً بمدة سياسة المؤسسة.
     */
    public function revise(User $user, Application $application, string $type, string $reason): Application
    {
        M04Rule::assertAllowed($this->actions($application)['revise'], M04Rule::DECISION_BLOCKED, 'decision_type');

        if ($type !== 'reject' && $this->applications->acceptBlockedByMissingInterview($application)) {
            throw M04Rule::fail(M04Rule::DECISION_BLOCKED, 'decision_type', AdmissionState::t('why.interview_required'), 422);
        }

        $old = [
            'decision_type' => $application->decision_type,
            'seat_hold_until' => $application->seat_hold_until?->toDateTimeString(),
        ];
        $wasAccept = $application->decision_type === 'accept';
        $hold = AdmissionState::holdState($application);

        $changes = [
            'decision_type' => $type,
            'decided_at' => now(),
            'decided_by' => $user->id,
            'status' => 'decision',
            'last_activity_at' => now(),
        ];

        if ($wasAccept && $type !== 'accept' && $hold === 'active') {
            $changes += ['seat_hold_until' => null, 'hold_released_at' => now(), 'hold_release_reason' => $reason];
        }
        if (! $wasAccept && $type === 'accept') {
            $changes += [
                'seat_hold_until' => now()->addDays($this->holdDays($application)),
                'hold_started_at' => now(),
                'hold_released_at' => null,
                'hold_expired_at' => null,
            ];
        }

        $application->update($changes);

        $version = ApplicationDecision::appendVersion($application, $type, $reason, $user->id, 'revision',
            $type === 'accept' ? $application->seat_hold_until : null);

        $this->audit->log(
            'application.decision_revised', 'M04', $application->getMorphClass(), $application->id,
            $old,
            ['decision_type' => $type, 'version' => $version->version, 'reason' => $reason, 'seat_hold_until' => $application->seat_hold_until?->toDateTimeString()],
            $user->id, $user->organization_id,
        );

        $fresh = $application->fresh();
        AdmissionState::holdRecord($fresh); // سجلّ الحجز يتبع القرار فورًا.

        return $fresh;
    }

    /** مدة الحجز من إعداد المؤسسة S06، وإلا الافتراض. */
    public function holdDays(Application $application): int
    {
        $days = (int) app(SettingService::class)->get($application->organization, 'seat_hold_days');

        return $days > 0 ? $days : (int) config('schoolfinder.admissions.reservation_duration', 30);
    }

    /**
     * الإصدارات للعرض: الجدول إن وُجد، وإلا إصدار ضمني من أعمدة القرار القديمة.
     *
     * @return \Illuminate\Support\Collection<int, ApplicationDecision>
     */
    public static function history(Application $application)
    {
        $rows = $application->relationLoaded('decisions') ? $application->decisions : $application->decisions()->with('decider')->get();

        if ($rows->isEmpty() && $application->decision_type !== null) {
            $legacy = new ApplicationDecision([
                'version' => 1,
                'decision_type' => $application->decision_type,
                'decided_by' => $application->decided_by,
                'decided_at' => $application->decided_at,
                'source' => 'legacy',
                'offer_valid_until' => $application->decision_type === 'accept' ? $application->seat_hold_until : null,
            ]);
            $legacy->setRelation('decider', $application->decisionMaker);

            return collect([$legacy]);
        }

        return $rows;
    }
}
