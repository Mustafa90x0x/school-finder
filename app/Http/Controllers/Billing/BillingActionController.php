<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\PaymentTransaction;
use App\Models\SubscriptionChangeRequest;
use App\Models\SubscriptionPlan;
use App\Services\AuditLogService;
use App\Services\Billing\InvoicePresenter;
use App\Services\Billing\PaymentService;
use App\Services\Billing\PlanChangeService;
use App\Support\M09M10\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * إجراءات شاشات M10 الجديدة (لوحة التصميم ص 57–61). المعالجة الفعلية للدفع خارجية:
 * لا شحن ولا نجاح يُصطنع — ما لا يمكن تنفيذه بلا موفر موصول يُعرض معطّلاً بسببه.
 */
class BillingActionController extends Controller
{
    public function __construct(private PlanChangeService $changes, private PaymentService $payments) {}

    /** إدارة التجديد (تفويض مالي). */
    public function renewal(Request $request): RedirectResponse|Response
    {
        if (! Access::can($request->user(), 'finance')) {
            return Access::deny('finance', 'M10');
        }

        $data = $request->validate(['auto_renew' => ['required', 'boolean']]);

        return $this->attempt(function () use ($request, $data) {
            $this->changes->setAutoRenew($request->user(), (bool) $data['auto_renew']);

            return $data['auto_renew'] ? __('m09m10.subscription.toasts.renew_on') : __('m09m10.subscription.toasts.renew_off');
        }, 'subscription_form');
    }

    /** تأكيد المعاينة: تنفيذ فوري لصاحب التفويض المالي، أو طلب معلق لغيره. */
    public function requestChange(Request $request): RedirectResponse|Response
    {
        $user = $request->user();
        $data = $request->validate([
            'plan_id' => ['required', 'integer', Rule::exists('subscription_plans', 'id')->where(fn ($q) => $q->where('is_global', true)->orWhere('organization_id', $user->organization_id))],
            'period' => ['required', Rule::in(['monthly', 'annual'])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->attempt(function () use ($user, $data) {
            $req = $this->changes->request($user, SubscriptionPlan::findOrFail($data['plan_id']), $data['period'], $data['note'] ?? null);

            return $req->status === 'applied' ? __('m09m10.plans.toasts.applied') : __('m09m10.plans.toasts.requested');
        }, 'plan_form', fn () => redirect()->route('subscription.index', ['tab' => 'plans']));
    }

    public function decideChange(Request $request, SubscriptionChangeRequest $changeRequest, string $decision): RedirectResponse|Response
    {
        $user = $request->user();

        if ($changeRequest->organization_id !== $user->organization_id) {
            return response()->view('errors.permission', ['module' => 'M10', 'requiredPermission' => 'm10.record', 'record' => true], 403);
        }

        if ($decision !== 'cancel' && ! Access::can($user, 'finance')) {
            return Access::deny('finance', 'M10');
        }

        $reason = $request->validate(['reason' => [$decision === 'reject' ? 'required' : 'nullable', 'string', 'max:500']])['reason'] ?? null;

        return $this->attempt(function () use ($user, $changeRequest, $decision, $reason) {
            match ($decision) {
                'approve' => $this->changes->approve($user, $changeRequest),
                'reject' => $this->changes->reject($user, $changeRequest, (string) $reason),
                'cancel' => $this->changes->cancel($user, $changeRequest),
            };

            return __('m09m10.plans.toasts.'.$decision);
        }, 'plan_form');
    }

    /** سداد تم خارج المنصة ويُسجَّل بمرجعه — يُنشئ معاملة «مؤكدة» ويُعلّم الفاتورة مدفوعة. */
    public function recordPayment(Request $request, Invoice $invoice): RedirectResponse|Response
    {
        if (! Access::can($request->user(), 'finance')) {
            return Access::deny('finance', 'M10');
        }

        if ($invoice->organization_id !== $request->user()->organization_id) {
            return response()->view('errors.permission', ['module' => 'M10', 'requiredPermission' => 'm10.record', 'record' => true], 403);
        }

        $data = $request->validate([
            'reference' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9\-_.\/ ]+$/'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        return $this->attempt(function () use ($request, $invoice, $data) {
            $this->payments->recordExternalPayment($request->user(), $invoice, trim($data['reference']), $data['note'] ?? null);

            return __('m09m10.payments.toasts.recorded', ['number' => $invoice->number]);
        }, 'payment_form');
    }

    /** إعادة محاولة معاملة فاشلة — تحتاج بوابة موصولة؛ وإلا يُرفض بسبب صريح. */
    public function retryPayment(Request $request, PaymentTransaction $transaction): RedirectResponse|Response
    {
        if (! Access::can($request->user(), 'finance')) {
            return Access::deny('finance', 'M10');
        }

        if ($transaction->organization_id !== $request->user()->organization_id) {
            return response()->view('errors.permission', ['module' => 'M10', 'requiredPermission' => 'm10.record', 'record' => true], 403);
        }

        return $this->attempt(function () use ($request, $transaction) {
            $this->payments->retry($request->user(), $transaction);

            return __('m09m10.payments.toasts.retried');
        }, 'payment_form');
    }

    /** عرض الفاتورة (نسخة قابلة للطباعة من البيانات الفعلية). */
    public function showInvoice(Request $request, Invoice $invoice): View|Response
    {
        if ($invoice->organization_id !== $request->user()->organization_id) {
            return response()->view('errors.permission', ['module' => 'M10', 'requiredPermission' => 'm10.screen', 'record' => true], 403);
        }

        $invoice->load(['subscription.plan', 'campaigns', 'transactions']);

        return view('subscription.invoice', [
            'invoice' => $invoice,
            'items' => InvoicePresenter::items($invoice),
            'display' => InvoicePresenter::displayStatus($invoice),
            'organization' => $request->user()->organization,
        ]);
    }

    public function exportInvoices(Request $request): Response
    {
        $user = $request->user();

        if (! Access::can($user, 'billing_export')) {
            return Access::deny('billing_export', 'M10');
        }

        $invoices = Invoice::where('organization_id', $user->organization_id)
            ->with(['subscription.plan:id,name,key,is_global', 'campaigns:id,name,invoice_id,paid_amount', 'transactions:id,invoice_id,status'])
            ->orderByDesc('issued_at')->orderByDesc('id')->get();

        app(AuditLogService::class)->log('billing.invoices_exported', 'M10', null, null, null,
            ['count' => $invoices->count()], $user->id, $user->organization_id);

        return response()->streamDownload(function () use ($invoices) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn ($c) => __('m09m10.invoices.cols.'.$c), ['number', 'period', 'items', 'amount', 'currency', 'status', 'due']));
            foreach ($invoices as $i) {
                fputcsv($out, [
                    $i->number,
                    $i->period_start ? $i->period_start->format('Y-m-d').' – '.$i->period_end?->format('Y-m-d') : '',
                    InvoicePresenter::itemsSummary($i),
                    number_format((float) $i->amount, 2, '.', ''),
                    $i->currency,
                    __('m09m10.invoices.statuses.'.InvoicePresenter::displayStatus($i)),
                    $i->due_at?->format('Y-m-d'),
                ]);
            }
            fclose($out);
        }, 'invoices-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function attempt(callable $fn, string $bag, ?callable $redirect = null): RedirectResponse
    {
        try {
            $message = $fn();
        } catch (ValidationException $e) {
            return back()->withErrors([...$e->errors(), $bag => collect($e->errors())->flatten()->implode(' • ')])->withInput();
        }

        return ($redirect ? $redirect() : back())->with('sf_toast', ['type' => 'success', 'message' => $message]);
    }
}
