<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * تشغيل واحد لـ«فحص ما قبل التشغيل» — البنود كما وُجدت لحظتها، والإقرار إن حصل.
 */
class ReadinessPreflightRun extends Model
{
    protected $fillable = [
        'organization_id',
        'run_by',
        'ran_at',
        'blockers',
        'warnings',
        'passes',
        'scope',
        'findings',
        'acknowledged_by',
        'acknowledged_at',
    ];

    protected function casts(): array
    {
        return [
            'ran_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'scope' => 'array',
            'findings' => 'array',
            'blockers' => 'integer',
            'warnings' => 'integer',
            'passes' => 'integer',
        ];
    }

    /** رمز الموديول في سجل التدقيق. */
    public function moduleCode(): string
    {
        return 'M11';
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function runner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'run_by');
    }

    public function acknowledger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }
}
