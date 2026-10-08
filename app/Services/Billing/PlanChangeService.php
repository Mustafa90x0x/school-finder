<?php

namespace App\Services\Billing;

use App\Exceptions\DomainRuleViolation;
use App\Exceptions\ErrorCode;
use App\Models\Subscription;
use App\Models\SubscriptionChangeRequest;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\BillingService;
use App\Services\PermissionScopeService;
use Illuminate\Support\Facades\DB;

/**
 * تغيير الخطة — M10 S03 (ص 59).
 *
 *  - «لا يُنفذ تغيير قبل عرض هذه المعاينة وتأكيدها بصلاحية مالية» → preview() ثم request().
 *  - «طلب التغيير من غير المفوض يبقى طلبًا معلقًا ولا ينفذ» → بلا m10.record يُحفظ pending فقط.
 *  - التنفيذ الوحيد عبر BillingService::subscribe (السلوك الحالي: فوري). وقت النفاذ والتسوية النسبية
 *    قرار سياسة معلق ويُعرض كذلك.
 *  - تغيير خطة المنصة لا يمسّ دليل الرسوم ولا أي عرض قبول.
 */
class PlanChangeService
{
    public function __construct(private BillingService $billing, private AuditLogService $audit) {}

    public static function canConfirm(User $user): bool
    {
        return PermissionScopeService::can($user, 'M10', 'record');
    }

