<?php

namespace App\Http\Resources;

/**
 * تعيين دور مع نطاق فروع (M09 scope — صف role_user).
 *
 * branch_scope = null يعني «كل فروع المؤسسة» وهي دلالة حاسمة:
 * العميل يجب أن يميّزها عن قائمة فارغة.
 */
class ScopeAssignmentResource extends Resource
{
    public function toArray($request): array
    {
        return [
            'id' => (int) $this->id,
            'user_id' => (int) $this->user_id,
            'role_id' => (int) $this->role_id,

            'user' => $this->whenLoaded('user', fn () => [
                'id' => (int) $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
                'is_active' => (bool) $this->user->is_active,
            ]),
            'role' => $this->whenLoaded('role', fn () => [
                'id' => (int) $this->role->id,
                'key' => $this->role->key,
                'name' => $this->role->name,
                'is_system' => (bool) $this->role->is_system,
            ]),

            'branch_scope' => $this->branch_scope,
            'covers_all_branches' => $this->branch_scope === null,
            'branch_count' => $this->branch_scope === null ? null : count((array) $this->branch_scope),

            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
