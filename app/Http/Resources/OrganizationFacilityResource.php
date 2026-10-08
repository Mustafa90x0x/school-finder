<?php

namespace App\Http\Resources;

use App\Services\OrgService;

/**
 * مرفق (M06 facility).
 */
class OrganizationFacilityResource extends Resource
{
    public function toArray($request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => $this->name,
            'type' => $this->type,
            'type_label' => OrgService::facilityTypes()[$this->type] ?? $this->type,
            'capacity' => $this->capacity !== null ? (int) $this->capacity : null,
            'status' => $this->status,
            'status_label' => OrgService::facilityStatuses()[$this->status] ?? $this->status,
            'is_active' => $this->status === 'active',
            'notes' => $this->notes ?? null,
            // M06 S05: نوع العنصر ونطاق الإتاحة بالفروع وشرط الإتاحة.
            'kind' => $this->kind ?? 'facility',
            'branch_ids' => array_map('intval', (array) ($this->branch_ids ?? [])),
            'status_note' => $this->status_note ?? null,
            'sort' => (int) ($this->sort ?? 0),
            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
