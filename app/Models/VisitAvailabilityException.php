<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M03 S04 — فترة مستثناة: يوم كامل (بلا ساعات) أو فترة داخل اليوم، بسبب مكتوب. */
class VisitAvailabilityException extends Model
{
    protected $fillable = ['organization_id', 'branch_id', 'date', 'starts_at', 'ends_at', 'reason', 'created_by'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function moduleCode(): string
    {
        return 'M03';
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function isFullDay(): bool
    {
        return $this->starts_at === null || $this->ends_at === null;
    }
}
