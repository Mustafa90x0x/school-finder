<?php

namespace App\Http\Resources;

use App\Services\CurrencyService;

/**
 * فاتورة اشتراك (M10).
 */
class InvoiceResource extends Resource
{
    public function toArray($request): array
    {
        // الفاتورة تحمل عملتها. النسخة السابقة كانت تستبدلها
        // بعملة إعدادات المؤسسة، فتصير فاتورة صادرة عن خطة
        // بالدولار معروضة بالريال وبمبلغ صحيح. المبلغ والعملة
        // وحدة واحدة: يقرأهما العميل معاً.
        $currency = $this->currency ?: Refs::organizationCurrency($request);

        return [
            'id' => (int) $this->id,
            'number' => $this->number,
            'subscription_id' => $this->subscription_id !== null ? (int) $this->subscription_id : null,
            'description' => $this->description ?? null,
            'amount' => (float) $this->amount,
            'currency' => $currency,
            'currency_symbol' => CurrencyService::symbol($currency),
            'status' => $this->status,
            'issued_at' => $this->iso($this->issued_at),
            'due_at' => $this->iso($this->due_at),
            'paid_at' => $this->iso($this->paid_at),
            'created_at' => $this->iso($this->created_at),
        ];
    }
}
