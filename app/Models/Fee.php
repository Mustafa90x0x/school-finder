<?php

namespace App\Models;

use App\Services\SeatService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Fee extends Model
{
    protected $table = 'fees';

    protected $fillable = [
        'organization_id',
        'branch_id',
        'academic_year_id',
        'name',
        'kind',
        'grade',
        'amount',
        'active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'active' => 'boolean',
        ];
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

    public function getKindLabelAttribute(): string
    {
        return SeatService::feeKindLabel($this->kind);
    }
}