<?php

namespace App\Services\Ads;

use App\Models\PaymentMethod;

/**
 * حدّ بوابة الدفع لباقات الإعلانات (M07). البوابة خدمة خارجية تحتاج بيانات اعتماد؛
 * التطبيق لا يدّعي خصماً ناجحاً بلا بوابة متصلة. التطبيق الافتراضي NotConnectedAdsPaymentGateway.
 */
interface AdsPaymentGateway
{
    /** هل البوابة مهيأة بمفاتيحها وقابلة للخصم الآن؟ */
    public function isConnected(): bool;

    /** اسم البوابة للعرض (أو null إن لم تُهيأ). */
    public function name(): ?string;

    /**
     * خصم مبلغ من وسيلة دفع محفوظة. يعيد مرجع العملية عند النجاح.
     *
     * @throws AdsPaymentFailed عند رفض البوابة أو تعذّر الاتصال
     */
    public function charge(PaymentMethod $method, float $amount, string $currency, string $description): string;
}