    public function liveSubscription(int $orgId): ?Subscription
    {
        return Subscription::where('organization_id', $orgId)
            ->whereIn('status', ['trialing', 'active', 'past_due'])
            ->with('plan')->latest('id')->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function preview(User $actor, SubscriptionPlan $target, string $period): array
    {
        $this->assertVisible($actor, $target);

        $current = $this->liveSubscription($actor->organization_id);
        $currentPlan = $current?->plan;
        $usage = $this->billing->usage($actor)['usage'];

        $from = collect($currentPlan?->features ?? []);
        $to = collect($target->features ?? []);

        $limits = [];
        foreach (['users', 'branches', 'leads', 'visits', 'applications', 'seats', 'campaigns'] as $key) {
            $now = $currentPlan?->{'max_'.$key};
            $next = $target->{'max_'.$key};
            if ($now === $next) {
                continue;
            }
            $limits[] = [
                'key' => $key,
                'current' => $now,
                'next' => $next,
                'used' => $usage[$key] ?? 0,
                'over_after' => $next !== null && ($usage[$key] ?? 0) > $next,
            ];
        }

        return [
            'target' => $target,
            'current_plan' => $currentPlan,
            'period' => $period,
            'is_current' => $currentPlan?->id === $target->id && $current?->period === $period,
            'price' => (float) ($period === 'annual' ? $target->price_annual : $target->price_monthly),
            'currency' => $target->currency,
            'features_added' => $to->diff($from)->values()->all(),
            'features_removed' => $from->diff($to)->values()->all(),
            'limits' => $limits,
            'can_confirm' => self::canConfirm($actor),
            'pending' => $this->pendingRequest($actor->organization_id),
        ];
    }

    public function pendingRequest(int $orgId): ?SubscriptionChangeRequest
    {
        return SubscriptionChangeRequest::where('organization_id', $orgId)->where('status', 'pending')
            ->with(['toPlan', 'fromPlan', 'requester:id,name'])->latest('id')->first();
    }

    /**
     * تأكيد المعاينة: صاحب التفويض المالي يُنفّذ فوراً (طلب «applied»)؛ غيره يُنشئ طلباً معلقاً.
     */
    public function request(User $actor, SubscriptionPlan $target, string $period, ?string $note = null): SubscriptionChangeRequest
    {
        $this->assertVisible($actor, $target);

        if (! $target->is_active) {
            throw DomainRuleViolation::make(ErrorCode::PLAN_INACTIVE, ['plan_form' => __('messages.subscription.plan_inactive_error')]);
        }

        $current = $this->liveSubscription($actor->organization_id);
        if ($current && $current->plan_id === $target->id && $current->period === $period) {
            throw DomainRuleViolation::make(ErrorCode::ALREADY_SUBSCRIBED, ['plan_form' => __('m09m10.plans.errors.same_plan')]);
        }

        if ($this->pendingRequest($actor->organization_id) !== null) {
            throw DomainRuleViolation::make('PLAN_CHANGE_PENDING', ['plan_form' => __('m09m10.plans.errors.pending_exists')]);
        }

        return DB::transaction(function () use ($actor, $target, $period, $note, $current) {
            $request = SubscriptionChangeRequest::create([
                'organization_id' => $actor->organization_id,
                'from_plan_id' => $current?->plan_id,
                'to_plan_id' => $target->id,
                'period' => $period,
                'status' => 'pending',
                'note' => $note,
                'requested_by' => $actor->id,
            ]);

            $this->audit->log('billing.change_requested', 'M10', $request->getMorphClass(), $request->id,
                ['plan' => $current?->plan?->key], ['plan' => $target->key, 'period' => $period, 'reason' => $note], $actor->id, $actor->organization_id);

            if (self::canConfirm($actor)) {
                return $this->apply($actor, $request);
            }

            return $request;
        });
    }

    public function approve(User $actor, SubscriptionChangeRequest $request): SubscriptionChangeRequest
    {
        $this->assertOwn($actor, $request);
        $this->assertFinance($actor);
        $this->assertPending($request);

        return DB::transaction(fn () => $this->apply($actor, $request));
    }

    public function reject(User $actor, SubscriptionChangeRequest $request, string $reason): SubscriptionChangeRequest
    {
        $this->assertOwn($actor, $request);
        $this->assertFinance($actor);
        $this->assertPending($request);

        $request->forceFill(['status' => 'rejected', 'decision_reason' => $reason, 'decided_by' => $actor->id, 'decided_at' => now()])->save();

        $this->audit->log('billing.change_rejected', 'M10', $request->getMorphClass(), $request->id,
            ['status' => 'pending'], ['status' => 'rejected', 'reason' => $reason], $actor->id, $actor->organization_id);

        return $request;
    }

    /** سحب الطلب: مقدّمه أو صاحب تفويض مالي. */
    public function cancel(User $actor, SubscriptionChangeRequest $request): SubscriptionChangeRequest
    {
        $this->assertOwn($actor, $request);
        $this->assertPending($request);

        if ($request->requested_by !== $actor->id && ! self::canConfirm($actor)) {
            throw DomainRuleViolation::make(ErrorCode::FORBIDDEN, ['plan_form' => __('m09m10.plans.errors.not_requester')], 403);
        }

        $request->forceFill(['status' => 'canceled', 'decided_by' => $actor->id, 'decided_at' => now()])->save();

        $this->audit->log('billing.change_canceled', 'M10', $request->getMorphClass(), $request->id,
            ['status' => 'pending'], ['status' => 'canceled'], $actor->id, $actor->organization_id);

        return $request;
    }

    /** إدارة التجديد: تشغيل/إيقاف التجديد التلقائي للاشتراك الجاري (تفويض مالي). */
    public function setAutoRenew(User $actor, bool $autoRenew): Subscription
    {
        $this->assertFinance($actor);

        $subscription = $this->liveSubscription($actor->organization_id);
        if ($subscription === null) {
            throw DomainRuleViolation::make(ErrorCode::NO_ACTIVE_SUBSCRIPTION, ['subscription_form' => __('messages.subscription.no_active_subscription')]);
        }

        $old = (bool) $subscription->auto_renew;
        if ($old !== $autoRenew) {
            $subscription->update(['auto_renew' => $autoRenew]);
            $this->audit->log('billing.renewal_updated', 'M10', $subscription->getMorphClass(), $subscription->id,
                ['auto_renew' => $old], ['auto_renew' => $autoRenew], $actor->id, $actor->organization_id);
        }

        return $subscription->fresh('plan');
    }

    /* ------------------------------------------------------------------ */

    private function apply(User $actor, SubscriptionChangeRequest $request): SubscriptionChangeRequest
    {
        $plan = SubscriptionPlan::findOrFail($request->to_plan_id);

        $this->billing->subscribe($actor, $plan, ['period' => $request->period, 'auto_renew' => true]);

        $request->forceFill(['status' => 'applied', 'decided_by' => $actor->id, 'decided_at' => now()])->save();

        $this->audit->log('billing.change_applied', 'M10', $request->getMorphClass(), $request->id,
            ['status' => 'pending'], ['status' => 'applied', 'plan' => $plan->key, 'period' => $request->period], $actor->id, $actor->organization_id);

        return $request->fresh(['toPlan', 'fromPlan']);
    }

    private function assertVisible(User $actor, SubscriptionPlan $plan): void
    {
        if (! $plan->is_global && $plan->organization_id !== $actor->organization_id) {
            throw DomainRuleViolation::make(ErrorCode::NOT_FOUND, ['plan_form' => __('messages.subscription.plan_foreign_error')], 404);
        }
    }

    private function assertOwn(User $actor, SubscriptionChangeRequest $request): void
    {
        if ($request->organization_id !== $actor->organization_id) {
            throw DomainRuleViolation::make(ErrorCode::NOT_FOUND, ['plan_form' => __('messages.subscription.plan_foreign_error')], 404);
        }
    }

    private function assertFinance(User $actor): void
    {
        if (! self::canConfirm($actor)) {
            throw DomainRuleViolation::make(ErrorCode::FORBIDDEN, ['plan_form' => __('m09m10.billing.finance_required')], 403);
        }
    }

    private function assertPending(SubscriptionChangeRequest $request): void
    {
        if ($request->status !== 'pending') {
            throw DomainRuleViolation::make('PLAN_CHANGE_NOT_PENDING', ['plan_form' => __('m09m10.plans.errors.not_pending')]);
        }
    }
}
