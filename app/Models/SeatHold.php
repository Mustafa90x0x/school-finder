<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * حجز مقعد (M05 S02) — كيان مستقل عن القرار والتسجيل.
 * الحالات: active · converted · expired · released.
 */
class SeatHold extends Model
{
    protected $table = 'seat_holds';

    protected $fillable = [
        'organization_id', 'branch_id', 'academic_year_id', 'application_id', 'grade', 'number',
        'status', 'starts_at', 'ends_at', 'original_ends_at',
        'extension_count', 'extended_at', 'extended_by', 'extension_reason',
        'released_at', 'released_by', 'release_reason',
        'converted_at', 'registration_number', 'expired_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'original_ends_at' => 'datetime',
            'extended_at' => 'datetime',
            'released_at' => 'datetime',
            'converted_at' => 'datetime',
            'expired_at' => 'datetime',
            'extension_count' => 'integer',
        ];
    }

    public function moduleCode(): string
    {
        return 'M05';
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function extender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'extended_by');
    }

    public function releaser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }
}
