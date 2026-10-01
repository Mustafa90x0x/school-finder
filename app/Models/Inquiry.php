<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Inquiry extends Model
{
    protected $fillable = [
        'organization_id',
        'opportunity_id',
        'channel',
        'direction',
        'status',
        'content',
        'sent_by',
        'sent_at',
        'parent_id',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
        ];
    }

    /** رمز الموديول في سجل التدقيق (سجل واحد بين M02 و M12). */
    public function moduleCode(): string
    {
        return 'M02';
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function getChannelLabelAttribute(): string
    {
        return __('messages.leads.channels.' . $this->channel);
    }

    public function getStatusLabelAttribute(): string
    {
        return __('messages.leads.inquiry_statuses.' . $this->status);
    }
}