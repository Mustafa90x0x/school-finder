<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrganizationPublishLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'organization_id',
        'action',
        'rev',
        'note',
        'created_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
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

    public function author()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getActionLabelAttribute(): string
    {
        return __("messages.org.publish_actions.{$this->action}");
    }
}