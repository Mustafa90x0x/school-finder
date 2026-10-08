<?php

namespace App\Services;

use App\Exceptions\DomainRuleViolation;
use App\Exceptions\ErrorCode;
use App\Models\AdsCampaign;
use App\Models\Application;
use App\Models\Branch;
use App\Models\Invoice;
use App\Models\Opportunity;
use App\Models\PaymentMethod;
use App\Models\Subscription;
use App\Models\SubscriptionLimit;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * الاشتراك والفوترة M10 — الخطط، حدود الاستخدام، الاشتراك الجاري، الفواتير، وسائل الدفع.
 * قواعد المرجع: الخطط العامة (is_global) للقراءة فقط؛ لا حجز مزدوج؛
 * كل عملية اشتراك/دفع/وسيلة دفع توثَّق في سجل التدقيق (module M10).
 */
class BillingService
{
    public function __construct(private AuditLogService $audit) {}

    public static function providers(): array
    {
        return ['card', 'bank', 'stcpay', 'applepay'];
    }

    public static function currencies(): array
    {
        return CurrencyService::codes();
    }

    public static function statuses(): array
    {
        return ['trialing', 'active', 'past_due', 'canceled', 'expired'];
    }

    /**
     * الحالات التي يُطبَّق عليها الإلغاء.
     *
     * `canceled` و`expired` ليسا في القائمة: الإلغاء عليهما
     * بلا معنى، والسماح به يجعل المسار يعيد 200 بلا أثر
     * فيبدو كأنه نجح. `past_due` فيها لأن الاشتراك حيّ وعليه
     * دين — إيقافه قرار إداري لا تحصيل.
     */
    private const LIVE_STATUSES = ['trialing', 'active', 'past_due'];

    /* ------------------------------------------------------------------ */
    /* الخطط */
    /* ------------------------------------------------------------------ */

    public function plans(User $actor)
    {
        return SubscriptionPlan::query()
            ->where(fn ($q) => $q->where('is_global', true)->orWhere('organization_id', $actor->organization_id))
            ->orderByDesc('is_global')
            ->orderBy('sort')
            ->orderBy('id')
            ->get();
    }

    public function currentSubscription(User $actor): ?Subscription
    {
        return Subscription::query()
            ->where('organization_id', $actor->organization_id)
            ->latest('id')
            ->first();
    }

    public function storePlan(User $actor, array $data): SubscriptionPlan
    {
        $key = (string) Str::of($data['key'] ?? Str::slug($data['name'], '-'))->lower()->limit(60, '');

        if (SubscriptionPlan::where('key', $key)->exists()) {
            throw DomainRuleViolation::make(
                ErrorCode::PLAN_KEY_EXISTS,
                ['plan_form' => __('messages.subscription.plan_key_exists')],
            );
        }

        $plan = SubscriptionPlan::create([
            'organization_id' => $actor->organization_id,
            'name' => $data['name'],
            'key' => $key,
            'description' => $data['description'] ?? null,
            'price_monthly' => $data['price_monthly'] ?? 0,
            'price_annual' => $data['price_annual'] ?? 0,
            'currency' => $data['currency'] ?? 'EGP',
            'is_global' => false,
            'is_active' => true,
            'max_users' => $data['max_users'] ?? null,
            'max_branches' => $data['max_branches'] ?? null,
            'max_leads' => $data['max_leads'] ?? null,
            'max_visits' => $data['max_visits'] ?? null,
            'max_applications' => $data['max_applications'] ?? null,
            'max_seats' => $data['max_seats'] ?? null,
            'max_campaigns' => $data['max_campaigns'] ?? null,
            'storage_mb' => $data['storage_mb'] ?? null,
            'features' => $data['features'] ?? [],
            'sort' => $data['sort'] ?? 0,
        ]);

        $this->audit->log(
            'billing.plan_created',
            'M10',
            $plan->getMorphClass(),
            $plan->getKey(),
            null,
            $plan->only(['name', 'key', 'price_monthly', 'price_annual']),
            $actor->id,
            $actor->organization_id,
        );

        return $plan;
    }

