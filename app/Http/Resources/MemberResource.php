<?php

namespace App\Http\Resources;

/**
 * عضو فريق (M09 member).
 *
 * لا يُعاد التجزئة ولا نطاق الفروع: نطاق الفروع التزامن حسّاس
 * ويُدار عبر scopes، أما هنا فهوية العرض فقط.
 */
class MemberResource extends Resource
{
    public function toArray($request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'locale' => $this->locale,
            'is_active' => (bool) $this->is_active,
            'is_super_admin' => $this->isSuperAdmin(),

            'email_verified_at' => $this->iso($this->email_verified_at),

            'roles' => $this->whenLoaded('roleAssignments', fn () => $this->roleAssignments
                ->load('role')
                ->map(fn ($assignment) => [
                    'assignment_id' => (int) $assignment->id,
                    'role_id' => (int) $assignment->role_id,
                    'role_key' => $assignment->role?->key,
                    'role_name' => $assignment->role?->name,
                    'is_system' => (bool) ($assignment->role?->is_system ?? false),
                    'branch_scope' => $assignment->branch_scope,
                    'covers_all_branches' => $assignment->branch_scope === null,
                ])
                ->values()
                ->all()),

            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
