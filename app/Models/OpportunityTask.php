<?php

namespace App\Models;

use App\Services\TaskService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * مهمة متابعة على فرصة (C-4). الحالة: open · in_progress · done · cancelled.
 * دلو الاستحقاق مشتق (TaskService::bucket) ولا يُخزَّن.
 */
class OpportunityTask extends Model
{
    protected $fillable = [
        'organization_id',
        'opportunity_id',
        'title',
        'notes',
        'due_at',
        'status',
        'result',
        'assigned_to',
        'created_by',
        'started_at',
        'completed_at',
        'completed_by',
        'cancelled_at',
        'cancel_reason',
        'postponed_at',
        'postpone_reason',
        'postpone_count',
    ];

    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'postponed_at' => 'datetime',
            'postpone_count' => 'integer',
        ];
    }

    public function moduleCode(): string
    {
        return 'M02';
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isActive(): bool
    {
        return TaskService::isActiveStatus((string) $this->status);
    }

    public function getStatusLabelAttribute(): string
    {
        return __('m02.task.statuses.'.$this->status);
    }

    public function getStatusColorAttribute(): string
    {
        return (string) config('schoolfinder.tasks.statuses.'.$this->status.'.color', 'gray');
    }

    public function getBucketAttribute(): ?string
    {
        return TaskService::bucket($this);
    }
}
