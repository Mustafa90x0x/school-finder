<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\PaymentMethod;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Services\BillingService;
use App\Services\SettingService;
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

        $tabs = ['plans', 'limits', 'subscribe', 'invoices', 'payments'];
        $tab = $request->query('tab', 'plans');
        $tab = in_array($tab, $tabs, true) ? $tab : 'plans';

        $plans = $this->billing->plans($user);
        $subscription = $this->billing->currentSubscription($user);
        $usage = $this->billing->usage($user);
        $invoices = $this->billing->invoices($user);
        $methods = PaymentMethod::where('organization_id', $user->organization_id)
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->get();

        $orgSettings = (new SettingService)->allGroups($user->organization);
        $orgCurrency = $orgSettings['s01']['currency'] ?? 'EGP';

        $plans->map(function ($plan) use ($user) {
            $plan->is_current = Subscription::where('organization_id', $user->organization_id)
                ->where('plan_id', $plan->id)
                ->exists();

            return $plan;
        });

        $totals = [
            'plans' => $plans->count(),
            'limits' => count($usage['limits']),
            'subscription' => $subscription?->status ?? 'none',
            'invoices_total' => $invoices->sum('amount'),
            'invoices_paid' => $invoices->where('status', 'paid')->count(),
            'invoices_pending' => $invoices->where('status', 'pending')->count(),
            'methods' => $methods->count(),
        ];

        return view('subscription.index', [
            'tab' => $tab,
            'plans' => $plans,
            'subscription' => $subscription,
            'usageData' => $usage,
            'invoices' => $invoices,
            'methods' => $methods,
            'providers' => BillingService::providers(),
            'currencies' => BillingService::currencies(),
            'orgCurrency' => $orgCurrency,
            'totals' => $totals,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* الخطط                                                              */
    /* ------------------------------------------------------------------ */

    public function storePlan(Request $request): RedirectResponse
    {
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

    public function subscribe(Request $request): RedirectResponse
    {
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

    public function storeMethod(Request $request): RedirectResponse
    {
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