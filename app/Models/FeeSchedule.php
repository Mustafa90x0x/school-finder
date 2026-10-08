<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** إصدار دليل الرسوم (M05 S03): draft · approved · superseded، والنشر علامة مستقلة. */
class FeeSchedule extends Model
{
    protected $table = 'fee_schedules';

    protected $fillable = [
        'organization_id', 'academic_year_id', 'version', 'status', 'effective_from',
        'approved_at', 'approved_by', 'published_at', 'published_by',
        'copied_from_id', 'lock_version', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'approved_at' => 'datetime',
            'published_at' => 'datetime',
            'version' => 'integer',
            'lock_version' => 'integer',
        ];
    }

    public function moduleCode(): string
    {
        return 'M05';
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(FeeScheduleItem::class)->orderBy('sort')->orderBy('id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }
}
