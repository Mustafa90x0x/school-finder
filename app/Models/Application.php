<?php

namespace App\Models;

use App\Services\ApplicationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Application extends Model
{
    protected $table = 'applications';

    protected $fillable = [
        'organization_id',
        'opportunity_id',
        'academic_year_id',
        'branch_id',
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
        'decision_type',
        'decided_at',
        'decided_by',
        'seat_hold_until',
        'registration_number',
        'registered_at',
        'hold_expired_at',
        'notes',
        'assigned_to',
        'last_activity_at',
        // M04 (لوحة التصميم ص 19/23): تتبّع حجز المقعد.
        'hold_started_at',
        'hold_released_at',
        'hold_release_reason',
        'hold_extended_at',
        'hold_extension_reason',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'decided_at' => 'datetime',
            'seat_hold_until' => 'datetime',
            'registered_at' => 'datetime',
            'hold_expired_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'hold_started_at' => 'datetime',
            'hold_released_at' => 'datetime',
            'hold_extended_at' => 'datetime',
        ];
    }

    /** رمز الموديول في سجل التدقيق. */
    public function moduleCode(): string
    {
        return 'M04';
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function decisionMaker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ApplicationDocument::class)->orderBy('required', 'desc')->orderBy('key');
    }

    public function interviews(): HasMany
    {
        return $this->hasMany(Interview::class)->orderBy('scheduled_at')->orderBy('id');
    }

    /** إصدارات القرار (الأحدث أولاً). */
    public function decisions(): HasMany
    {
        return $this->hasMany(ApplicationDecision::class)->orderByDesc('version');
    }

    public function completionRequests(): HasMany
    {
        return $this->hasMany(ApplicationCompletionRequest::class)->orderByDesc('requested_at')->orderByDesc('id');
    }

    public function exceptionRecords(): HasMany
    {
        return $this->hasMany(ApplicationExceptionRecord::class)->orderByDesc('recorded_at')->orderByDesc('id');
    }

    /** رقم الطلب للعرض: A-سنة الإنشاء-المعرّف. */
    public function getReferenceAttribute(): string
    {
        return 'A-'.($this->created_at?->year ?? now()->year).'-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name . ' ' . $this->last_name);
    }

    public function getStatusLabelAttribute(): string
    {
        return ApplicationService::statusLabel($this->status);
    }

    public function getStatusColorAttribute(): string
    {
        return ApplicationService::statusColor($this->status);
    }

    /**
     * نطاق سجلات الطلبات ضمن فروع المستخدم (الصلاحية 2: السجل والحقل).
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