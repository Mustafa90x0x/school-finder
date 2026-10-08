<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Exceptions\ErrorCode;
use App\Http\Api\ApiEnvelope;
use App\Models\Invoice;
use App\Models\PaymentTransaction;
use App\Models\SubscriptionChangeRequest;
use App\Models\SubscriptionPlan;
use App\Services\Billing\InvoicePresenter;
use App\Services\Billing\PaymentService;
use App\Services\Billing\PlanChangeService;
use App\Support\M09M10\Access;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * M10 — شاشات لوحة التصميم (ص 57–61) عبر /api/v1: التجديد، معاينة تغيير الخطة وطلباته،
 * بنود الفاتورة وحالة عرضها، المعاملات، تسجيل سداد خارجي بمرجعه، وحالة بوابة الدفع.
 * المعالجة الفعلية للدفع خارجية: لا شحن ولا نجاح مصطنع.
 */
class BillingController extends ApiController
{
    public function __construct(private PlanChangeService $changes, private PaymentService $payments) {}

    public function renewal(Request $request): JsonResponse
    {
        $this->assertFinance($request);

        $data = $request->validate(['auto_renew' => ['required', 'boolean']]);
        $sub = $this->changes->setAutoRenew($request->user(), (bool) $data['auto_renew']);

        return ApiEnvelope::item(['id' => $sub->id, 'auto_renew' => (bool) $sub->auto_renew, 'renews_at' => $sub->renews_at?->toIso8601String()]);
    }

    public function preview(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M10', 'screen');

        $data = $request->validate(['period' => ['required', Rule::in(['monthly', 'annual'])]]);
        $p = $this->changes->preview($request->user(), $this->findPlan($request, $id), $data['period']);

        return ApiEnvelope::item([
            'plan_id' => $p['target']->id,
            'current_plan_id' => $p['current_plan']?->id,
            'period' => $p['period'],
            'is_current' => $p['is_current'],
            'price' => $p['price'],
            'currency' => $p['currency'],
            'features_added' => $p['features_added'],
            'features_removed' => $p['features_removed'],
            'limits' => $p['limits'],
            'can_confirm' => $p['can_confirm'],
            'pending_request_id' => $p['pending']?->id,
            // قرارات معلقة تُعاد صراحة بدل قيمة مخترعة.
            'effective' => 'immediate',
            'effective_policy' => null,
            'proration' => null,
        ]);
    }

    public function changeRequests(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M10', 'screen');

        $rows = SubscriptionChangeRequest::where('organization_id', $this->organizationId($request))
            ->latest('id')->limit(50)->get();

        return ApiEnvelope::item(['requests' => $rows->map(fn ($r) => $this->requestPayload($r))->values()]);
    }

    public function storeChangeRequest(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M10', 'screen');

        $orgId = $this->organizationId($request);
        $data = $request->validate([
            'plan_id' => ['required', 'integer', Rule::exists('subscription_plans', 'id')->where(fn ($q) => $q->where('is_global', true)->orWhere('organization_id', $orgId))],
            'period' => ['required', Rule::in(['monthly', 'annual'])],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $req = $this->changes->request($request->user(), SubscriptionPlan::findOrFail($data['plan_id']), $data['period'], $data['note'] ?? null);

        return ApiEnvelope::created($this->requestPayload($req));
    }

    public function decideChangeRequest(Request $request, int $id, string $decision): JsonResponse
    {
        $this->assertLevel($request, 'M10', 'screen');

        $req = SubscriptionChangeRequest::where('organization_id', $this->organizationId($request))->whereKey($id)->first()
            ?? throw ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => 'change_request', 'module' => 'M10']);

        if ($decision !== 'cancel') {
            $this->assertFinance($request);
        }

        $data = $request->validate(['reason' => [$decision === 'reject' ? 'required' : 'sometimes', 'nullable', 'string', 'max:500']]);

        $req = match ($decision) {
            'approve' => $this->changes->approve($request->user(), $req),
            'reject' => $this->changes->reject($request->user(), $req, (string) $data['reason']),
            'cancel' => $this->changes->cancel($request->user(), $req),
        };

        return ApiEnvelope::item($this->requestPayload($req));
    }

