<?php

namespace App\Http\Resources;

use App\Services\CommsService;

/**
 * سجل تسليم رسالة (M12 delivery).
 *
 * هذا سجل محاولة إرسال، لا رصيد عند المزوّد — لا مقارنة ولا تسوية.
 */
class DeliveryLogResource extends Resource
{
    public function toArray($request): array
    {
        return [
            'id' => (int) $this->id,
            'template_id' => $this->template_id !== null ? (int) $this->template_id : null,
            'channel' => $this->channel,
            'channel_label' => CommsService::channelLabel((string) $this->channel),
            'status' => $this->status,
            'status_label' => CommsService::deliveryStatusLabel((string) $this->status),
            'is_terminal' => CommsService::deliveryStatusIsTerminal((string) $this->status),

            'opportunity_id' => $this->opportunity_id !== null ? (int) $this->opportunity_id : null,
            'application_id' => $this->application_id !== null ? (int) $this->application_id : null,

            'recipient' => $this->recipient ?? null,
            'error' => $this->error ?? null,
            'sent_at' => $this->iso($this->sent_at),
            'delivered_at' => $this->iso($this->delivered_at),
            'read_at' => $this->iso($this->read_at),
            'direction' => $this->direction,
            // M12 سجل التسليم (0120): المنفّذ، طريق الإرسال (manual = مسجَّل يدويًا بلا موفر)، سبب الفشل، المحاولات.
            'sent_by' => $this->sent_by !== null ? (int) $this->sent_by : null,
            'transport' => $this->transport ?? null,
            'failure_reason' => $this->failure_reason ?? null,
            'attempts' => (int) ($this->attempts ?? 1),

            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
