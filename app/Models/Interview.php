<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Interview extends Model
{
    protected $table = 'interviews';

    protected $fillable = [
        'organization_id',
        'application_id',
        'scheduled_at',
        'duration_minutes',
        'location',
        'interviewer_id',
        'result',
        'notes',
        // M04 (لوحة التصميم ص 18/21): سجلّ التقييم.
        'kind',
        'attended_at',
        'attendance_recorded_by',
        'outcome',
        'recommendation',
        'internal_note',
        'outcome_recorded_by',
        'outcome_recorded_at',
        'outcome_approved_by',
        'outcome_approved_at',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'duration_minutes' => 'integer',
            'attended_at' => 'datetime',
            'outcome_recorded_at' => 'datetime',
            'outcome_approved_at' => 'datetime',
        ];
    }

    /** رمز الموديول في سجل التدقيق. */
    public function moduleCode(): string
    {
        return 'M04';
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function outcomeRecorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'outcome_recorded_by');
    }

    public function outcomeApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'outcome_approved_by');
    }

    public function interviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'interviewer_id');
    }
}