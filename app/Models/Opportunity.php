<?php

namespace App\Models;

use App\Services\OpportunityService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Opportunity extends Model
{
    protected $fillable = [
        'organization_id',
        'branch_id',
        'academic_year_id',
        'campaign_id',
        'status',
        'grade',
        'first_name',
        'last_name',
        'english_name',
        'birth_date',
        'phone',
        'email',
        'guardian_name',
        'guardian_relation',
        'source',
        'notes',
        'assigned_to',
        'created_by',
        'updated_by',
        'last_activity_at',
        'next_follow_up_at',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'last_activity_at' => 'datetime',
            'next_follow_up_at' => 'datetime',
        ];
    }

    /** رمز الموديول في سجل التدقيق. */
    public function moduleCode(): string
    {
        return 'M02';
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

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(AdsCampaign::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function inquiries(): HasMany
    {
        return $this->hasMany(Inquiry::class)->orderBy('sent_at')->orderBy('id');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class)->orderByDesc('academic_year_id');
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class)->orderBy('scheduled_at')->orderBy('id');
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name . ' ' . $this->last_name);
    }

    public function getStageLabelAttribute(): string
    {
        return OpportunityService::stageLabel($this->status);
    }

    public function getStageColorAttribute(): string
    {
        return OpportunityService::stageColor($this->status);
    }

    /**
     * نطاق سجلات الفرص ضمن فروع المستخدم (الصلاحية 2: السجل والحقل).
     */
    public function scopeForUser(Builder $query, $user): Builder
    {
        if ($user === null) {
            return $query->whereRaw('1 = 0');
        }

        if (\App\Services\PermissionScopeService::coversAllBranches($user, $user->organization_id)) {
            return $query;
        }

        $branches = \App\Services\PermissionScopeService::branchScope($user, $user->organization_id);

        return $branches
            ? $query->whereIn('branch_id', $branches)
            : $query->whereRaw('1 = 0');
    }
}