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

            /*
             * Phase 2 (C-3) — مضاف: حالة المعالجة على الاستفسار الجذر وحده (null على رسائل المحادثة).
             * `status` أعلاه يبقى حالة التسليم. الانتظار مشتق من آخر رسالة ولا يُخزَّن.
             */
            'is_thread' => $this->resource->isThread(),
            'processing_status' => $this->processing_status,
            'processing_status_label' => $this->processing_status ? $this->processing_status_label : null,
            'topic' => $this->topic,
            'assigned_to' => $this->assigned_to !== null ? (int) $this->assigned_to : null,
            'waiting' => $this->when($this->resource->isThread(), fn () => \App\Services\InquiryService::waiting($this->resource)['waiting']),
            'delivery_failed' => $this->when($this->resource->isThread(), fn () => \App\Services\InquiryService::waiting($this->resource)['delivery_failed']),
            'actions' => $this->when($this->resource->isThread(), fn () => \App\Services\InquiryService::actionStates($this->resource, $request->user())),
            /*
             * تطبيق الهاتف (مضاف): المسؤول عن المحادثة، وآخر رسالة فيها (المعاينة في القائمة)،
             * ووقت آخر رسالة واردة — نافذة الرد الحر (واتساب) تُحسب منه.
             */
            'assignee' => Refs::user($this->whenLoaded('assignee')),
            'last_message' => $this->when(
                $this->resource->isThread() && $this->resource->relationLoaded('messages'),
                fn () => $this->lastMessage(),
            ),
            'last_inbound_at' => $this->when(
                $this->resource->isThread() && $this->resource->relationLoaded('messages'),
                fn () => $this->iso(
                    \App\Services\InquiryService::threadMessages($this->resource)
                        ->filter(fn ($m) => $m->direction === 'in')
                        ->map(fn ($m) => $m->sent_at ?? $m->created_at)
                        ->filter()
                        ->max()
                ),
            ),
            'reply_window_hours' => $this->when($this->resource->isThread(), fn () => (int) config('schoolfinder.comms.reply_window_hours', 24)),
            'sent_by' => $this->sent_by !== null ? (int) $this->sent_by : null,
            'sender' => Refs::user($this->whenLoaded('sender')),
            'sent_at' => $this->iso($this->sent_at),
            'created_at' => $this->iso($this->created_at),
        ];
    }

    /** آخر رسالة في المحادثة (الجذر أو أحد أبنائه) بشكل مختصر. */
    private function lastMessage(): ?array
    {
        $last = \App\Services\InquiryService::threadMessages($this->resource)->last();

        if ($last === null) {
            return null;
        }

        return [
            'id' => (int) $last->id,
            'direction' => $last->direction,
            'channel' => $last->channel,
            'status' => $last->status,
            'content' => $last->content,
            'sent_by' => $last->sent_by !== null ? (int) $last->sent_by : null,
            'at' => $this->iso($last->sent_at ?? $last->created_at),
        ];
    }
}
