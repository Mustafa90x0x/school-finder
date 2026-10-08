<?php

namespace App\Models;

use App\Services\VisitService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Visit extends Model
{
    protected $table = 'visits';

    protected $fillable = [
        'organization_id',
        'opportunity_id',
        'branch_id',
        'type',
        'scheduled_at',
        'duration_minutes',
        'location',
        'responsible_id',
        'status',
        'confirmed_at',
        'result',
        'cancel_reason',
        'notes',
        // M03 S02/S03 (0030): دورة حياة الموعد.
        'expected_attendees',
        'previous_scheduled_at',
        'rescheduled_count',
        'outcome_notes',
        'outcome_recorded_at',
        'outcome_recorded_by',
        'cancelled_at',
        'cancelled_by',
        'cancelled_by_party',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'duration_minutes' => 'integer',
            'expected_attendees' => 'integer',
            'previous_scheduled_at' => 'datetime',
            'rescheduled_count' => 'integer',
            'outcome_recorded_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** رمز الموديول في سجل التدقيق. */
    public function moduleCode(): string
    {
        return 'M03';
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id');
    }

    public function outcomeRecorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'outcome_recorded_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** رقم الموعد: V-سنة-00000 (معرّف أعمال مشتق من المعرّف، كرقم الفرصة L-…). */
    public function getReferenceAttribute(): string
    {
        return 'V-'.($this->created_at?->year ?? now()->year).'-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    /** موعد قائم = محجوز أو مؤكد (لم يُغلق بحضور/غياب/إلغاء). */
    public function isLive(): bool
    {
        return $this->status === 'scheduled';
    }

    public function getStatusLabelAttribute(): string
    {
        return VisitService::statusLabel($this->status);
    }

    public function getStatusColorAttribute(): string
    {
        return VisitService::statusColor($this->status);
    }

    /** حالة العرض: محجوزة · مؤكدة · تمت · لم يحضر · ملغاة. */
    public function getDisplayStatusAttribute(): string
    {
        return VisitService::displayStatus($this);
    }

    public function getDisplayStatusLabelAttribute(): string
    {
        return __('messages.visits.display.'.$this->display_status);
    }

    public function getDisplayColorAttribute(): string
    {
        return config('schoolfinder.visit.display_statuses.'.$this->display_status, 'gray');
    }

    public function getTypeLabelAttribute(): string
    {
        return __('messages.visits.types.'.($this->type ?: 'school_visit'));
    }

    public function getEndsAtAttribute(): ?\Illuminate\Support\Carbon
    {
        return $this->scheduled_at?->copy()->addMinutes(max(1, (int) $this->duration_minutes));
    }
}
