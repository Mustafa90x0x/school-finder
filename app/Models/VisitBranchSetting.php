<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M03 S04 — إعدادات الحجز للفرع: السعة المتزامنة وإيقاف الحجز. */
class VisitBranchSetting extends Model
{
    protected $fillable = ['organization_id', 'branch_id', 'concurrent_capacity', 'booking_paused_at', 'booking_paused_by'];

    protected function casts(): array
    {
        return [
            'concurrent_capacity' => 'integer',
            'booking_paused_at' => 'datetime',
        ];
    }

    public function moduleCode(): string
    {
        return 'M03';
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function isPaused(): bool
    {
        return $this->booking_paused_at !== null;
    }
}
