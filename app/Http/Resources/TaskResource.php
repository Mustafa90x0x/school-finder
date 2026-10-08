<?php

namespace App\Http\Resources;

use App\Services\TaskService;

/**
 * مهمة متابعة على فرصة (M02 Phase 2 — C-4).
 *
 * الدلو (overdue/today/this_week/later) مشتق لحظة الطلب من due_at — لا يُخزَّن.
 * allowed_actions من TaskService::allowedActions (القاعدة نفسها التي يطبقها الخادم).
 */
class TaskResource extends Resource
{
    public function toArray($request): array
    {
        return [
            'id' => (int) $this->id,
            'opportunity_id' => (int) $this->opportunity_id,
            'opportunity' => new OpportunityBriefResource($this->whenLoaded('opportunity')),
            'title' => $this->title,
            'notes' => $this->notes,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'due_at' => $this->iso($this->due_at),
            'bucket' => TaskService::bucket($this->resource),
            'result' => $this->result,
            'assigned_to' => $this->assigned_to !== null ? (int) $this->assigned_to : null,
            'assignee' => Refs::user($this->whenLoaded('assignee')),
            'created_by' => $this->created_by !== null ? (int) $this->created_by : null,
            'started_at' => $this->iso($this->started_at),
            'completed_at' => $this->iso($this->completed_at),
            'completed_by' => $this->completed_by !== null ? (int) $this->completed_by : null,
            'postponed_at' => $this->iso($this->postponed_at),
            'postpone_reason' => $this->postpone_reason,
            'postpone_count' => (int) $this->postpone_count,
            'cancelled_at' => $this->iso($this->cancelled_at),
            'cancel_reason' => $this->cancel_reason,
            'allowed_actions' => TaskService::allowedActions($this->resource),
            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
