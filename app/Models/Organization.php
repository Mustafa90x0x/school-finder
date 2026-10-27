<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Organization extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'tagline',
        'logo_path',
        'description',
        'about',
        'license_no',
        'status',
        'timezone',
        'locale',
        'address',
        'website',
        'phone',
        'email',
        'accreditation',
        'founded_year',
        'is_published',
        'published_at',
        'published_rev',
        'review_requested_at',
        'review_requested_by',
        'settings',
    ];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'is_published' => 'boolean',
            'published_at' => 'datetime',
            'review_requested_at' => 'datetime',
            'founded_year' => 'integer',
        ];
    }

    public function moduleCode(): string
    {
        return 'M06';
    }

    public function branches()
    {
        return $this->hasMany(Branch::class);
    }

    public function publicProfile()
    {
        return $this->hasOne(OrganizationPublicProfile::class);
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function programs()
    {
        return $this->hasMany(OrganizationProgram::class);
    }

    public function facilities()
    {
        return $this->hasMany(OrganizationFacility::class);
    }

    public function media()
    {
        return $this->hasMany(OrganizationMedia::class);
    }

    public function reviews()
    {
        return $this->hasMany(OrganizationReview::class);
    }

    public function followers()
    {
        return $this->hasMany(OrganizationFollower::class);
    }

    public function publishLogs()
    {
        return $this->hasMany(OrganizationPublishLog::class);
    }
}
