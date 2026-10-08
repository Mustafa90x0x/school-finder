<?php

namespace App\Services;

use App\Exceptions\DomainRuleViolation;
use App\Exceptions\ErrorCode;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\User;
use App\Models\Visit;

/**
 * الزيارات والمواعيد (M03).
 * قواعد المرجع:
 * - الزيارة اختيارية في رحلة العميل («المسار يكتمل جزئاً من التوفر دونها»).
 * - الزيارة تحمل وقتاً ومكاناً ومسؤولاً؛ المسؤول اختياري.
 * - لا تُخلط الزيارات بعدادات الفرص (عداد مستقل كالاستفسارات).
 * - إكمال الزيارة يرفع مرحلة الفرصة إلى «زيارة» إلى الأمام فقط (لا رجوع، لا قفز لقرار/تسجيل).
 * - «أُكملت» و«أُلغيت» نهائيتان ولا تعودان.
 */
class VisitService
{
    public function __construct(
        private AuditLogService $audit,
        private VisitAvailabilityService $availability,
    ) {}

    /** حالات الزيارة. */
    public static function statuses(): array
    {
        return config('schoolfinder.visit.statuses', []);
    }

    public static function statusIsTerminal(string $key): bool
    {
        return (bool) (self::statuses()[$key]['terminal'] ?? false);
    }

    public static function statusLabel(string $key): string
    {
        return __('messages.visits.statuses.'.$key);
    }

    public static function statusColor(string $key): string
    {
        return self::statuses()[$key]['color'] ?? 'gray';
    }

    public static function validStatuses(): array
    {
        return array_keys(self::statuses());
    }

    public static function validResults(): array
    {
        return config('schoolfinder.visit.results', []);
    }

    public static function resultLabel(string $key): string
    {
        return __('messages.visits.results.'.$key);
    }

    public static function types(): array
    {
        return config('schoolfinder.visit.types', ['school_visit']);
    }

    public static function displayStatuses(): array
    {
        return array_keys(config('schoolfinder.visit.display_statuses', []));
    }

    /** حالة العرض المشتقة: ملغاة · لم يحضر · تمت · مؤكدة · محجوزة. */
    public static function displayStatus(Visit $visit): string
    {
        return match (true) {
            $visit->status === 'cancelled' => 'cancelled',
            $visit->status === 'completed' && $visit->result === 'no_show' => 'no_show',
            $visit->status === 'completed' => 'done',
            $visit->confirmed_at !== null => 'confirmed',
            default => 'booked',
        };
    }

    /** يطبق مرشح «الحالة» (حالة العرض) على استعلام الزيارات. */
    public static function whereDisplayStatus($query, string $display)
    {
        return match ($display) {
            'cancelled' => $query->where('status', 'cancelled'),
            'no_show' => $query->where('status', 'completed')->where('result', 'no_show'),
            'done' => $query->where('status', 'completed')->where(fn ($q) => $q->where('result', '!=', 'no_show')->orWhereNull('result')),
            'confirmed' => $query->where('status', 'scheduled')->whereNotNull('confirmed_at'),
            'booked' => $query->where('status', 'scheduled')->whereNull('confirmed_at'),
            default => $query,
        };
    }

    /** أيام العمل (S01 work_days) — تُعرض أعمدةً في التقويم الأسبوعي. */
    public static function workDays(?Organization $organization): array
    {
        $settings = app(SettingService::class);
        $days = $organization ? $settings->get($organization, 'work_days') : null;
        $days = is_array($days) && $days !== [] ? $days : $settings->default('work_days');

        return array_values(array_intersect(['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'], (array) $days));
    }

    /**
     * أيام إيقاف الحجز (S05 closed_dates): تواريخ Y-m-d مفصولة بفواصل.
     *
     * @return array<int, string>
     */
    public static function closedDates(?Organization $organization): array
    {
        $raw = $organization ? (string) app(SettingService::class)->get($organization, 'closed_dates') : '';
        preg_match_all('/\d{4}-\d{2}-\d{2}/', $raw, $m);

        return array_values(array_unique($m[0]));
    }

