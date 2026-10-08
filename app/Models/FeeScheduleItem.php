<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** بند في إصدار الرسوم. amount = null حين يختلف المبلغ حسب الفرع والصف. */
class FeeScheduleItem extends Model
{
    protected $table = 'fee_schedule_items';

    protected $fillable = [
        'fee_schedule_id', 'organization_id', 'name', 'amount', 'periodicity', 'mandatory',
        'effective_from', 'scope', 'scope_note', 'collect_online', 'sort',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'mandatory' => 'boolean',
            'collect_online' => 'boolean',
            'effective_from' => 'date',
        ];
    }

    public function moduleCode(): string
    {
        return 'M05';
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(FeeSchedule::class, 'fee_schedule_id');
    }

    public function amounts(): HasMany
    {
        return $this->hasMany(FeeScheduleAmount::class);
    }

    public function variesByGrade(): bool
    {
        return $this->scope === 'per_branch_grade';
    }
}
