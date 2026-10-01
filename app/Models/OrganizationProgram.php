<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrganizationProgram extends Model
{
    protected $fillable = [
        'organization_id',
        'name',
        'stage',
        'description',
        'is_active',
        'sort',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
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

    public function getStageLabelAttribute(): string
    {
        return __('messages.org.stages.' . $this->stage);
    }
}