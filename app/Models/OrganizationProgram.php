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
        'curriculum',
        'languages',
        'admission_status',
        'online_application_enabled',
        'grades',
        'branch_ids',
        'description_en',
    ];

    protected function casts(): array
    {
        return [
            'grades' => 'array',
            'branch_ids' => 'array',
            'is_active' => 'boolean',
            'online_application_enabled' => 'boolean',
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