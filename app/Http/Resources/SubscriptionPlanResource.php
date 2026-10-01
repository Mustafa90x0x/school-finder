<?php

namespace App\Http\Resources;

use App\Services\CurrencyService;

/**
 * خطة اشتراك (M10).
 */
class SubscriptionPlanResource extends Resource
{
    public function toArray($request): array
    {
        $currency = $this->currency ?? Refs::organizationCurrency($request);

        return [
            'id' => (int) $this->id,
            'name' => $this->name,
            'key' => $this->key,
            'description' => $this->description ?? null,

            'price_monthly' => $this->price_monthly !== null ? (float) $this->price_monthly : null,
            'price_annual' => $this->price_annual !== null ? (float) $this->price_annual : null,
            'currency' => $currency,
            'currency_symbol' => CurrencyService::symbol($currency),

            'max_users' => $this->max_users !== null ? (int) $this->max_users : null,
            'max_branches' => $this->max_branches !== null ? (int) $this->max_branches : null,
            'max_leads' => $this->max_leads !== null ? (int) $this->max_leads : null,
            'max_visits' => $this->max_visits !== null ? (int) $this->max_visits : null,
            'max_applications' => $this->max_applications !== null ? (int) $this->max_applications : null,
            'max_seats' => $this->max_seats !== null ? (int) $this->max_seats : null,
            'max_campaigns' => $this->max_campaigns !== null ? (int) $this->max_campaigns : null,
            'storage_mb' => $this->storage_mb,

            'is_active' => (bool) $this->is_active,
            'is_global' => (bool) $this->is_global,
            'is_current' => $this->when(isset($this->is_current), fn () => (bool) $this->is_current),

            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
