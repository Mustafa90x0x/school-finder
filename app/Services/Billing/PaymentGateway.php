<?php

namespace App\Services\Billing;

/**
 * حدّ بوابة الدفع الخارجية — M10 S05 (ص 61).
 *
 * المعالجة الفعلية للدفع خارج اللوحة: «لا تُحفظ بيانات البطاقة في هذه اللوحة … التحديث يتم عند موفر الدفع».
 * أي تنفيذ حقيقي (موفر بعينه) يطبّق هذه الواجهة ويُسجَّل في config('m09m10.billing.gateway').
 * إلى أن يُوصل موفر: NullPaymentGateway — الأزرار معطّلة بسببها، ولا نجاح يُصطنع.
 */
interface PaymentGateway
{
    public function isConnected(): bool;

    /** اسم الموفر كما يظهر في المعاملات (provider). */
    public function name(): string;

    /** رابط صفحة تحديث وسيلة الدفع عند الموفر، أو null. */
    public function paymentMethodUpdateUrl(int $organizationId): ?string;

    /**
     * بدء محاولة دفع لفاتورة؛ يعيد المعرف الخارجي للمحاولة (الحالة تصل لاحقاً من المصدر عبر recordProviderEvent).
     */
    public function startPayment(\App\Models\Invoice $invoice): string;
}
