<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrganizationFacility extends Model
{
    protected $fillable = [
        'organization_id',
        'name',
        'type',
        'capacity',
        'status',
        'notes',
    ];

    public function moduleCode(): string
    {
        return 'M06';
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function getTypeLabelAttribute(): string
    {
        return __('messages.org.facility_types.' . $this->type);
    }

    public function getStatusLabelAttribute(): string
    {
        return __('messages.org.facility_statuses.' . $this->status . '.label');
    }

    public function getStatusColorAttribute(): string
    {
        return config("schoolfinder.org.facility_statuses.{$this->status}.color", 'gray');
    }
}