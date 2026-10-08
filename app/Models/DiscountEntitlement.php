<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** استحقاق خصم مرتبط بطلب: pending_proof · applied · not_eligible. */
class DiscountEntitlement extends Model
{
    protected $table = 'discount_entitlements';

    protected $fillable = [
        'organization_id', 'branch_id', 'discount_rule_id', 'application_id', 'fee_schedule_id',
        'status', 'result_code', 'result_note', 'decided_at', 'decided_by', 'created_by',
    ];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function moduleCode(): string
    {
        return 'M05';
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(DiscountRule::class, 'discount_rule_id');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function feeSchedule(): BelongsTo
    {
        return $this->belongsTo(FeeSchedule::class);
    }
}
