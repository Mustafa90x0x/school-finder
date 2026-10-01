<?php

namespace App\Models;

use App\Services\CommsService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MessageTemplate extends Model
{
    protected $table = 'message_templates';

    protected $fillable = [
        'organization_id',
        'name',
        'scenario',
        'channel',
        'subject',
        'body',
        'is_active',
        'is_approved',
        'approved_by',
        'approved_at',
        'last_used_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_approved' => 'boolean',
            'approved_at' => 'datetime',
            'last_used_at' => 'datetime',
        ];
    }

    /** رمز الموديول في سجل التدقيق. */
    public function moduleCode(): string
    {
        return 'M12';
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function getScenarioLabelAttribute(): string
    {
        return CommsService::scenarioLabel($this->scenario);
    }

    public function getChannelLabelAttribute(): string
    {
        return CommsService::channelLabel($this->channel);
    }
}