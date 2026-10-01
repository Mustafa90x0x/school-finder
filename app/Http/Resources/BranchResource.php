<?php

namespace App\Http\Resources;

/**
 * فرع (M06 branch).
 */
class BranchResource extends Resource
{
    public function toArray($request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'phone' => $this->phone ?? null,
            'email' => $this->email ?? null,
            'address' => $this->address ?? null,
            'is_active' => (bool) $this->is_active,
            'sort' => (int) $this->sort,
            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
