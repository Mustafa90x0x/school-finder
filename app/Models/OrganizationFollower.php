<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrganizationFollower extends Model
{
    protected $fillable = [
        'organization_id',
        'name',
        'contact',
        'source',
        'followed_at',
        'interest_stage',
        'branch_id',
    ];

    protected function casts(): array
    {
        return [
            'followed_at' => 'datetime',
        ];
    }

    public function moduleCode(): string
    {
        return 'M06';
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function getSourceLabelAttribute(): string
    {
        return __('messages.org.follower_sources.' . $this->source);
    }
}