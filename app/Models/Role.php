<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    protected $fillable = [
        'organization_id',
        'name',
        'key',
        'description',
        'is_system',
    ];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
        ];
    }

    public function permissions()
    {
        return $this->belongsToMany(Permission::class, 'role_permission');
    }

    public function assignments()
    {
        return $this->hasMany(RoleUser::class);
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }
}