<?php

namespace App\Http\Resources;

use App\Services\CurrencyService;
use App\Services\SeatService;

/**
 * رسم دراسي (M05).
 */
class FeeResource extends Resource
{
    public function toArray($request): array
    {
        $currency = Refs::organizationCurrency($request);

        return [
            'id' => (int) $this->id,

            'branch_id' => $this->branch_id !== null ? (int) $this->branch_id : null,
            'branch' => Refs::branch($this->whenLoaded('branch')),
            'academic_year_id' => $this->academic_year_id !== null ? (int) $this->academic_year_id : null,
            'academic_year' => Refs::academicYear($this->whenLoaded('academicYear')),

            'name' => $this->name,
            'kind' => $this->kind,
            'kind_label' => SeatService::feeKindLabel($this->kind),
            'grade' => $this->grade,

            'amount' => (float) $this->amount,
            'currency' => $currency,
            'currency_symbol' => CurrencyService::symbol($currency),
            'currency_name' => CurrencyService::name($currency),

            'is_active' => (bool) $this->active,
            'notes' => $this->notes,

            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
