<?php

namespace Tests\Feature\M07;

use App\Services\Ads\AdsPaymentGateway;

/**
 * أسعار الباقات قرار معلّق (SF_ADS_PRICE_*) ولا بوابة دفع متصلة افتراضاً؛ الاختبارات التي تتحقق من مسار
 * الدفع تضبط سعرين وبوابة وهمية متصلة صراحةً.
 */
trait ConfiguresAdsPayments
{
    protected function configureAdsPayments(bool $connected = true, array $prices = ['pro' => 5000, 'starter' => 1500]): ?FakeAdsGateway
    {
        foreach ($prices as $package => $price) {
            config()->set("schoolfinder.campaigns.packages.$package.price", $price);
        }
        if (! $connected) {
            return null;
        }
        $gateway = new FakeAdsGateway;
        $this->app->instance(AdsPaymentGateway::class, $gateway);

        return $gateway;
    }
}
