<?php

namespace App\Services\M04;

use App\Models\Application;
use App\Models\ApplicationExceptionRecord;
use App\Models\User;
use App\Services\ApplicationService;
use App\Services\AuditLogService;
use App\Services\SeatService;

/**
 * حجز المقعد والتسجيل والاستثناءات (لوحة التصميم ص 19 و23).
 *
 * المعادلة لـ SeatService (M05): المتاح = المعتمدة − المسجّلون − الحجوزات الفعّالة. هذه الخدمة
 * تكتب على الأعمدة نفسها التي تقرؤها المعادلة (seat_hold_until · status) فلا يُخصم المقعد
 * مرتين، و«إتمام التسجيل» يمرّ بـ SeatService::register حيث فحص السعة ورقم التسجيل.
 */
class EnrollmentService
{
    public function __construct(
        private AuditLogService $audit,
        private SeatService $seats,
        private DecisionService $decisions,
        private ApplicationService $applications,
    ) {}

    /** سجلّ الحجز (M05 SeatHold) يتبع الإجراء فورًا — المصدر الواحد لرقمه وحالته. */
    private function synced(Application $application): Application
    {
        AdmissionState::holdRecord($application);

        return $application;
    }

    private function actions(Application $application): array
    {
        $application->loadMissing('exceptionRecords');

        return AdmissionState::enrollmentActions($application, true);
    }

    /** حجز مقعد بعد قبول نافذ لا حجز فعّالاً له (مثلاً بعد تحرير أو انتهاء). */
    public function hold(User $user, Application $application): Application
    {
        M04Rule::assertAllowed($this->actions($application)['hold'], M04Rule::HOLD_BLOCKED);

        $available = AdmissionState::availableSeats($application);
        if ($available !== null && $available <= 0) {
            throw M04Rule::fail(M04Rule::HOLD_BLOCKED, 'action', __('messages.seats.no_available_seat'));
        }

        $application->update([
            'seat_hold_until' => now()->addDays($this->decisions->holdDays($application)),
            'hold_started_at' => now(),
            'hold_released_at' => null,
            'hold_release_reason' => null,
            'hold_expired_at' => null,
            'last_activity_at' => now(),
        ]);

        $this->audit->log('seat.hold_created', 'M04', $application->getMorphClass(), $application->id, null,
            ['seat_hold_until' => $application->seat_hold_until->toDateTimeString()], $user->id, $user->organization_id);

        return $this->synced($application->fresh());
    }

    /** تمديد الحجز مع سبب موثّق. NEEDS_DECISION: حدّ أقصى للتمديد غير محدد في المرجع. */
    public function extend(User $user, Application $application, $until, string $reason): Application
    {
        M04Rule::assertAllowed($this->actions($application)['extend'], M04Rule::HOLD_BLOCKED);

        if ($application->seat_hold_until && $until <= $application->seat_hold_until) {
            throw M04Rule::fail(M04Rule::HOLD_BLOCKED, 'until', AdmissionState::t('why.extend_after_current'), 422);
        }

        $old = $application->seat_hold_until?->toDateTimeString();
        $application->update([
            'seat_hold_until' => $until,
            'hold_extended_at' => now(),
            'hold_extension_reason' => $reason,
            'last_activity_at' => now(),
        ]);

        $this->audit->log('seat.hold_extended', 'M04', $application->getMorphClass(), $application->id,
            ['seat_hold_until' => $old], ['seat_hold_until' => $application->seat_hold_until->toDateTimeString(), 'reason' => $reason],
            $user->id, $user->organization_id);

        return $this->synced($application->fresh());
    }

    /** تحرير الحجز: يعود المقعد إلى السعة فوراً، والقرار باقٍ. */
    public function release(User $user, Application $application, string $reason): Application
    {
        M04Rule::assertAllowed($this->actions($application)['release'], M04Rule::HOLD_BLOCKED);

        $old = $application->seat_hold_until?->toDateTimeString();
        $application->update([
            'seat_hold_until' => null,
            'hold_released_at' => now(),
            'hold_release_reason' => $reason,
            'last_activity_at' => now(),
        ]);

        $this->audit->log('seat.hold_released', 'M04', $application->getMorphClass(), $application->id,
            ['seat_hold_until' => $old], ['reason' => $reason], $user->id, $user->organization_id);

        return $this->synced($application->fresh());
    }

    /** إتمام التسجيل: مرة واحدة؛ الضغط المكرر لا ينتج تسجيلاً ثانياً ولا يخصم مقعدين. */
    public function enroll(User $user, Application $application, ?string $number = null): Application
    {
        M04Rule::assertAllowed($this->actions($application)['enroll'], M04Rule::ENROLL_BLOCKED);

        return $this->synced($this->seats->register($user, $application, $number));
    }

    /**
     * تسجيل استثناء بسبب وأثر محفوظ.
     * - withdrawal: الطلب «منسحب» ويُحرَّر الحجز الفعّال (لا يُطبَّق على مسجّل).
     * - offer_expired / hold_expired: يُحرَّر الحجز الفعّال ويصير التسجيل «ملغى»؛ القرار باقٍ.
     * - enrollment_cancelled: على المسجّل فقط. NEEDS_DECISION: قاعدة تحرير المقعد ورد الرسوم للمؤسسة،
     *   فلا يُحرَّر المقعد تلقائياً.
     */
    public function recordException(User $user, Application $application, string $kind, string $reason): ApplicationExceptionRecord
    {
        M04Rule::assertAllowed($this->actions($application)['exception'], M04Rule::EXCEPTION_BLOCKED);

        $enrolled = $application->status === 'enrolled';
        if (! in_array($kind, AdmissionState::exceptionKinds($application), true)) {
            throw M04Rule::fail(M04Rule::EXCEPTION_BLOCKED, 'kind', AdmissionState::t('why.exception_kind_not_allowed', ['kind' => AdmissionState::t('exception.'.$kind)]), 422);
        }

        $effect = 'recorded';
        if (! $enrolled && AdmissionState::holdState($application) === 'active') {
            $application->update(['seat_hold_until' => null, 'hold_released_at' => now(), 'hold_release_reason' => $reason]);
            $effect = 'hold_released';
        }
        if ($kind === 'withdrawal') {
            $this->applications->transition($user, $application, 'withdrawn');
            $effect = 'withdrawn';
        }

        $record = ApplicationExceptionRecord::create([
            'organization_id' => $application->organization_id,
            'application_id' => $application->id,
            'kind' => $kind,
            'reason' => $reason,
            'effect' => $effect,
            'recorded_by' => $user->id,
            'recorded_at' => now(),
        ]);

        $application->update(['last_activity_at' => now()]);

        $this->audit->log('application.exception', 'M04', $application->getMorphClass(), $application->id, null,
            ['kind' => $kind, 'reason' => $reason, 'effect' => $effect], $user->id, $user->organization_id);

        $this->synced($application->fresh());

        return $record;
    }
}