    public function updatePlan(User $actor, SubscriptionPlan $plan, array $data): SubscriptionPlan
    {
        // كان يرجع الخطة بلا عمل، فيردّ المتحكم 200 ببيانات لم
        // تتغيّر. صمتٌ في خدمة: المسار يظنّ أنه كتب، فلا يعرف
        // العميل أن الخطط العامة للقراءة فقط.
        if ($plan->is_global) {
            throw DomainRuleViolation::make(
                ErrorCode::PLAN_PROTECTED,
                ['plan_form' => __('messages.subscription.plan_protected_error')],
            );
        }

        if ($plan->organization_id !== $actor->organization_id) {
            throw ValidationException::withMessages([
                'plan_form' => __('messages.subscription.plan_foreign_error'),
            ]);
        }

        $old = $plan->only(['name', 'description', 'price_monthly', 'price_annual', 'is_active']);

        $plan->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'price_monthly' => $data['price_monthly'] ?? $old['price_monthly'],
            'price_annual' => $data['price_annual'] ?? $old['price_annual'],
            'is_active' => (bool) ($data['is_active'] ?? $old['is_active']),
        ]);

        if ($old !== $plan->only(['name', 'description', 'price_monthly', 'price_annual', 'is_active'])) {
            $this->audit->log(
                'billing.plan_updated',
                'M10',
                $plan->getMorphClass(),
                $plan->getKey(),
                $old,
                $plan->only(['name', 'description', 'price_monthly', 'price_annual', 'is_active']),
                $actor->id,
                $actor->organization_id,
            );
        }

        return $plan;
    }

    public function destroyPlan(User $actor, SubscriptionPlan $plan): void
    {
        if ($plan->is_global) {
            throw DomainRuleViolation::make(
                ErrorCode::PLAN_PROTECTED,
                ['plan_form' => __('messages.subscription.plan_protected_error')],
            );
        }

        if ($plan->organization_id !== $actor->organization_id) {
            throw ValidationException::withMessages([
                'plan_form' => __('messages.subscription.plan_foreign_error'),
            ]);
        }

        if (Subscription::where('plan_id', $plan->id)->exists()) {
            throw DomainRuleViolation::make(
                ErrorCode::PLAN_IN_USE,
                ['plan_form' => __('messages.subscription.plan_used_error')],
            );
        }

        $this->audit->log(
            'billing.plan_deleted',
            'M10',
            $plan->getMorphClass(),
            $plan->getKey(),
            $plan->only(['name', 'key']),
            null,
            $actor->id,
            $actor->organization_id,
        );

        $plan->delete();
    }

    /* ------------------------------------------------------------------ */
    /* حدود الاستخدام */
    /* ------------------------------------------------------------------ */

    /**
     * الاستخدام الحالي الفعلي مقابل حدود الخطة.
     *
     * قراءة صرفة: كانت تكتب snapshot في subscription_limits، فكان
     * GET يكتب صفوفاً في كل طلب، ولا شيء في المشروع يقرأ هذا
     * الجدول أصلاً. الطلب الآمن لا يغيّر الحالة، والعدّاد
     * المحسوب هنا أدقّ من لقطة بتاريخ اليوم.
     */
    public function usage(User $actor): array
    {
        $orgId = $actor->organization_id;
        $subscription = $this->currentSubscription($actor);

        // الخطة الاحتياطية تُقرأ بمفتاح عام فريد عبر كل المؤسسات
        // (key عليه قيد فريد في قاعدة البيانات)، فوجود مفتاح
        // مكرر مستأجرٍ آخر مستحيل.
        $plan = $subscription?->plan ?? SubscriptionPlan::where('key', 'starter')->first();

        $usage = [
            'branches' => Branch::where('organization_id', $orgId)->count(),
            'leads' => Opportunity::where('organization_id', $orgId)->count(),
            'visits' => Visit::where('organization_id', $orgId)->count(),
            'applications' => Application::where('organization_id', $orgId)->count(),
            'seats' => Application::where('organization_id', $orgId)->whereNotNull('registered_at')->count(),
            'campaigns' => AdsCampaign::where('organization_id', $orgId)->count(),
            'users' => User::where('organization_id', $orgId)->count(),
        ];

        $limits = [
            'leads' => $plan?->max_leads,
            'visits' => $plan?->max_visits,
            'applications' => $plan?->max_applications,
            'seats' => $plan?->max_seats,
            'campaigns' => $plan?->max_campaigns,
            'users' => $plan?->max_users,
            'branches' => $plan?->max_branches,
        ];

        $overLimit = collect($limits)
            ->filter(fn ($limit) => $limit !== null)
            ->map(fn ($limit, $key) => ['key' => $key, 'limit' => (int) $limit])
            ->filter(fn ($row) => ($usage[$row['key']] ?? 0) > $row['limit'])
            ->values()
            ->all();

        return [
            'subscription' => $subscription,
            'plan' => $plan,
            'usage' => $usage,
            'limits' => $limits,
            'over_limit' => $overLimit,
        ];
    }

    /* ------------------------------------------------------------------ */
    /* الاشتراك */
    /* ------------------------------------------------------------------ */

    public function subscribe(User $actor, SubscriptionPlan $plan, array $data): Subscription
    {
        if (! $plan->is_active) {
            throw DomainRuleViolation::make(
                ErrorCode::PLAN_INACTIVE,
                ['plan_form' => __('messages.subscription.plan_inactive_error')],
            );
        }

        if (! $plan->is_global && $plan->organization_id !== $actor->organization_id) {
            throw ValidationException::withMessages([
                'plan_form' => __('messages.subscription.plan_foreign_error'),
            ]);
        }

        $period = $data['period'] ?? 'monthly';
        $autoRenew = (bool) ($data['auto_renew'] ?? true);
        $now = now();

        // إغلاق الاشتراك الجاري قبل فتح الجديد.	updateOrCreate
        // على (organization_id, plan_id) كان يترك اشتراك الخطة
        // السابقة 'active' بلا نهاية: فتنتهي المؤسسة باشتراكين
        // نشطين، وتحتسبها الفوترة مرّتين. و currentSubscription
        // كان يُخفي العطب بأخذ أحدث صفّ، فالعطل لا يظهر في
        // الواجهة ولا في أي شاشة.
        $replaced = Subscription::query()
            ->where('organization_id', $actor->organization_id)
            ->where('status', 'active')
            ->where('plan_id', '!=', $plan->id)
            ->get(['id', 'plan_id', 'status']);

        if ($replaced->isNotEmpty()) {
            Subscription::query()
                ->whereIn('id', $replaced->pluck('id'))
                ->update([
                    'status' => 'canceled',
                    'canceled_at' => $now,
                    'auto_renew' => false,
                ]);
        }

        // إعادة الاشتراك لنفس الخطة تظهر على الصف نفسه فينقضض
        // حالته من canceled إلى active عبر مصفوفة التحديث أعلاه،
        // فلا يُفتح صف ثانٍ لنفس الخطة.
        $subscription = Subscription::updateOrCreate(
            [
                'organization_id' => $actor->organization_id,
                'plan_id' => $plan->id,
            ],
            [
                'status' => 'active',
                'period' => $period,
                'auto_renew' => $autoRenew,
                'addon_seats' => $data['addon_seats'] ?? 0,
                'started_at' => $now,
                'renews_at' => $period === 'annual' ? $now->copy()->addYear() : $now->copy()->addMonth(),
                'canceled_at' => null,
                'changed_by' => $actor->id,
            ],
        );

        // فاتورة الدورة الجديدة عند الإشتراك أو تغيير الخطة.
        $hasInvoice = Invoice::where('organization_id', $actor->organization_id)
            ->where('subscription_id', $subscription->id)
            ->where('status', 'pending')
            ->exists();

        if (! $hasInvoice) {
            Invoice::create([
                'organization_id' => $actor->organization_id,
                'subscription_id' => $subscription->id,
                'number' => $this->nextInvoiceNumber($actor->organization_id),
                'status' => 'pending',
                'amount' => $period === 'annual' ? $plan->price_annual : $plan->price_monthly,
                'currency' => $plan->currency,
                'description' => $plan->display_name.' — '.($period === 'annual' ? __('messages.subscription.periods.annual') : __('messages.subscription.periods.monthly')),
                'issued_at' => $now,
                'due_at' => $now->copy()->addDays(14),
                // M10 S04: فترة الخدمة التي تغطيها الفاتورة = فترة الاشتراك الجارية.
                'period_start' => $subscription->started_at,
                'period_end' => $subscription->renews_at,
            ]);
        }

        // تحديث لقطة الحدود فور تغيير الخطة.
        SubscriptionLimit::query()->updateOrCreate(
            ['organization_id' => $actor->organization_id, 'plan_id' => $plan->id],
            ['reset_at' => $subscription->renews_at],
        );

        $this->audit->log(
            'billing.subscribed',
            'M10',
            $subscription->getMorphClass(),
            $subscription->getKey(),
            null,
            ['plan' => $plan->key, 'period' => $period, 'status' => 'active'],
            $actor->id,
            $actor->organization_id,
        );

        return $subscription;
    }

    /**
     * إلغاء الاشتراك الجاري — C-M10-3.
     *
     * الإلغاء فوري: `status = canceled` و`canceled_at` الآن
     * و`auto_renew = false`. الجدول لا يحوي حالة «ينتهي في نهاية
     * الدورة»، فلا تُعرض وهي مفترضة.
     *
     * الفواتير المعلَّقة تبقى: فاتورة الفترة الجارية مستحقة
     * ولو أُوقف التجديد. الإلغاء يوقف ما بعده لا ما فات.
     *
     * لا يُستعمل `currentSubscription` هنا: تعيد أحدث صفّ أيّاً
     * كانت حالته، فالإلغاء عليها يعيد 200 على اشتراك منتهٍ
     * ويكتب `canceled_at` جديداً على صفّ متقادم. الاستعلام يقيّد
     * الحالة صراحةً.
     *
     * السبب يُكتب في سجل التدقيق لا في `subscriptions`: الجدول
     * بلا عمود `cancel_reason`، وإضافة عمود له ترحيل لقاعدة
     * البيانات مقابل نصّ يُحفظ في السجل أصلاً.
     */
    public function cancel(User $actor, ?string $reason = null): Subscription
    {
        $subscription = Subscription::query()
            ->where('organization_id', $actor->organization_id)
            ->whereIn('status', self::LIVE_STATUSES)
            ->latest('id')
            ->first();

        if ($subscription === null) {
            throw DomainRuleViolation::make(
                ErrorCode::NO_ACTIVE_SUBSCRIPTION,
                ['subscription_form' => __('messages.subscription.no_active_subscription')],
            );
        }

        $old = [
            'status' => $subscription->status,
            'auto_renew' => (bool) $subscription->auto_renew,
        ];

        $subscription->update([
            'status' => 'canceled',
            'canceled_at' => now(),
            'auto_renew' => false,
        ]);

        $this->audit->log(
            'billing.canceled',
            'M10',
            $subscription->getMorphClass(),
            $subscription->getKey(),
            $old,
            [
                'status' => 'canceled',
                'auto_renew' => false,
                'plan' => $subscription->plan?->key,
                'reason' => $reason,
            ],
            $actor->id,
            $actor->organization_id,
        );

        return $subscription->fresh();
    }

    /* ------------------------------------------------------------------ */
    /* الفواتير */
    /* ------------------------------------------------------------------ */

    public function invoices(User $actor)
    {
        return Invoice::query()
            ->where('organization_id', $actor->organization_id)
            ->with('subscription.plan:id,name,key,is_global')
            ->latest('id')
            ->get();
    }

    public function markPaid(User $actor, Invoice $invoice): Invoice
    {
        if ($invoice->organization_id !== $actor->organization_id) {
            throw ValidationException::withMessages([
                'invoice_form' => __('messages.subscription.invoice_foreign_error'),
            ]);
        }

        if ($invoice->status !== 'paid') {
            $invoice->update(['status' => 'paid', 'paid_at' => now()]);

            $this->audit->log(
                'billing.invoice_marked_paid',
                'M10',
                $invoice->getMorphClass(),
                $invoice->getKey(),
                ['number' => $invoice->number],
                ['number' => $invoice->number, 'paid_at' => now()->toDateTimeString()],
                $actor->id,
                $actor->organization_id,
            );
        }

        return $invoice;
    }

    /* ------------------------------------------------------------------ */
    /* وسائل الدفع */
    /* ------------------------------------------------------------------ */

    public function createMethod(User $actor, array $data): PaymentMethod
    {
        $count = PaymentMethod::where('organization_id', $actor->organization_id)->count();

        $method = PaymentMethod::create([
            'organization_id' => $actor->organization_id,
            'provider' => $data['provider'],
            'currency' => $data['currency'] ?? 'EGP',
            'label' => $data['label'] ?? null,
            'holder_name' => $data['holder_name'] ?? null,
            'masked' => $data['masked'] ?? null,
            'is_default' => $count === 0 || (bool) ($data['is_default'] ?? false),
        ]);

        if ($method->is_default) {
            PaymentMethod::where('organization_id', $actor->organization_id)
                ->where('id', '!=', $method->id)
                ->update(['is_default' => false]);
        }

        $this->audit->log(
            'billing.method_added',
            'M10',
            $method->getMorphClass(),
            $method->getKey(),
            null,
            ['provider' => $method->provider, 'label' => $method->label],
            $actor->id,
            $actor->organization_id,
        );

        return $method;
    }

    public function setDefaultMethod(User $actor, PaymentMethod $method): PaymentMethod
    {
        if ($method->organization_id !== $actor->organization_id) {
            throw ValidationException::withMessages([
                'method_form' => __('messages.subscription.method_foreign_error'),
            ]);
        }

        PaymentMethod::where('organization_id', $actor->organization_id)->update(['is_default' => false]);
        $method->update(['is_default' => true]);

        $this->audit->log(
            'billing.method_default',
            'M10',
            $method->getMorphClass(),
            $method->getKey(),
            null,
            ['provider' => $method->provider, 'is_default' => true],
            $actor->id,
            $actor->organization_id,
        );

        return $method;
    }

    public function deleteMethod(User $actor, PaymentMethod $method): void
    {
        if ($method->organization_id !== $actor->organization_id) {
            throw ValidationException::withMessages([
                'method_form' => __('messages.subscription.method_foreign_error'),
            ]);
        }

        $wasDefault = $method->is_default;

        $this->audit->log(
            'billing.method_removed',
            'M10',
            $method->getMorphClass(),
            $method->getKey(),
            ['provider' => $method->provider, 'masked' => $method->masked],
            null,
            $actor->id,
            $actor->organization_id,
        );

        $method->delete();

        if ($wasDefault) {
            $next = PaymentMethod::where('organization_id', $actor->organization_id)->orderByDesc('id')->first();
            $next?->update(['is_default' => true]);
        }
    }

    /* ------------------------------------------------------------------ */
    /* مساعدون */
    /* ------------------------------------------------------------------ */

    private function nextInvoiceNumber(int $organizationId): string
    {
        do {
            $number = 'INV-'.now()->format('Y').'-'.strtoupper(Str::random(6));
        } while (Invoice::where('organization_id', $organizationId)->where('number', $number)->exists());

        return $number;
    }
}
