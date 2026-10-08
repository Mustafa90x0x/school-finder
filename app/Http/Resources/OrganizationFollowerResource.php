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
            // M06 S09: إشارات الاهتمام التي شاركها المتابع.
            'interest_stage' => $this->interest_stage ?? null,
            'branch_id' => $this->branch_id !== null ? (int) $this->branch_id : null,
            'created_at' => $this->iso($this->created_at),
        ];
    }
}
