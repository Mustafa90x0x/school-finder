<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Subscription extends Model
{
    protected $fillable = [
        'organization_id',
        'plan_id',
        'status',
        'period',
        'auto_renew',
        'addon_seats',
        'started_at',
        'renews_at',
        'canceled_at',
        'changed_by',
    ];

    protected function casts(): array
    {
        return [
            'auto_renew' => 'boolean',
            'started_at' => 'datetime',
            'renews_at' => 'datetime',
            'canceled_at' => 'datetime',
        ];
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function plan()
    {
        return $this->belongsTo(SubscriptionPlan::class);
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    public function isActive(): bool
    {
        return in_array($this->status, ['trialing', 'active'], true)
            && ($this->renews_at === null || $this->renews_at->isFuture());
    }
}