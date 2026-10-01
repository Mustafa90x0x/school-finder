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
            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
