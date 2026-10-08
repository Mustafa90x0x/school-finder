<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** M06 — بيانات الصفحة العامة للمؤسسة (1:1 مع organizations). */
class OrganizationPublicProfile extends Model
{
    protected $fillable = [
        'organization_id',
        'legal_name',
        'city',
        'display_languages',
        'social_links',
        'description_en',
        'about_en',
        'admission_policy',
        'review_returned_at',
        'review_returned_by',
        'review_return_reason',
    ];

    protected function casts(): array
    {
        return [
            'social_links' => 'array',
            'review_returned_at' => 'datetime',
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

    public function returnedBy()
    {
        return $this->belongsTo(User::class, 'review_returned_by');
    }

    public static function for(int $organizationId): self
    {
        return static::firstOrNew(['organization_id' => $organizationId], ['display_languages' => 'ar']);
    }

    public function showsEnglish(): bool
    {
        return $this->display_languages === 'ar_en';
    }
}
