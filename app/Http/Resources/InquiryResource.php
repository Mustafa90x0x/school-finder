<?php

namespace App\Http\Resources;

/**
 * استفسار/رد (M02 — صف inquiry).
 *
 * ملاحظة نطاق: الاستفسار ليس عدّاداً للفرصة؛ OpportunityService عدّاد
 * منفصل (inquiries_count) ولا يُخلط. لذلك المورد هنا مستقل تماماً.
 */
class InquiryResource extends Resource
{
    public function toArray($request): array
    {
        return [
            'id' => (int) $this->id,
            'opportunity_id' => (int) $this->opportunity_id,

            // The owning lead, for the inquiries screen (M02) which lists
            // inquiries across all leads. The controller already eager-loads
            // `opportunity` there, so this costs no extra query; `whenLoaded`
            // keeps it null on the per-lead list, where the lead is already
            // known and the relation is deliberately not loaded.
            'opportunity' => new OpportunityBriefResource($this->whenLoaded('opportunity')),

            'channel' => $this->channel,
            'channel_label' => $this->channel_label,
            'direction' => $this->direction,
            'status' => $this->status,

            'content' => $this->content,

            'parent_id' => $this->parent_id !== null ? (int) $this->parent_id : null,
            'sent_by' => $this->sent_by !== null ? (int) $this->sent_by : null,
            'sender' => Refs::user($this->whenLoaded('sender')),
            'sent_at' => $this->iso($this->sent_at),
            'created_at' => $this->iso($this->created_at),
        ];
    }
}
