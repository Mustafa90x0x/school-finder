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
        // C-1 (Phase 2) — تُكتب من OpportunityService وحده.
        'crm_stage',
        'outcome',
        'close_reason',
        'closed_at',
        'closed_by',
        'status_before_close',
        'ready_at',
        'ready_by',
        // m01m02 — ملف العميل · نظرة عامة (لوحة التصميم ص 7).
        'preferred_language',
        'interests',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'last_activity_at' => 'datetime',
            'next_follow_up_at' => 'datetime',
            'closed_at' => 'datetime',
            'ready_at' => 'datetime',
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

    /** مهام المتابعة (C-4) — الأقرب استحقاقاً أولاً. */
    public function tasks(): HasMany
    {
        return $this->hasMany(OpportunityTask::class)->orderBy('due_at')->orderBy('id');
    }

    /** الملاحظات الداخلية المؤرَّخة — الأحدث أولاً. */
    public function internalNotes(): HasMany
    {
        return $this->hasMany(OpportunityNote::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    /** المكالمات المسجَّلة — الأحدث أولاً (m01m02). */
    public function calls(): HasMany
    {
        return $this->hasMany(OpportunityCall::class)->orderByDesc('called_at')->orderByDesc('id');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function isClosed(): bool
    {
        return $this->outcome === 'closed';
    }

    public function getCrmStageLabelAttribute(): string
    {
        return OpportunityService::crmStageLabel((string) $this->crm_stage);
    }

    public function getCrmStageColorAttribute(): string
    {
        return OpportunityService::crmStageColor((string) $this->crm_stage);
    }

    /** نص سبب الإغلاق للعرض — علامة الترحيل القديمة تُشرح ولا تُعرض كأنها سبب مكتوب. */
    public function getCloseReasonLabelAttribute(): ?string
    {
        if ($this->close_reason === null) {
            return null;
        }

        return $this->close_reason === OpportunityService::LEGACY_CLOSE_REASON
            ? __('m02.outcome.legacy_reason')
            : $this->close_reason;
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name . ' ' . $this->last_name);
    }

    /** رقم الفرصة للعرض: L-سنة الإنشاء-المعرّف (لا يُخزَّن؛ مشتق من المعرّف). */
    public function getReferenceAttribute(): string
    {
        return 'L-'.($this->created_at?->year ?? now()->year).'-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    /** الاسم المعروض لصاحب الفرصة: ولي الأمر إن سُجّل، وإلا اسم الطفل. */
    public function getContactNameAttribute(): string
    {
        return filled($this->guardian_name) ? (string) $this->guardian_name : $this->full_name;
    }

    /** «ولي أمر» أو «ولية أمر» حسب صلة القرابة. */
    public function getGuardianRoleLabelAttribute(): string
    {
        return in_array($this->guardian_relation, config('schoolfinder.opportunity.female_relations', []), true)
            ? __('messages.leads.guardian_female')
            : __('messages.leads.guardian_male');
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