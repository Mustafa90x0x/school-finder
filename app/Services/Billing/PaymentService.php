<?php

namespace App\Services\Billing;

use App\Exceptions\DomainRuleViolation;
use App\Models\Invoice;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\BillingService;
use Illuminate\Support\Facades\DB;

/**
 * معاملات دفع اشتراك المنصة — M10 S05.
 *
 * قواعد اللوحة:
 *  - «لا تُعرض حالة مدفوعة إلا بتأكيد من المصدر»: الفاتورة تُعلَّم مدفوعة من معاملة confirmed فقط
 *    (حدث موفر، أو سداد خارجي يسجّله صاحب تفويض مالي بمرجعه البنكي).
 *  - «تكرار الإشعار لا ينشئ دفعة ثانية»: (provider, external_id) فريد، والحدث المكرر يعيد المعاملة نفسها.
 *  - «إعادة المحاولة … محاولة جديدة بمعرف مستقل» ولا التزام ثانٍ على الفاتورة — وتحتاج بوابة موصولة.
 */
class PaymentService
{
    public function __construct(private AuditLogService $audit, private BillingService $billing) {}

    public static function gateway(): PaymentGateway
    {
        $class = config('m09m10.billing.gateway');

        return $class && class_exists($class) ? app($class) : new NullPaymentGateway;
    }

    /** سداد تم خارج المنصة (تحويل بنكي…) ويسجّله صاحب تفويض مالي بمرجعه. */
    public function recordExternalPayment(User $actor, Invoice $invoice, string $reference, ?string $note = null): PaymentTransaction
    {
        if ($invoice->organization_id !== $actor->organization_id) {
            throw DomainRuleViolation::make('NOT_FOUND', ['invoice' => __('messages.subscription.invoice_foreign_error')], 404);
        }

        if (in_array($invoice->status, ['paid', 'canceled'], true)) {
            throw DomainRuleViolation::make('INVOICE_NOT_PAYABLE', ['invoice' => __('m09m10.invoices.errors.not_payable')]);
        }

        if (PaymentTransaction::where('provider', 'manual')->where('external_id', $reference)->exists()) {
            throw DomainRuleViolation::make('DUPLICATE_PAYMENT_REFERENCE', ['reference' => __('m09m10.payments.errors.duplicate_reference')]);
        }

        return DB::transaction(function () use ($actor, $invoice, $reference, $note) {
            $txn = PaymentTransaction::create([
                'organization_id' => $invoice->organization_id,
                'invoice_id' => $invoice->id,
                'provider' => 'manual',
                'external_id' => $reference,
                'status' => 'confirmed',
                'amount' => $invoice->amount,
                'currency' => $invoice->currency,
                'description' => $note ?: $invoice->description,
                'recorded_by' => $actor->id,
                'occurred_at' => now(),
                'confirmed_at' => now(),
            ]);

            $this->audit->log('billing.payment_recorded', 'M10', $txn->getMorphClass(), $txn->id, null,
                ['invoice' => $invoice->number, 'reference' => $reference, 'amount' => (float) $invoice->amount, 'status' => 'confirmed'],
                $actor->id, $actor->organization_id);

            $this->billing->markPaid($actor, $invoice);

            return $txn;
        });
    }

