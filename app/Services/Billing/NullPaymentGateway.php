<?php

namespace App\Services\Billing;

use App\Exceptions\DomainRuleViolation;
use App\Models\Invoice;

/** لا موفر دفع موصول. كل محاولة تنفيذ تُرفض بسبب صريح بدل نجاح مصطنع. */
class NullPaymentGateway implements PaymentGateway
{
    public const CODE = 'PAYMENT_GATEWAY_NOT_CONNECTED';

    public function isConnected(): bool
    {
        return false;
    }

    public function name(): string
    {
        return 'none';
    }

    public function paymentMethodUpdateUrl(int $organizationId): ?string
    {
        return null;
    }

    public function startPayment(Invoice $invoice): string
    {
        throw DomainRuleViolation::make(self::CODE, ['payment' => __('m09m10.billing.gateway_not_connected')]);
    }
}
