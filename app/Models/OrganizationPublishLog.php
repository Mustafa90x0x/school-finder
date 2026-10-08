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
        'snapshot',
        'changes_summary',
        'source_rev',
    ];

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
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
        // M06 S07/S10: الإعادة للتعديل وسحب الطلب والاستعادة تسمياتها في lang/*/m06.php.
        $key = "m06.publish_actions.{$this->action}";

        return \Illuminate\Support\Facades\Lang::has($key) ? __($key) : __("messages.org.publish_actions.{$this->action}");
    }
}