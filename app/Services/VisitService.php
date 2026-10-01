<?php

namespace App\Services;

use App\Exceptions\DomainRuleViolation;
use App\Exceptions\ErrorCode;
use App\Models\Opportunity;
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
    public function __construct(private AuditLogService $audit) {}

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

        $visit = Visit::create([
            'organization_id' => $user->organization_id,
            'opportunity_id' => $opportunity->id,
            'branch_id' => $opportunity->branch_id,
            'scheduled_at' => $data['scheduled_at'],
            'duration_minutes' => $data['duration_minutes']
                ?? app(SettingService::class)->appointmentDuration($user->organization),
            'location' => $data['location'] ?? null,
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
     * إلغاء الزيارة مع سبب. الإلغاء لا يحرّك مرحلة الفرصة للخلف.
     */
    public function cancel(User $user, Visit $visit, array $data): Visit
    {
        if (self::statusIsTerminal($visit->status)) {
            throw DomainRuleViolation::make(ErrorCode::INVALID_TRANSITION, [
                'status' => __('messages.visits.invalid_transition'),
            ]);
        }

        $visit->update([
            'status' => 'cancelled',
            'cancel_reason' => $data['cancel_reason'] ?? null,
        ]);

        $this->audit->log(
            'visit.cancelled',
            'M03',
            $visit->getMorphClass(),
            $visit->id,
            ['old' => 'scheduled', 'status' => 'cancelled'],
            ['cancel_reason' => $visit->cancel_reason],
            $user->id,
            $user->organization_id,
        );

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