    /**
     * جدولة زيارة لفرصة — يسمح لأي عدد من الزيارات في المسار
     * (المسار يكتمل جزئاً من التوفر)، ويسجّل الحدث في نشاط العميل.
     */
    public function create(User $user, array $data): Visit
    {
        $opportunity = Opportunity::findOrFail($data['opportunity_id']);

        if ($opportunity->organization_id !== $user->organization_id) {
            throw DomainRuleViolation::make(ErrorCode::INVALID_REFERENCE, [
                'opportunity_id' => __('validation.exists', ['attribute' => 'opportunity']),
            ], 404);
        }

        $when = \Illuminate\Support\Carbon::parse($data['scheduled_at']);
        if (in_array($when->format('Y-m-d'), self::closedDates($user->organization), true)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'scheduled_at' => __('messages.visits.closed_day_error'),
            ]);
        }

        $type = in_array($data['type'] ?? null, self::types(), true) ? $data['type'] : 'school_visit';
        $duration = (int) ($data['duration_minutes'] ?? app(SettingService::class)->appointmentDuration($user->organization));

        // M03 S04: الحجز الجديد يأخذ فترته من توافر الفرع (إن ضُبط): الإيقاف، الساعات، الاستثناءات، السعة، المنسق.
        if ($opportunity->branch) {
            $this->availability->assertBookable($opportunity->branch, $when, $duration, isset($data['responsible_id']) ? (int) $data['responsible_id'] : null);
        }

        $visit = Visit::create([
            'organization_id' => $user->organization_id,
            'opportunity_id' => $opportunity->id,
            'branch_id' => $opportunity->branch_id,
            'type' => $type,
            'scheduled_at' => $data['scheduled_at'],
            'duration_minutes' => $duration,
            'location' => $data['location'] ?? null,
            'expected_attendees' => $data['expected_attendees'] ?? null,
            'responsible_id' => $data['responsible_id'] ?? null,
            'status' => 'scheduled',
            'result' => 'pending',
            'notes' => $data['notes'] ?? null,
        ]);

        $opportunity->update(['last_activity_at' => now()]);

        $this->audit->log(
            'visit.scheduled',
            'M03',
            $visit->getMorphClass(),
            $visit->id,
            null,
            [
                'opportunity_id' => $visit->opportunity_id,
                'scheduled_at' => $visit->scheduled_at->toDateTimeString(),
                'location' => $visit->location,
            ]
        );

        return $visit;
    }

    /**
     * إكمال الزيارة بنتيجة (حضر/لم يحضر).
     * الإكمال يرفع مرحلة الفرصة إلى «زيارة» إلى الأمام فقط — ولا يعيدها لمن سبق.
     */
    public function complete(User $user, Visit $visit, array $data): Visit
    {
        if (self::statusIsTerminal($visit->status)) {
            throw DomainRuleViolation::make(ErrorCode::INVALID_TRANSITION, [
                'status' => __('messages.visits.invalid_transition'),
            ]);
        }

        $result = $data['result'];

        $visit->update([
            'status' => 'completed',
            'result' => $result,
            'notes' => $data['notes'] ?? $visit->notes,
        ]);

        $this->syncOpportunityStage($visit);

        $visit->opportunity()->update(['last_activity_at' => now()]);

        $this->audit->log(
            'visit.completed',
            'M03',
            $visit->getMorphClass(),
            $visit->id,
            ['old' => 'scheduled', 'status' => 'completed', 'result' => $result],
            ['result' => $result, 'notes' => $visit->notes],
            $user->id,
            $user->organization_id,
        );

        return $visit->fresh();
    }

    /**
     * تأكيد الموعد مع ولي الأمر: «محجوزة» ← «مؤكدة». لا يغير status (يبقى scheduled في /api/v1).
     */
    public function confirm(User $user, Visit $visit): Visit
    {
        if ($visit->status !== 'scheduled' || $visit->confirmed_at !== null) {
            throw DomainRuleViolation::make(ErrorCode::INVALID_TRANSITION, [
                'status' => __('messages.visits.invalid_transition'),
            ]);
        }

        $visit->update(['confirmed_at' => now()]);

        $this->audit->log(
            'visit.confirmed',
            'M03',
            $visit->getMorphClass(),
            $visit->id,
            ['confirmed_at' => null],
            ['confirmed_at' => $visit->confirmed_at->toDateTimeString()],
            $user->id,
            $user->organization_id,
        );

        return $visit->fresh();
    }

    /**
     * إلغاء الزيارة مع سبب. الإلغاء «لا يُسجَّل بلا سبب» (M03 S02)، ولا يحرّك مرحلة الفرصة للخلف.
     * طرف الإلغاء اختياري: ولي الأمر أو المدرسة.
     */
    public function cancel(User $user, Visit $visit, array $data): Visit
    {
        if (self::statusIsTerminal($visit->status)) {
            throw DomainRuleViolation::make(ErrorCode::INVALID_TRANSITION, [
                'status' => __('messages.visits.invalid_transition'),
            ]);
        }

        $reason = trim((string) ($data['cancel_reason'] ?? ''));
        if ($reason === '') {
            throw DomainRuleViolation::make(\App\Support\VisitRuleCode::CANCEL_REASON_REQUIRED, [
                'cancel_reason' => __('m03.rules.cancel_reason_required'),
            ], 422);
        }

        $party = in_array($data['cancelled_by_party'] ?? null, self::cancelParties(), true) ? $data['cancelled_by_party'] : null;

        $visit->update([
            'status' => 'cancelled',
            'cancel_reason' => $reason,
            'cancelled_at' => now(),
            'cancelled_by' => $user->id,
            'cancelled_by_party' => $party,
        ]);

        $this->audit->log(
            'visit.cancelled',
            'M03',
            $visit->getMorphClass(),
            $visit->id,
            ['old' => 'scheduled', 'status' => 'cancelled'],
            ['cancel_reason' => $visit->cancel_reason, 'party' => $party],
            $user->id,
            $user->organization_id,
        );

        return $visit->fresh();
    }

    /* ------------------------------------------------------------------ */
    /* M03 S02/S03 — دورة حياة الموعد                                       */
    /* ------------------------------------------------------------------ */

    /** طرف الإلغاء. */
    public static function cancelParties(): array
    {
        return ['guardian', 'school'];
    }

    /**
     * حالة كل إجراء على الموعد الآن: ['ok' => bool, 'why' => ?string].
     * كل إجراء ممنوع يبقى معروضاً ومعطّلاً وسببه معه — فالقاعدة تُقرأ حيث تُطبَّق.
     *
     * @return array<string, array{ok: bool, why: ?string}>
     */
    public static function actionStates(Visit $visit, ?\Illuminate\Support\Carbon $now = null): array
    {
        $now ??= now();
        $display = $visit->display_status;
        $label = __('messages.visits.display.'.$display);
        $live = $visit->status === 'scheduled';
        $when = \App\Support\VisitPresenter::when($visit->scheduled_at, $now);
        $started = $now->gte($visit->scheduled_at);
        $ended = $now->gte($visit->ends_at);

        $state = fn (bool $ok, ?string $why) => ['ok' => $ok, 'why' => $ok ? null : $why];

        return [
            'confirm' => $state($display === 'booked', $display === 'confirmed'
                ? __('m03.rules.already_confirmed')
                : __('m03.rules.confirm_only_booked', ['status' => $label])),
            'attend' => $state($live && $started, $live
                ? __('m03.rules.attend_before_start', ['when' => $when])
                : __('m03.rules.attend_closed', ['status' => $label])),
            'no_show' => $state($live && $ended, $live
                ? __('m03.rules.no_show_before_end', ['when' => $when])
                : __('m03.rules.no_show_closed', ['status' => $label])),
            'reschedule' => $state($live || $display === 'no_show', __('m03.rules.reschedule_closed', ['status' => $label])),
            'cancel' => $state($live, __('m03.rules.cancel_closed', ['status' => $label])),
            'edit' => $state($live, __('m03.rules.edit_closed', ['status' => $label])),
            'outcome' => $state($display === 'done', __('m03.rules.outcome_requires_done')),
        ];
    }

    private function assertAction(Visit $visit, string $action, string $code, string $field = 'status'): void
    {
        $state = self::actionStates($visit)[$action];

        if (! $state['ok']) {
            throw DomainRuleViolation::make($code, [$field => $state['why']]);
        }
    }

    /**
     * تسجيل الحضور: بعد بدء الموعد لا قبله، وعلى موعد قائم فقط. يرفع مرحلة الفرصة إلى «زيارة» (للأمام فقط).
     * النتيجة نصاً اختيارية هنا وتُكتب لاحقاً في تفاصيل الموعد.
     */
    public function attend(User $user, Visit $visit, ?string $outcome = null): Visit
    {
        $this->assertAction($visit, 'attend', $visit->status === 'scheduled'
            ? \App\Support\VisitRuleCode::ATTENDANCE_TOO_EARLY : ErrorCode::INVALID_TRANSITION);

        $outcome = trim((string) $outcome) ?: null;

        $visit->update([
            'status' => 'completed',
            'result' => 'attended',
            'outcome_notes' => $outcome,
            'outcome_recorded_at' => now(),
            'outcome_recorded_by' => $user->id,
        ]);

        $this->syncOpportunityStage($visit);
        $visit->opportunity()->update(['last_activity_at' => now()]);

        $this->audit->log('visit.completed', 'M03', $visit->getMorphClass(), $visit->id,
            ['old' => 'scheduled', 'status' => 'completed', 'result' => 'attended'],
            ['result' => 'attended', 'outcome' => $outcome], $user->id, $user->organization_id);

        return $visit->fresh();
    }

    /** «لم يحضر»: بعد انتهاء الموعد لا قبله. لا يحرّك مرحلة الفرصة. */
    public function noShow(User $user, Visit $visit): Visit
    {
        $this->assertAction($visit, 'no_show', $visit->status === 'scheduled'
            ? \App\Support\VisitRuleCode::NO_SHOW_TOO_EARLY : ErrorCode::INVALID_TRANSITION);

        $visit->update([
            'status' => 'completed',
            'result' => 'no_show',
            'outcome_recorded_at' => now(),
            'outcome_recorded_by' => $user->id,
        ]);

        $visit->opportunity()->update(['last_activity_at' => now()]);

        $this->audit->log('visit.completed', 'M03', $visit->getMorphClass(), $visit->id,
            ['old' => 'scheduled', 'status' => 'completed', 'result' => 'no_show'],
            ['result' => 'no_show'], $user->id, $user->organization_id);

        return $visit->fresh();
    }

    /** نتيجة الزيارة نصاً — على زيارة «تمت» فقط. */
    public function recordOutcome(User $user, Visit $visit, string $outcome): Visit
    {
        $this->assertAction($visit, 'outcome', \App\Support\VisitRuleCode::OUTCOME_REQUIRES_DONE);

        $old = $visit->outcome_notes;
        $visit->update(['outcome_notes' => trim($outcome)]);

        $this->audit->log('visit.outcome_recorded', 'M03', $visit->getMorphClass(), $visit->id,
            ['outcome' => $old], ['outcome' => $visit->outcome_notes], $user->id, $user->organization_id);

        return $visit->fresh();
    }

    /**
     * إعادة الجدولة: «تعديل مؤرخ لا موعد جديد». الموعد السابق محفوظ، والحالة كما هي
     * (ومن «لم يحضر» يعود محجوزاً)، والفترة الجديدة من التوافر لا من هنا.
     */
    public function reschedule(User $user, Visit $visit, string $scheduledAt): Visit
    {
        $this->assertAction($visit, 'reschedule', ErrorCode::INVALID_TRANSITION);

        $new = \Illuminate\Support\Carbon::parse($scheduledAt);
        if ($new->equalTo($visit->scheduled_at)) {
            throw DomainRuleViolation::make(\App\Support\VisitRuleCode::RESCHEDULE_SAME_TIME, ['scheduled_at' => __('m03.rules.reschedule_same')], 422);
        }
        if ($new->lt(now())) {
            throw DomainRuleViolation::make(\App\Support\VisitRuleCode::OUTSIDE_HOURS, ['scheduled_at' => __('m03.rules.slot_past')], 422);
        }
        if (in_array($new->format('Y-m-d'), self::closedDates($visit->organization), true)) {
            throw DomainRuleViolation::make(\App\Support\VisitRuleCode::EXCEPTION_PERIOD, ['scheduled_at' => __('messages.visits.closed_day_error')]);
        }
        if ($visit->branch) {
            $this->availability->assertBookable($visit->branch, $new, (int) $visit->duration_minutes, $visit->responsible_id, $visit->id, false);
        }

        $old = $visit->scheduled_at->copy();
        $wasNoShow = $visit->display_status === 'no_show';

        $visit->update(array_merge([
            'previous_scheduled_at' => $old,
            'scheduled_at' => $new,
            'rescheduled_count' => (int) $visit->rescheduled_count + 1,
        ], $wasNoShow ? [
            'status' => 'scheduled', 'result' => 'pending', 'confirmed_at' => null,
            'outcome_recorded_at' => null, 'outcome_recorded_by' => null,
        ] : []));

        $this->audit->log('visit.rescheduled', 'M03', $visit->getMorphClass(), $visit->id,
            ['scheduled_at' => $old->toDateTimeString(), 'display' => $wasNoShow ? 'no_show' : null],
            ['scheduled_at' => $new->toDateTimeString()], $user->id, $user->organization_id);

        return $visit->fresh();
    }

    /**
     * «تعديل» بيانات الحجز (النوع · المنسق · الحاضرون المتوقعون · المكان · ملاحظات الحجز) على موعد قائم.
     * التعارض المتزامن لا يُكتب فوقه: إن تغيّر السجل بعد فتحه (updated_at) يُرفض التعديل.
     */
    public function updateDetails(User $user, Visit $visit, array $data, ?string $seenVersion = null): Visit
    {
        $this->assertAction($visit, 'edit', ErrorCode::INVALID_TRANSITION);

        if ($seenVersion !== null && $visit->updated_at && $visit->updated_at->toIso8601String() !== $seenVersion) {
            throw DomainRuleViolation::make(\App\Support\VisitRuleCode::EDIT_CONFLICT, ['version' => __('m03.rules.edit_conflict')]);
        }

        $fields = array_intersect_key($data, array_flip(['type', 'responsible_id', 'expected_attendees', 'location', 'notes']));

        if (array_key_exists('responsible_id', $fields) && (int) $fields['responsible_id'] !== (int) $visit->responsible_id && $fields['responsible_id'] && $visit->branch) {
            $this->availability->assertBookable($visit->branch, $visit->scheduled_at, (int) $visit->duration_minutes, (int) $fields['responsible_id'], $visit->id, false);
        }

        $old = $visit->only(array_keys($fields));
        $visit->update($fields);

        $this->audit->log('visit.updated', 'M03', $visit->getMorphClass(), $visit->id,
            $old, $visit->only(array_keys($fields)), $user->id, $user->organization_id);

        return $visit->fresh();
    }

    /**
     * مزامنة مرحلة الفرصة: إكمال الزيارة يؤكد التوجه للمدرسة،
     * فيرفع المرحلة إلى «زيارة» إن كانت خلفها — دون رجوع ودون قفز.
     */
    private function syncOpportunityStage(Visit $visit): void
    {
        $opportunity = $visit->opportunity;

        if (OpportunityService::stageOrder('visit') > OpportunityService::stageOrder($opportunity->status)) {
            $opportunity->update(['status' => 'visit', 'last_activity_at' => now()]);
        }
    }
}
