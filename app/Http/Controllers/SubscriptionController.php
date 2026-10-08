<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\PaymentMethod;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Services\BillingService;
use App\Services\SettingService;
use App\Models\PaymentTransaction;
use App\Models\SubscriptionChangeRequest;
use App\Services\Billing\PaymentService;
use App\Services\Billing\PlanChangeService;
use App\Support\M09M10\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class SubscriptionController extends Controller
{
    public function __construct(private BillingService $billing)
    {
    }

    private function denyRecord(): Response
    {
        return response()->view('errors.permission', [
            'module' => 'M10',
            'requiredPermission' => 'm10.record',
            'record' => true,
        ], 403);
    }

    /* ------------------------------------------------------------------ */
    /* القائمة (5 تبويبات)                                                 */
    /* ------------------------------------------------------------------ */

    public function index(Request $request): View
    {
        $user = $request->user();
        $orgId = $user->organization_id;

        // ترتيب المرجع (M10): الاشتراك الحالي · الاستخدام والحدود · الخطط والتغيير · الفواتير · وسائل الدفع والمعاملات.
        $tabs = ['subscribe', 'limits', 'plans', 'invoices', 'payments'];
        $tab = $request->query('tab', 'subscribe');
        $tab = in_array($tab, $tabs, true) ? $tab : 'subscribe';

        $changes = app(PlanChangeService::class);
        $subscription = $changes->liveSubscription($orgId) ?? $this->billing->currentSubscription($user)?->load('plan');

        $data = [
            'tab' => $tab,
            'subscription' => $subscription,
            'canFinance' => Access::can($user, 'finance'),
            'canExport' => Access::can($user, 'billing_export'),
            'gateway' => PaymentService::gateway(),
            'pendingChange' => $changes->pendingRequest($orgId),
        ];

        $data += match ($tab) {
            'subscribe' => $this->subscribeTab($user, $subscription),
            'limits' => $this->limitsTab($user),
            'plans' => $this->plansTab($request, $subscription),
            'invoices' => $this->invoicesTab($request),
            'payments' => $this->paymentsTab($user),
        };

        return view('subscription.index', $data);
    }

    private function subscribeTab($user, ?Subscription $subscription): array
    {
        return [
            'branches' => \App\Models\Branch::where('organization_id', $user->organization_id)->orderBy('sort')->orderBy('id')->get(['id', 'name', 'is_active']),
            'defaultMethod' => PaymentMethod::where('organization_id', $user->organization_id)->orderByDesc('is_default')->orderByDesc('id')->first(),
        ];
    }

    private function limitsTab($user): array
    {
        $usage = $this->billing->usage($user);

        // «تظهر هنا المزايا التي لها حد معتمد في تعريف الخطة فقط».
        $rows = collect($usage['limits'])
            ->filter(fn ($limit) => $limit !== null)
            ->map(fn ($limit, $key) => [
                'key' => $key,
                'used' => (int) ($usage['usage'][$key] ?? 0),
                'limit' => (int) $limit,
                'ratio' => (int) $limit > 0 ? ($usage['usage'][$key] ?? 0) / (int) $limit : null,
                'over' => ($usage['usage'][$key] ?? 0) > (int) $limit,
            ])
            ->values();

        return [
            'usageData' => $usage,
            'limitRows' => $rows,
            'nearest' => $rows->filter(fn ($r) => $r['ratio'] !== null)->sortByDesc('ratio')->take(2)->values(),
            'unlimited' => collect($usage['limits'])->filter(fn ($l) => $l === null)->keys(),
            'activeUsers' => \App\Models\User::where('organization_id', $user->organization_id)->where('is_active', true)->count(),
            'threshold' => \App\Services\SubscriptionLimitWarning::APPROACHING_THRESHOLD,
        ];
    }

    private function plansTab(Request $request, ?Subscription $subscription): array
    {
        $user = $request->user();
        $plans = $this->billing->plans($user)->filter(fn ($p) => $p->is_active)->values();

        $preview = null;
        if ($request->filled('preview')) {
            $period = in_array($request->query('period'), ['monthly', 'annual'], true) ? $request->query('period') : ($subscription?->period ?? 'monthly');
            $target = $plans->firstWhere('id', (int) $request->query('preview'));
            $preview = $target ? app(PlanChangeService::class)->preview($user, $target, $period) : null;
        }

        return [
            'plans' => $plans,
            'preview' => $preview,
            'recentRequests' => SubscriptionChangeRequest::where('organization_id', $user->organization_id)
                ->with(['toPlan:id,name,key,is_global', 'fromPlan:id,name,key,is_global', 'requester:id,name', 'decider:id,name'])
                ->latest('id')->limit(5)->get(),
        ];
    }

    private function invoicesTab(Request $request): array
    {
        $user = $request->user();
        $invoices = Invoice::where('organization_id', $user->organization_id)
            ->with(['subscription.plan:id,name,key,is_global,currency', 'campaigns:id,name,invoice_id,paid_amount', 'transactions:id,invoice_id,status,external_id,provider'])
            ->orderByDesc('issued_at')->orderByDesc('id')
            ->get();

        $selected = $request->filled('invoice')
            ? $invoices->firstWhere('id', (int) $request->query('invoice'))
            : ($invoices->first(fn ($i) => in_array($i->status, ['pending', 'overdue'], true)) ?? $invoices->first());

        return [
            'invoices' => $invoices,
            'selected' => $selected,
            'pdfAvailable' => (bool) config('m09m10.billing.invoice_pdf'),
        ];
    }

    private function paymentsTab($user): array
    {
        return [
            'methods' => PaymentMethod::where('organization_id', $user->organization_id)->orderByDesc('is_default')->orderByDesc('id')->get(),
            'transactions' => PaymentTransaction::where('organization_id', $user->organization_id)
                ->with(['invoice:id,number', 'retries:id,retry_of_id,external_id,status', 'retryOf:id,external_id'])
                ->orderByDesc('occurred_at')->orderByDesc('id')->limit(100)->get(),
            'payableInvoices' => Invoice::where('organization_id', $user->organization_id)->whereIn('status', ['pending', 'overdue'])->orderBy('due_at')->get(),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* الخطط                                                              */
    /* ------------------------------------------------------------------ */

    public function storePlan(Request $request): RedirectResponse|Response
    {
        // M10: إجراء مالي — m10.record («تفويض مالي»).
        if (! Access::can($request->user(), 'finance')) {
            return Access::deny('finance', 'M10');
        }

        $validator = Validator::make($request->all(), [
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
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'plan_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        try {
            $this->billing->storePlan($request->user(), $validator->validated());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'plan_form' => collect($e->errors())->flatten()->implode(' • ')])->withInput();
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.subscription.plan_created_toast')]);
    }

    public function updatePlan(Request $request, SubscriptionPlan $plan): RedirectResponse|Response
    {
        // M10: إجراء مالي — m10.record («تفويض مالي»).
        if (! Access::can($request->user(), 'finance')) {
            return Access::deny('finance', 'M10');
        }

        if ($plan->is_global || $plan->organization_id !== $request->user()->organization_id) {
            return $this->denyRecord();
        }

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price_monthly' => ['nullable', 'numeric', 'min:0'],
            'price_annual' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'plan_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        $this->billing->updatePlan($request->user(), $plan, $validator->validated());

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.subscription.plan_updated_toast')]);
    }

    public function destroyPlan(Request $request, SubscriptionPlan $plan): RedirectResponse|Response
    {
        // M10: إجراء مالي — m10.record («تفويض مالي»).
        if (! Access::can($request->user(), 'finance')) {
            return Access::deny('finance', 'M10');
        }

        if ($plan->is_global || $plan->organization_id !== $request->user()->organization_id) {
            return $this->denyRecord();
        }

        try {
            $this->billing->destroyPlan($request->user(), $plan);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'plan_form' => collect($e->errors())->flatten()->implode(' • ')]);
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.subscription.plan_deleted_toast')]);
    }

    /* ------------------------------------------------------------------ */
    /* الاشتراك                                                            */
    /* ------------------------------------------------------------------ */

    public function subscribe(Request $request): RedirectResponse|Response
    {
        // M10: إجراء مالي — m10.record («تفويض مالي»).
        if (! Access::can($request->user(), 'finance')) {
            return Access::deny('finance', 'M10');
        }

        $validator = Validator::make($request->all(), [
            'plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
            'period' => ['required', 'string', Rule::in(['monthly', 'annual'])],
            'auto_renew' => ['nullable', 'boolean'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'plan_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        $plan = SubscriptionPlan::findOrFail($validator->validated()['plan_id']);

        try {
            $this->billing->subscribe($request->user(), $plan, $validator->validated());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'plan_form' => collect($e->errors())->flatten()->implode(' • ')])->withInput();
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.subscription.subscribed_toast')]);
    }

    /* ------------------------------------------------------------------ */
    /* الفواتير                                                            */
    /* ------------------------------------------------------------------ */

    public function markInvoicePaid(Request $request, Invoice $invoice): RedirectResponse|Response
    {
        // M10: إجراء مالي — m10.record («تفويض مالي»).
        if (! Access::can($request->user(), 'finance')) {
            return Access::deny('finance', 'M10');
        }

        if ($invoice->organization_id !== $request->user()->organization_id) {
            return $this->denyRecord();
        }

        try {
            $this->billing->markPaid($request->user(), $invoice);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'invoice_form' => collect($e->errors())->flatten()->implode(' • ')]);
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.subscription.invoice_paid_toast')]);
    }

    /* ------------------------------------------------------------------ */
    /* وسائل الدفع                                                         */
    /* ------------------------------------------------------------------ */

    public function storeMethod(Request $request): RedirectResponse|Response
    {
        // M10: إجراء مالي — m10.record («تفويض مالي»).
        if (! Access::can($request->user(), 'finance')) {
            return Access::deny('finance', 'M10');
        }

        $validator = Validator::make($request->all(), [
            'provider' => ['required', 'string', Rule::in(BillingService::providers())],
            'currency' => ['nullable', 'string', 'max:4', Rule::in(BillingService::currencies())],
            'label' => ['nullable', 'string', 'max:80'],
            'holder_name' => ['nullable', 'string', 'max:120'],
            'masked' => ['nullable', 'string', 'max:40'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'method_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        try {
            $this->billing->createMethod($request->user(), $validator->validated());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'method_form' => collect($e->errors())->flatten()->implode(' • ')]);
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.subscription.method_added_toast')]);
    }

    public function defaultMethod(Request $request, PaymentMethod $method): RedirectResponse|Response
    {
        // M10: إجراء مالي — m10.record («تفويض مالي»).
        if (! Access::can($request->user(), 'finance')) {
            return Access::deny('finance', 'M10');
        }

        if ($method->organization_id !== $request->user()->organization_id) {
            return $this->denyRecord();
        }

        try {
            $this->billing->setDefaultMethod($request->user(), $method);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'method_form' => collect($e->errors())->flatten()->implode(' • ')]);
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.subscription.method_default_toast')]);
    }

    public function destroyMethod(Request $request, PaymentMethod $method): RedirectResponse|Response
    {
        // M10: إجراء مالي — m10.record («تفويض مالي»).
        if (! Access::can($request->user(), 'finance')) {
            return Access::deny('finance', 'M10');
        }

        if ($method->organization_id !== $request->user()->organization_id) {
            return $this->denyRecord();
        }

        try {
            $this->billing->deleteMethod($request->user(), $method);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'method_form' => collect($e->errors())->flatten()->implode(' • ')]);
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.subscription.method_removed_toast')]);
    }
}