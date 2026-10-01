<?php

namespace App\Http\Resources;

/**
 * متابع ملف المؤسسة (M06 follower).
 */
class OrganizationFollowerResource extends Resource
{
    public function toArray($request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => $this->name,
            'contact' => $this->contact,
            'source' => $this->source,
            'followed_at' => $this->iso($this->followed_at),
            'created_at' => $this->iso($this->created_at),
        ];
    }
}
