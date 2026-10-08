<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Exceptions\ErrorCode;
use App\Http\Api\ApiEnvelope;
use App\Http\Resources\InvoiceResource;
use App\Http\Resources\PaymentMethodResource;
use App\Http\Resources\SubscriptionPlanResource;
use App\Http\Resources\SubscriptionResource;
use App\Models\Invoice;
use App\Models\PaymentMethod;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Services\BillingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * الاشتراك والفوترة — M10.
 *
 * خمسة تبويبات: plans، limits، subscribe، invoices، payments.
 *
 * قرارات تختلف عن الويب:
 *
 * 1) حالة الفاتورة مطلقة: PATCH /invoices/{id} {status: "paid"}
 *    بدل POST /invoices/{id}/pay. مسار «ادفع» بلا جسم فعل واحد
 *    لا غير، فحقل الحالة يجعل إضافة حالة أخرى (مثلاً «متعثر»)
 *    لا تستلزم مساراً جديداً. الدالة المتاحة الآن هي الدفع
 *    وحده، فأي قيمة أخرى خطأ صريح لا مسار صامت.
 *
 * 2) لا GET بالمعرّف لأي مورد: لا صفحة عرض فردية في الويب،
 *    والقوائم تحمل كل ما يحتاجه العميل.
 *
 * 3) الخطط العامة (is_global) مقروءة للجميع وغير قابلة للكتابة
 *    لأحد — وهي مشتركة عمداً: الخطة العامة في كل مؤسسة.
 */
class SubscriptionController extends ApiController
{
    public function __construct(private BillingService $billing) {}

    /* ------------------------------------------------------------------ */
    /* التبويبات */
    /* ------------------------------------------------------------------ */

    public function index(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M10', 'screen');

        $tab = $this->tab($request);

        // مطابقة صريحة لا استدعاء ديناميكي. أسماء دوال PHP غير
        // حسّاسة لحالة الأحرف، ف subscribeTab() كانت تُنفَّذ
        // subscribe() — منشئ اشتراك لا قارئ تبويب — فأي GET
        // على تبويب الاشتراك كان يطلب body.
        $payload = match ($tab) {
            'plans' => $this->plansTab($request),
            'limits' => $this->limitsTab($request),
            'subscribe' => $this->subscribeTab($request),
            'invoices' => $this->invoicesTab($request),
            'payments' => $this->paymentsTab($request),
        };

        return ApiEnvelope::item($payload, [
            'tab' => $tab,
            'tabs' => $this->tabs(),
        ]);
    }

    public function filters(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M10', 'screen');

        return ApiEnvelope::item([
            'providers' => BillingService::providers(),
            'currencies' => BillingService::currencies(),
            'statuses' => BillingService::statuses(),
            'periods' => ['monthly', 'annual'],
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* الخطط */
    /* ------------------------------------------------------------------ */

    public function storePlan(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M10');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'key' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9\-_]+$/'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price_monthly' => ['nullable', 'numeric', 'min:0'],
            'price_annual' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'max:4', Rule::in(BillingService::currencies())],
            'max_users' => ['nullable', 'integer', 'min:0'],
            'max_branches' => ['nullable', 'integer', 'min:0'],
            'max_leads' => ['nullable', 'integer', 'min:0'],
            'max_visits' => ['nullable', 'integer', 'min:0'],
            'max_applications' => ['nullable', 'integer', 'min:0'],
            'max_seats' => ['nullable', 'integer', 'min:0'],
            'max_campaigns' => ['nullable', 'integer', 'min:0'],
            'storage_mb' => ['nullable', 'string', 'max:20'],
            'sort' => ['nullable', 'integer', 'min:0'],
        ]);

        $plan = $this->billing->storePlan($request->user(), $data);

        return ApiEnvelope::created(SubscriptionPlanResource::make($plan), null, ['id' => $plan->id]);
    }

    public function updatePlan(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M10');

        $plan = $this->findOwnPlan($request, $id);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price_monthly' => ['nullable', 'numeric', 'min:0'],
            'price_annual' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $this->billing->updatePlan($request->user(), $plan, $data);

        return ApiEnvelope::item(SubscriptionPlanResource::make($plan->fresh()));
    }

    public function destroyPlan(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M10');

        $plan = $this->findOwnPlan($request, $id);

        $this->billing->destroyPlan($request->user(), $plan);

        return ApiEnvelope::item(['id' => $plan->id], ['deleted' => true]);
    }

    /* ------------------------------------------------------------------ */
    /* الاشتراك */
    /* ------------------------------------------------------------------ */

