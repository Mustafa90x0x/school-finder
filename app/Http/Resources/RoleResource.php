<?php

namespace App\Http\Resources;

use App\Services\TeamService;

/**
 * دور (M09 role).
 */
class RoleResource extends Resource
{
    public function toArray($request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => $this->name,
            'key' => $this->key,
            'description' => $this->description ?? null,

            'is_system' => (bool) $this->is_system,
            'is_protected' => TeamService::isProtectedRole($this->resource),
            'organization_id' => $this->organization_id !== null ? (int) $this->organization_id : null,

            'permissions_count' => $this->whenCounted('permissions'),
            'assignments_count' => $this->whenCounted('assignments'),
            'permissions' => $this->whenLoaded('permissions', fn () => $this->permissions
                ->pluck('key')
                ->values()
                ->all()),

            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
