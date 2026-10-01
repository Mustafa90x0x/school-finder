<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrganizationSetting extends Model
{
    protected $fillable = [
        'organization_id',
        'group',
        'key',
        'value',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'json',
            'is_default' => 'boolean',
        ];
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }
}