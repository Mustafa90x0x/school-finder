<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Capacity extends Model
{
    protected $table = 'capacities';

    protected $fillable = [
        'organization_id',
        'branch_id',
        'academic_year_id',
        'grade',
        'stage',
        'approved',
        'continuing',
        'exception_note',
        'status',
        'availability',
    ];

    protected function casts(): array
    {
        return [
            'approved' => 'integer',
            'continuing' => 'integer',
        ];
    }

    /** قيم حالة التوفّر المنشورة (مجال مقفول §6.2). */
    public const AVAILABILITIES = ['available', 'limited', 'full', 'waitlist'];

    public function getAvailabilityLabelAttribute(): string
    {
        return $this->availability ? __('messages.finder.availability.' . $this->availability) : '';
    }

    public function moduleCode(): string
    {
        return 'M05';
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }
}