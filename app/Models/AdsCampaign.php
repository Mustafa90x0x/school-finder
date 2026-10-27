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
        'campaign_type',
        'outcome',
        'branch_id',
        'academic_year_id',
        'governorate',
        'area',
        'neighborhoods',
        'stages',
        'curricula',
        'headline',
        'body',
        'cta',
        'image_path',
        'landing_url',
        'package',
        'payment_method_id',
        'paid_amount',
        'paid_at',
        'paid_by',
        'invoice_id',
        'payment_requested_at',
        'payment_requested_by',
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
        'version',
        'copied_from_id',
        'pending_package',
        'pending_invoice_id',
        'package_changed_at',
        'package_changed_by',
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
            'neighborhoods' => 'array',
            'stages' => 'array',
            'curricula' => 'array',
            'channels' => 'array',
            'budget' => 'decimal:2',
            'start_at' => 'date',
            'end_at' => 'date',
            'launched_at' => 'datetime',
            'paid_at' => 'datetime',
            'payment_requested_at' => 'datetime',
            'paid_amount' => 'decimal:2',
            'ended_at' => 'datetime',
            'package_changed_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** إصدارات الحملة بعد الإطلاق (M07 S03). */
    public function versions(): HasMany
    {
        return $this->hasMany(AdsCampaignVersion::class, 'campaign_id');
    }

    /** نسخ المحتوى الإبداعي (أ، ب، …). */
    public function creatives(): HasMany
    {
        return $this->hasMany(AdsCampaignCreative::class, 'campaign_id');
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