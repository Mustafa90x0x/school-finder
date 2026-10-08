<?php

namespace App\Services\Ads;

use App\Models\PaymentMethod;

/**
 * لا بوابة دفع متصلة (الافتراض). isConnected() = false، وأي محاولة خصم تُرفض صراحة؛
 * المعالج يُصدر حينها فاتورة غير مدفوعة تُعلَّم مدفوعة من «الاشتراك والفوترة» عند التحصيل.
 */
class NotConnectedAdsPaymentGateway implements AdsPaymentGateway
{
    public function isConnected(): bool
    {
        return false;
    }

    public function name(): ?string
    {
        return null;
    }

    public function charge(PaymentMethod $method, float $amount, string $currency, string $description): string
    {
        throw new AdsPaymentFailed(__('m07.payment.not_connected'));
    }

    /** البوابة المهيأة في الحاوية، أو «غير متصلة». */
    public static function resolve(): AdsPaymentGateway
    {
        return app()->bound(AdsPaymentGateway::class) ? app(AdsPaymentGateway::class) : new self;
    }
}
