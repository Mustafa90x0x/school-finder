<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** M06 S03 — الصفحة العامة لفرع (الفرع التشغيلي نفسه في branches). */
class BranchPublicProfile extends Model
{
    protected $fillable = [
        'organization_id',
        'branch_id',
        'public_description',
        'public_description_en',
        'reception_hours',
        'cover_media_id',
    ];

    public function moduleCode(): string
    {
        return 'M06';
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function cover()
    {
        return $this->belongsTo(OrganizationMedia::class, 'cover_media_id');
    }
}
