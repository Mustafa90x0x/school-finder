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
        'scheduled_at',
        'duration_minutes',
        'location',
        'responsible_id',
        'status',
        'result',
        'cancel_reason',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'duration_minutes' => 'integer',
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

    public function getStatusLabelAttribute(): string
    {
        return VisitService::statusLabel($this->status);
    }

    public function getStatusColorAttribute(): string
    {
        return VisitService::statusColor($this->status);
    }
}