<?php

namespace App\Services;

use App\Exceptions\DomainRuleViolation;
use App\Exceptions\ErrorCode;
use App\Models\Opportunity;
use App\Models\OpportunityCall;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * تسجيل المكالمات على الفرصة (لوحة التصميم ص 7–8).
 * القواعد: لا نشاط يُسجَّل على فرصة مغلقة (OPPORTUNITY_CLOSED)، ووقت المكالمة لا يكون في المستقبل
 * (تحقق الإدخال). المكالمة لا تغيّر مرحلة CRM ولا تُنشئ مهمة ولا تُغلق مهمة.
 * «نتيجة الاتصال» كمفردة من قواعد العملاء قرار معلّق — يُخزَّن «رُدّ/لم يُرد» وملخص مكتوب فقط.
 */
class CallService
{
    public function __construct(private AuditLogService $audit) {}

    public static function blocker(Opportunity $opportunity): ?string
    {
        return $opportunity->isClosed() ? ErrorCode::OPPORTUNITY_CLOSED : null;
    }

    /**
     * @param  array{direction?: string, connected?: bool, duration_minutes?: int|null, summary?: string|null, called_at?: string|null}  $data
     */
    public function log(User $user, Opportunity $opportunity, array $data): OpportunityCall
    {
        if (($code = self::blocker($opportunity)) !== null) {
            throw DomainRuleViolation::make($code, ['opportunity_id' => __('api.errors.'.$code)]);
        }

        $call = OpportunityCall::create([
            'organization_id' => $opportunity->organization_id,
            'opportunity_id' => $opportunity->id,
            'direction' => $data['direction'] ?? 'out',
            'connected' => (bool) ($data['connected'] ?? true),
            'duration_minutes' => $data['duration_minutes'] ?? null,
            'summary' => $data['summary'] ?? null,
            'called_at' => isset($data['called_at']) && $data['called_at'] ? Carbon::parse($data['called_at']) : now(),
            'created_by' => $user->id,
        ]);

        $opportunity->forceFill(['last_activity_at' => now()])->save();

        $this->audit->log(
            'opportunity.call_logged',
            'M02',
            $opportunity->getMorphClass(),
            $opportunity->id,
            null,
            [
                'call_id' => $call->id,
                'direction' => $call->direction,
                'connected' => $call->connected,
                'duration_minutes' => $call->duration_minutes,
                'branch_id' => $opportunity->branch_id,
            ],
            $user->id,
            $user->organization_id,
        );

        return $call;
    }

    /** قواعد الإدخال المشتركة بين الويب و/api/v1. */
    public static function rules(): array
    {
        return [
            'direction' => ['required', 'in:'.implode(',', OpportunityCall::DIRECTIONS)],
            'connected' => ['required', 'boolean'],
            'duration_minutes' => ['nullable', 'integer', 'min:0', 'max:600'],
            'summary' => ['nullable', 'string', 'max:500'],
            'called_at' => ['nullable', 'date', 'before_or_equal:now'],
        ];
    }

    public static function toArray(OpportunityCall $call): array
    {
        return [
            'id' => (int) $call->id,
            'direction' => $call->direction,
            'connected' => (bool) $call->connected,
            'duration_minutes' => $call->duration_minutes,
            'summary' => $call->summary,
            'called_at' => $call->called_at?->toIso8601String(),
            'author' => $call->author ? ['id' => (int) $call->author->id, 'name' => $call->author->name] : null,
        ];
    }
}
