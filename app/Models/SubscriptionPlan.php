<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubscriptionPlan extends Model
{
    protected $fillable = [
        'organization_id',
        'name',
        'key',
        'description',
        'price_monthly',
        'price_annual',
        'currency',
        'is_global',
        'is_active',
        'max_users',
        'max_branches',
        'max_leads',
        'max_visits',
        'max_applications',
        'max_seats',
        'max_campaigns',
        'storage_mb',
        'features',
        'sort',
    ];

    protected function casts(): array
    {
        return [
            'price_monthly' => 'decimal:2',
            'price_annual' => 'decimal:2',
            'is_global' => 'boolean',
            'is_active' => 'boolean',
            'features' => 'array',
        ];
    }

    /**
     * اسم العرض بالعربية: الخطط العامة تُسمّى من fx-admin.plans حسب مفتاحها (أسماؤها المخزنة تمزج الإنجليزية)،
     * وغيرها يُعرض باسمه المخزن. لا يغيّر حقل name نفسه (عقد الواجهة البرمجية).
     */
    public function getDisplayNameAttribute(): string
    {
        $key = 'fx-admin.plans.'.$this->key;

        return ($this->is_global && $this->key && \Illuminate\Support\Facades\Lang::has($key)) ? (string) __($key) : (string) $this->name;
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class);
    }
}