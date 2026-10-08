<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** طلب تغيير خطة — M10 S03. يبقى معلقاً حتى يقرّه صاحب تفويض مالي (m10.record). */
class SubscriptionChangeRequest extends Model
{
    public const STATUSES = ['pending', 'applied', 'rejected', 'canceled'];

    protected $fillable = [
        'organization_id',
        'from_plan_id',
        'to_plan_id',
        'period',
        'status',
        'note',
        'decision_reason',
        'requested_by',
        'decided_by',
        'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime',
        ];
    }

    public function fromPlan()
    {
        return $this->belongsTo(SubscriptionPlan::class, 'from_plan_id');
    }

    public function toPlan()
    {
        return $this->belongsTo(SubscriptionPlan::class, 'to_plan_id');
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
