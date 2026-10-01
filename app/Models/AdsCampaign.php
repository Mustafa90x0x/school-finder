<?php

namespace App\Models;

use App\Services\CampaignService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdsCampaign extends Model
{
    protected $table = 'ads_campaigns';

    protected $fillable = [
        'organization_id',
        'name',
        'objective',
        'status',
        'target_grades',
        'target_branches',
        'channels',
        'budget',
        'currency',
        'start_at',
        'end_at',
        'goal_leads',
        'notes',
        'created_by',
        'launched_at',
        'ended_at',
        'sort',
    ];

    /** رمز الموديول في سجل التدقيق. */
    public function moduleCode(): string
    {
        return 'M07';
    }

    protected function casts(): array
    {
        return [
            'target_grades' => 'array',
            'target_branches' => 'array',
            'channels' => 'array',
            'budget' => 'decimal:2',
            'start_at' => 'date',
            'end_at' => 'date',
            'launched_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** العملاء المحتملون المنسوبون إلى الحملة (الإسناد اليدوي). */
    public function attributed(): HasMany
    {
        return $this->hasMany(Opportunity::class, 'campaign_id');
    }

    public function getStatusLabelAttribute(): string
    {
        return CampaignService::statusLabel($this->status);
    }

    public function getStatusColorAttribute(): string
    {
        return CampaignService::statusColor($this->status);
    }

    public function getObjectiveLabelAttribute(): string
    {
        return CampaignService::objectiveLabel($this->objective);
    }

    public function getObjectiveColorAttribute(): string
    {
        return CampaignService::objectiveColor($this->objective);
    }

    /** تسميات القنوات المختارة (لا تُعرض أي أرقام هنا). */
    public function getChannelsLabelsAttribute(): array
    {
        return collect($this->channels ?? [])
            ->map(fn ($ch) => CampaignService::channelLabel($ch))
            ->values()
            ->all();
    }
}