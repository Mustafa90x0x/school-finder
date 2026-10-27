<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Branch extends Model
{
    protected $fillable = [
        'organization_id',
        'name',
        'code',
        'phone',
        'email',
        'address',
        'is_active',
        'sort',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function publicProfile()
    {
        return $this->hasOne(BranchPublicProfile::class);
    }
}
