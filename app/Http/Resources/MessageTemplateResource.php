<?php

namespace App\Http\Resources;

use App\Services\CommsService;

/**
 * قالب رسالة (M12 template).
 */
class MessageTemplateResource extends Resource
{
    public function toArray($request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => $this->name,
            'scenario' => $this->scenario,
            'scenario_label' => CommsService::scenarioLabel((string) $this->scenario),
            'channel' => $this->channel,
            'channel_label' => CommsService::channelLabel((string) $this->channel),
            'subject' => $this->subject ?? null,
            'body' => $this->body,
            'is_active' => (bool) $this->is_active,
            'is_approved' => (bool) $this->is_approved,
            'approved_by' => $this->approved_by !== null ? (int) $this->approved_by : null,
            'approved_at' => $this->iso($this->approved_at),
            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
