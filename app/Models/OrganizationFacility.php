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
        'kind',
        'branch_ids',
        'status_note',
        'sort',
    ];

    protected function casts(): array
    {
        return [
            'branch_ids' => 'array',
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

    public function getTypeLabelAttribute(): string
    {
        return __('messages.org.facility_types.' . $this->type);
    }

    public function getStatusLabelAttribute(): string
    {
        // M06 S05: حالات الإتاحة الجديدة (unavailable) وتسمياتها في lang/*/m06.php.
        $key = 'm06.facility_statuses.' . $this->status;

        return \Illuminate\Support\Facades\Lang::has($key) ? __($key) : __('messages.org.facility_statuses.' . $this->status . '.label');
    }

    public function getStatusColorAttribute(): string
    {
        return config("schoolfinder.org.facility_statuses.{$this->status}.color", 'gray');
    }
}