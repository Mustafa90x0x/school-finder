<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** قاعدة خصم أو منحة (M05 S04): draft · approved · superseded. */
class DiscountRule extends Model
{
    protected $table = 'discount_rules';

    protected $fillable = [
        'organization_id', 'academic_year_id', 'branch_id', 'stage', 'name', 'kind', 'value',
        'eligibility', 'eligibility_text', 'eligibility_deadline', 'eligibility_min_children',
        'usage_limit', 'usage_limit_count', 'status', 'version', 'supersedes_id',
        'approved_at', 'approved_by', 'lock_version', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'eligibility_deadline' => 'date',
            'eligibility_min_children' => 'integer',
            'usage_limit_count' => 'integer',
            'approved_at' => 'datetime',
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

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function entitlements(): HasMany
    {
        return $this->hasMany(DiscountEntitlement::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
