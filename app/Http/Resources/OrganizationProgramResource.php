<?php

namespace App\Http\Resources;

/**
 * برنامج تعليمي (M06).
 */
class OrganizationProgramResource extends Resource
{
    public function toArray($request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => $this->name,
            'stage' => $this->stage,
            'description' => $this->description ?? null,
            'is_active' => (bool) $this->is_active,
            'sort' => (int) $this->sort,
            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
