<?php

namespace App\Http\Resources;

/**
 * اشتراك المؤسسة الحالية (M10).
 */
class SubscriptionResource extends Resource
{
    public function toArray($request): array
    {
        return [
            'id' => (int) $this->id,
            'plan_id' => $this->plan_id !== null ? (int) $this->plan_id : null,

            // أعمدة الاشتراك هي started_at و renews_at و canceled_at.
            // النسخة السابقة كانت تعرض starts_at و ends_at، وهما
            // غير موجودتين، فكانتا ترجعان null دائماً — تاريخ بدء
            // وتجديد فاتحان على مصرف. والاشتراك لا يملك أصلاً
            // عمودَي amount و currency: المبلغ في الفاتورة.

            'status' => $this->status,
            'period' => $this->period,
            'auto_renew' => (bool) $this->auto_renew,
            'addon_seats' => (int) $this->addon_seats,

            'started_at' => $this->iso($this->started_at),
            'renews_at' => $this->iso($this->renews_at),
            'canceled_at' => $this->iso($this->canceled_at),

            'changed_by' => $this->changed_by !== null ? (int) $this->changed_by : null,

            'plan' => $this->whenLoaded('plan', fn () => [
                'id' => (int) $this->plan->id,
                'key' => $this->plan->key,
                'name' => $this->plan->name,
                'currency' => $this->plan->currency,
                'is_global' => (bool) $this->plan->is_global,
            ]),

            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
