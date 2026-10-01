<?php

namespace App\Http\Resources;

/**
 * وسيلة دفع (M10).
 *
 * لا بيانات بطاقة: النمذجة تحتفظ بـ masked فقط (آخر أربعة أرقام).
 * لا يضاف أي رقم كامل في الـ API.
 */
class PaymentMethodResource extends Resource
{
    public function toArray($request): array
    {
        return [
            'id' => (int) $this->id,
            'provider' => $this->provider,
            'currency' => $this->currency ?? Refs::organizationCurrency($request),
            'label' => $this->label ?? null,
            'holder_name' => $this->holder_name ?? null,
            'masked' => $this->masked ?? null,
            'is_default' => (bool) $this->is_default,
            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
