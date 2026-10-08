<?php

namespace Tests\Feature\M07;

use App\Models\PaymentMethod;
use App\Services\Ads\AdsPaymentFailed;
use App\Services\Ads\AdsPaymentGateway;

/** بوابة دفع وهمية للاختبار فقط: متصلة، وتسجل كل خصم (أو ترفض إن طُلب). */
class FakeAdsGateway implements AdsPaymentGateway
{
    public array $charges = [];

    public function __construct(public bool $fail = false) {}

    public function isConnected(): bool
    {
        return true;
    }

    public function name(): ?string
    {
        return 'fake';
    }

    public function charge(PaymentMethod $method, float $amount, string $currency, string $description): string
    {
        if ($this->fail) {
            throw new AdsPaymentFailed('declined');
        }
        $this->charges[] = compact('amount', 'currency', 'description') + ['method' => $method->id];

        return 'fake-'.count($this->charges);
    }
}
