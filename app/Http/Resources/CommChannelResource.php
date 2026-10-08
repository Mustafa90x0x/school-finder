<?php

namespace App\Http\Resources;

use App\Services\CommsService;

/**
 * قناة تواصل (M12 channel — صف comms_channels).
 */
class CommChannelResource extends Resource
{
    public function toArray($request): array
    {
        $key = (string) $this->key;

        return [
            'id' => (int) $this->id,
            'key' => $key,
            'label' => CommsService::channelLabel($key),
            'color' => CommsService::channelColor($key),
            'name' => $this->name,
            // القناة مهيّأة بالفعل: لها صف، فبلا معرّف لا مسار تبديل.
            'is_configured' => true,
            'is_enabled' => (bool) $this->is_enabled,
            'is_required' => (bool) $this->is_required,
            'adapter' => $this->adapter ?? null,
            // المرسل المعتمد (رقم/عنوان الإرسال) — عمود مضاف في 0017.
            'sender' => $this->sender ?? null,
            'notes' => $this->notes ?? null,
            'configured_at' => $this->iso($this->configured_at),
            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