    public function invoiceDetail(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M10', 'screen');

        $invoice = $this->findInvoice($request, $id)->load(['subscription.plan', 'campaigns', 'transactions']);

        return ApiEnvelope::item([
            'id' => $invoice->id,
            'number' => $invoice->number,
            'display_status' => InvoicePresenter::displayStatus($invoice),
            'period_start' => $invoice->period_start?->toIso8601String(),
            'period_end' => $invoice->period_end?->toIso8601String(),
            'items' => InvoicePresenter::items($invoice),
            'taxes' => null,
            'total' => (float) $invoice->amount,
            'currency' => $invoice->currency,
            'transactions' => $invoice->transactions->map(fn ($t) => $this->txnPayload($t))->values(),
            'pdf_available' => (bool) config('m09m10.billing.invoice_pdf'),
        ]);
    }

    public function recordPayment(Request $request, int $id): JsonResponse
    {
        $this->assertFinance($request);

        $data = $request->validate([
            'reference' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9\-_.\/ ]+$/'],
            'note' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $txn = $this->payments->recordExternalPayment($request->user(), $this->findInvoice($request, $id), trim($data['reference']), $data['note'] ?? null);

        return ApiEnvelope::created($this->txnPayload($txn));
    }

    public function transactions(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M10', 'screen');

        $rows = PaymentTransaction::where('organization_id', $this->organizationId($request))
            ->orderByDesc('occurred_at')->orderByDesc('id')->limit(100)->get();

        return ApiEnvelope::item([
            'transactions' => $rows->map(fn ($t) => $this->txnPayload($t))->values(),
            'gateway' => ['connected' => PaymentService::gateway()->isConnected()],
        ]);
    }

    public function retry(Request $request, int $id): JsonResponse
    {
        $this->assertFinance($request);

        $txn = PaymentTransaction::where('organization_id', $this->organizationId($request))->whereKey($id)->first()
            ?? throw ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => 'transaction', 'module' => 'M10']);

        return ApiEnvelope::created($this->txnPayload($this->payments->retry($request->user(), $txn)));
    }

    /* ------------------------------------------------------------------ */

    private function assertFinance(Request $request): void
    {
        $this->assertLevel($request, 'M10', 'screen');

        if (! Access::can($request->user(), 'finance')) {
            throw ApiException::forbidden(ErrorCode::NO_MODULE_PERMISSION, [
                'reason' => ErrorCode::NO_MODULE_PERMISSION,
                'module' => 'M10',
                'level' => 'record',
                'required_permission' => 'm10.record',
            ]);
        }
    }

    private function findPlan(Request $request, int $id): SubscriptionPlan
    {
        return SubscriptionPlan::whereKey($id)->where(fn ($q) => $q->where('is_global', true)->orWhere('organization_id', $this->organizationId($request)))->first()
            ?? throw ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => 'plan', 'module' => 'M10']);
    }

    private function findInvoice(Request $request, int $id): Invoice
    {
        return Invoice::where('organization_id', $this->organizationId($request))->whereKey($id)->first()
            ?? throw ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => 'invoice', 'module' => 'M10']);
    }

    private function requestPayload(SubscriptionChangeRequest $r): array
    {
        return [
            'id' => $r->id,
            'from_plan_id' => $r->from_plan_id,
            'to_plan_id' => $r->to_plan_id,
            'period' => $r->period,
            'status' => $r->status,
            'note' => $r->note,
            'decision_reason' => $r->decision_reason,
            'requested_by' => $r->requested_by,
            'decided_by' => $r->decided_by,
            'decided_at' => $r->decided_at?->toIso8601String(),
            'created_at' => $r->created_at?->toIso8601String(),
        ];
    }

    private function txnPayload(PaymentTransaction $t): array
    {
        return [
            'id' => $t->id,
            'invoice_id' => $t->invoice_id,
            'provider' => $t->provider,
            'external_id' => $t->external_id,
            'status' => $t->status,
            'amount' => (float) $t->amount,
            'currency' => $t->currency,
            'description' => $t->description,
            'failure_reason' => $t->failure_reason,
            'retry_of_id' => $t->retry_of_id,
            'refund_of_id' => $t->refund_of_id,
            'occurred_at' => $t->occurred_at?->toIso8601String(),
            'confirmed_at' => $t->confirmed_at?->toIso8601String(),
        ];
    }
}