    public function subscribe(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M10');

        $orgId = $this->organizationId($request);

        $data = $request->validate([
            // الخطة إمّا نظامية (is_global) أو من مؤسستك. الخطة
            // الخاصة بمستأجر آخر تُرفض عند الحقل لا بصمت: id
            // موجود فعلاً، فـ 404 هنا مضلّل.
            'plan_id' => ['required', 'integer', Rule::exists('subscription_plans', 'id')
                ->where(fn ($q) => $q->where('is_global', true)
                    ->orWhere('organization_id', $orgId))],
            'period' => ['required', Rule::in(['monthly', 'annual'])],
            'auto_renew' => ['nullable', 'boolean'],
            'addon_seats' => ['nullable', 'integer', 'min:0'],
        ]);

        $plan = SubscriptionPlan::findOrFail($data['plan_id']);

        $subscription = $this->billing->subscribe($request->user(), $plan, $data);

        return ApiEnvelope::item(
            SubscriptionResource::make($subscription->load('plan')),
            ['renews_at' => $subscription->renews_at?->toIso8601String()],
        );
    }

/**
     * POST /subscription/cancel — إلغاء الاشتراك الجاري.
     *
     * بلا معرّف: يخصّ اشتراك المؤسسة لا صفّاً بعينه. والقبول
     * بمعرّف كان سيتيح إلغاء صفّ منتهٍ فيعيد 200 ويبدو كأنه
     * أوقف شيئاً قائماً.
     */
    public function cancel(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M10');

        $data = $request->validate([
            // الإلغاء فوري فقط. الجدول لا يحوي حالة «ينتهي في
            // نهاية الدورة»، فعرضها اختراع حالة لا يقرأها شيء
            // ولا تحسبها الفوترة.
            'reason' => ['nullable', 'string', 'max:200'],
        ]);

        $subscription = $this->billing->cancel(
            $request->user(),
            $data['reason'] ?? null,
        );

        return ApiEnvelope::item(
            SubscriptionResource::make($subscription->load('plan')),
            [
                'canceled_at' => $subscription->canceled_at?->toIso8601String(),
                'ended' => true,
            ],
        );
    }

    /* ------------------------------------------------------------------ */
    /* الفواتير*/
    /* ------------------------------------------------------------------ */

    public function showInvoice(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M10', 'screen');

        return ApiEnvelope::item(InvoiceResource::make($this->findInvoice($request, $id)));
    }

    public function updateInvoice(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M10');

        $invoice = $this->findInvoice($request, $id);

        $data = $request->validate([
            // الإجراء المتاح الآن هو الدفع وحده. «مدفوع» تُقبل،
            // وأي حالة أخرى خطأ صريح بدل مسار جديد لكل حالة.
            'status' => ['required', Rule::in(['paid'])],
        ]);

        $wasPaid = $invoice->status === 'paid';

        $this->billing->markPaid($request->user(), $invoice);

        return ApiEnvelope::item(
            InvoiceResource::make($invoice->fresh()),
            ['unchanged' => $wasPaid],
        );
    }

/* ------------------------------------------------------------------ */
    /* وسائل الدفع*/
    /* ------------------------------------------------------------------ */

    public function showMethod(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M10', 'screen');

        return ApiEnvelope::item(PaymentMethodResource::make($this->findMethod($request, $id)));
    }

