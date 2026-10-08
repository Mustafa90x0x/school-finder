<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrganizationMedia extends Model
{
    protected $fillable = [
        'organization_id',
        'title',
        'type',
        'url',
        'is_featured',
        'sort',
        'alt_text',
        'file_path',
        'mime',
        'size_kb',
    ];

    protected function casts(): array
    {
        return [
            'is_featured' => 'boolean',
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
        return __('messages.org.media_types.' . $this->type . '.label');
    }

    public function getTypeColorAttribute(): string
    {
        return config("schoolfinder.org.media_types.{$this->type}.color", 'gray');
    }
}