    /**
     * حدث من موفر الدفع (حدّ الـ webhook المستقبلي). متساوي الأثر: الحدث المكرر لا ينشئ معاملة ولا دفعة ثانية.
     *
     * @param  array{provider:string, external_id:string, status:string, amount:float|int|string, currency:string, invoice_id?:?int, description?:?string, failure_reason?:?string, retry_of_id?:?int, refund_of_id?:?int}  $event
     */
    public function recordProviderEvent(int $organizationId, array $event): PaymentTransaction
    {
        if (! in_array($event['status'], PaymentTransaction::STATUSES, true)) {
            throw DomainRuleViolation::make('INVALID_PAYMENT_STATUS', ['status' => __('m09m10.payments.errors.invalid_status')], 422);
        }

        return DB::transaction(function () use ($organizationId, $event) {
            $txn = PaymentTransaction::where('provider', $event['provider'])->where('external_id', $event['external_id'])->lockForUpdate()->first();

            if ($txn !== null && $txn->organization_id !== $organizationId) {
                throw DomainRuleViolation::make('NOT_FOUND', ['external_id' => __('m09m10.payments.errors.foreign')], 404);
            }

            if ($txn !== null && $txn->status === $event['status']) {
                return $txn; // إشعار مكرر — لا أثر.
            }

            // لا رجوع عن حالة نهائية إلا باسترداد مستقل (refund_of_id) — الحالة المؤكدة لا تُكتب فوقها.
            if ($txn !== null && in_array($txn->status, ['confirmed', 'failed', 'refunded'], true)) {
                throw DomainRuleViolation::make('PAYMENT_STATUS_FINAL', ['status' => __('m09m10.payments.errors.final')]);
            }

            $invoiceId = $event['invoice_id'] ?? null;
            if ($invoiceId !== null && ! Invoice::where('organization_id', $organizationId)->whereKey($invoiceId)->exists()) {
                throw DomainRuleViolation::make('NOT_FOUND', ['invoice_id' => __('messages.subscription.invoice_foreign_error')], 404);
            }

            $txn ??= new PaymentTransaction(['organization_id' => $organizationId, 'provider' => $event['provider'], 'external_id' => $event['external_id']]);
            $txn->fill([
                'invoice_id' => $invoiceId ?? $txn->invoice_id,
                'retry_of_id' => $event['retry_of_id'] ?? $txn->retry_of_id,
                'refund_of_id' => $event['refund_of_id'] ?? $txn->refund_of_id,
                'status' => $event['status'],
                'amount' => $event['amount'],
                'currency' => $event['currency'],
                'description' => $event['description'] ?? $txn->description,
                'failure_reason' => $event['failure_reason'] ?? null,
                'occurred_at' => $txn->occurred_at ?? now(),
                'confirmed_at' => $event['status'] === 'confirmed' ? now() : $txn->confirmed_at,
            ])->save();

            $this->audit->log('billing.provider_event', 'M10', $txn->getMorphClass(), $txn->id, null,
                ['provider' => $txn->provider, 'external_id' => $txn->external_id, 'status' => $txn->status],
                null, $organizationId);

            if ($txn->status === 'confirmed' && $txn->invoice && $txn->invoice->status !== 'paid') {
                $txn->invoice->update(['status' => 'paid', 'paid_at' => now()]);
                $this->audit->log('billing.invoice_paid_by_provider', 'M10', $txn->invoice->getMorphClass(), $txn->invoice->id,
                    ['status' => 'pending'], ['status' => 'paid', 'external_id' => $txn->external_id], null, $organizationId);
            }

            return $txn;
        });
    }

    /** إعادة محاولة معاملة فاشلة: محاولة جديدة بمعرف مستقل — تحتاج بوابة موصولة. */
    public function retry(User $actor, PaymentTransaction $failed): PaymentTransaction
    {
        if ($failed->organization_id !== $actor->organization_id) {
            throw DomainRuleViolation::make('NOT_FOUND', ['transaction' => __('m09m10.payments.errors.foreign')], 404);
        }

        if ($failed->status !== 'failed') {
            throw DomainRuleViolation::make('PAYMENT_NOT_FAILED', ['transaction' => __('m09m10.payments.errors.not_failed')]);
        }

        if ($failed->retries()->whereIn('status', ['pending', 'confirmed'])->exists()) {
            throw DomainRuleViolation::make('PAYMENT_RETRY_EXISTS', ['transaction' => __('m09m10.payments.errors.retry_exists')]);
        }

        $gateway = self::gateway();
        if ($failed->invoice === null) {
            throw DomainRuleViolation::make('INVOICE_NOT_PAYABLE', ['transaction' => __('m09m10.invoices.errors.not_payable')]);
        }

        $externalId = $gateway->startPayment($failed->invoice); // يرفض بسبب صريح إن لم تُوصل بوابة.

        $txn = PaymentTransaction::create([
            'organization_id' => $failed->organization_id,
            'invoice_id' => $failed->invoice_id,
            'retry_of_id' => $failed->id,
            'provider' => $gateway->name(),
            'external_id' => $externalId,
            'status' => 'pending',
            'amount' => $failed->amount,
            'currency' => $failed->currency,
            'description' => $failed->description,
            'recorded_by' => $actor->id,
            'occurred_at' => now(),
        ]);

        $this->audit->log('billing.payment_retried', 'M10', $txn->getMorphClass(), $txn->id,
            ['retry_of' => $failed->external_id], ['external_id' => $externalId, 'status' => 'pending'], $actor->id, $actor->organization_id);

        return $txn;
    }
}