    public function storeMethod(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M10');

        $data = $request->validate([
            'provider' => ['required', Rule::in(BillingService::providers())],
            'currency' => ['nullable', 'string', 'max:4', Rule::in(BillingService::currencies())],
            'label' => ['nullable', 'string', 'max:80'],
            'holder_name' => ['nullable', 'string', 'max:120'],
            // بيانات الوسيلة لا تُخزَّن: لا رقم كامل ولا رمز تحقق.
            // masked للحماية، والعميل يرسم منه آخر أربعة.
            'masked' => ['nullable', 'string', 'max:40'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $method = $this->billing->createMethod($request->user(), $data);

        return ApiEnvelope::created(PaymentMethodResource::make($method), null, ['id' => $method->id]);
    }

    public function defaultMethod(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M10');

        $method = $this->findMethod($request, $id);

        $this->billing->setDefaultMethod($request->user(), $method);

        return ApiEnvelope::item(PaymentMethodResource::make($method->fresh()));
    }

    public function destroyMethod(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M10');

        $method = $this->findMethod($request, $id);

        $this->billing->deleteMethod($request->user(), $method);

        return ApiEnvelope::item(['id' => $method->id], ['deleted' => true]);
    }

    /* ------------------------------------------------------------------ */
    /* تبويبات القراءة */
    /* ------------------------------------------------------------------ */

    /**
     * @return array<string, mixed>
     */
    private function plansTab(Request $request): array
    {
        $orgId = $this->organizationId($request);

        $plans = $this->billing->plans($request->user());

        // is_current لا يُحسب صفّاً صفّاً: N+1 على قائمة الخطط.
        $current = $this->orgScopedQuery($request, Subscription::class)
            ->where('status', 'active')
            ->pluck('plan_id')
            ->all();

        $plans->each(function ($plan) use ($current) {
            $plan->is_current = in_array($plan->id, $current, true);
        });

        return [
            'plans' => SubscriptionPlanResource::collection($plans)->resolve($request),
            'totals' => [
                'plans' => $plans->count(),
                'plans_global' => $plans->where('is_global', true)->count(),
                'plans_own' => $plans->where('is_global', false)->count(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function limitsTab(Request $request): array
    {
        $usage = $this->billing->usage($request->user());

        $rows = collect($usage['limits'])
            ->map(fn ($limit, $key) => [
                'key' => $key,
                'used' => (int) ($usage['usage'][$key] ?? 0),
                'limit' => $limit !== null ? (int) $limit : null,
                'unlimited' => $limit === null,
                'over' => $limit !== null && ($usage['usage'][$key] ?? 0) > (int) $limit,
            ])
            ->values()
            ->all();

        return [
            'rows' => $rows,
            'plan' => $usage['plan'] ? SubscriptionPlanResource::make($usage['plan'])->resolve($request) : null,
            'subscription' => $usage['subscription']
                ? SubscriptionResource::make($usage['subscription']->load('plan'))->resolve($request)
                : null,
            'over_limit' => $usage['over_limit'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function subscribeTab(Request $request): array
    {
        $subscription = $this->billing->currentSubscription($request->user());

        return [
            'subscription' => $subscription
                ? SubscriptionResource::make($subscription->load('plan'))->resolve($request)
                : null,
            'periods' => ['monthly', 'annual'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function invoicesTab(Request $request): array
    {
        $request->validate([
            'status' => ['sometimes', Rule::in(['pending', 'paid', 'overdue', 'canceled'])],
        ]);

        $status = $request->query('status');

        $invoices = $this->orgScopedQuery($request, Invoice::class)
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')
            ->get();

        return [
            'invoices' => InvoiceResource::collection($invoices)->resolve($request),
            'totals' => [
                'invoices' => $invoices->count(),
                'invoices_amount' => (float) $invoices->sum('amount'),
                'invoices_paid' => $invoices->where('status', 'paid')->count(),
                'invoices_pending' => $invoices->where('status', 'pending')->count(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentsTab(Request $request): array
    {
        $methods = $this->orgScopedQuery($request, PaymentMethod::class)
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->get();

        return [
            'methods' => PaymentMethodResource::collection($methods)->resolve($request),
            'providers' => BillingService::providers(),
            'totals' => ['methods' => $methods->count()],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* مساعدات */
    /* ------------------------------------------------------------------ */

    private function tabs(): array
    {
        return ['plans', 'limits', 'subscribe', 'invoices', 'payments'];
    }

    private function tab(Request $request): string
    {
        $tab = (string) $request->query('tab', 'plans');

        if (! in_array($tab, $this->tabs(), true)) {
            $this->failFilter('tab');
        }

        return $tab;
    }

    /**
     * خطة قابلة للتعديل: خاصة بمؤسستك وغير عامة.
     *
     * الخطة العامة تصل 409 لا 404: موجودة ومنشورة للجميع،
     * والعميل يعلم أنها للقراءة فقط. أمّا خطة مستأجر آخر
     * فـ 404: وجودها لا يُكشف.
     */
    private function findOwnPlan(Request $request, int $id): SubscriptionPlan
    {
        $plan = $this->orgScopedQuery($request, SubscriptionPlan::class)
            ->whereKey($id)
            ->first();

        if ($plan !== null) {
            return $plan;
        }

        $isGlobal = SubscriptionPlan::where('is_global', true)->whereKey($id)->exists();

        // الخطة العامة تصل 409 لا 404: موجودة ومنشورة للجميع،
        // والعميل يعلم أنها للقراءة فقط. أمّا خطة مستأجر آخر
        // فـ 404: وجودها لا يُكشف.
        if ($isGlobal) {
            throw ApiException::conflict(ErrorCode::PLAN_PROTECTED, [
                'reason' => ErrorCode::PLAN_PROTECTED,
                'module' => 'M10',
                'resource' => 'plan',
            ]);
        }

        throw ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => 'plan', 'module' => 'M10']);
    }

    private function findInvoice(Request $request, int $id): Invoice
    {
        $invoice = $this->orgScopedQuery($request, Invoice::class)->whereKey($id)->first();

        if ($invoice === null) {
            throw ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => 'invoice', 'module' => 'M10']);
        }

        return $invoice;
    }

    private function findMethod(Request $request, int $id): PaymentMethod
    {
        $method = $this->orgScopedQuery($request, PaymentMethod::class)->whereKey($id)->first();

        if ($method === null) {
            throw ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => 'payment_method', 'module' => 'M10']);
        }

        return $method;
    }
}
