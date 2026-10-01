<?php

namespace App\Http\Resources;

/**
 * سجل تدقيق (audit_logs).
 *
 * هذا هو التاريخ الوحيد للقرار وحجز المقعد والتسجيل: هي أعمدة
 * على applications تُكتب فوق بعضها، فلا يبقى منها سجل.
 */
class AuditLogResource extends Resource
{
    public function toArray($request): array
    {
        return [
            'id' => (int) $this->id,
            'action' => $this->action,
            'module' => $this->module,
            'entity_type' => $this->entity_type,
            'entity_id' => $this->entity_id,

            'old_values' => $this->old_values,
            'new_values' => $this->new_values,
            'ip' => $this->ip,
            'user_agent' => $this->user_agent,

            'user_id' => $this->user_id !== null ? (int) $this->user_id : null,
            'user' => Refs::user($this->whenLoaded('user')),

            'created_at' => $this->iso($this->created_at),
        ];
    }
}
