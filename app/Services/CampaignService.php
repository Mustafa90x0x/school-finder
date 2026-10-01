<?php

namespace App\Services;

use App\Exceptions\DomainRuleViolation;
use App\Exceptions\ErrorCode;
use App\Models\AdsCampaign;
use App\Models\Branch;
use App\Models\Opportunity;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * الإعلانات الذكية M07 — الحملات، الإنشاء بخطوات، ملف الحملة،
 * وإسناد العملاء المحتملين إلى الحملات.
 * قواعد المرجع: أرقام الحملات لا تُعرض إلا بنموذج إسناد؛ ما لم يُنسب
 * يبقى «غير منسوب» ولا يُوزَّع تلقائياً على الحملات؛ دورة الحياة:
 * مسودة → نشطة ⇄ متوقفة → منتهية → أرشيفية.
 */
class CampaignService
{
    public function __construct(private AuditLogService $audit) {}

    /* ------------------------------------------------------------------ */
    /* الإعدادات */
    /* ------------------------------------------------------------------ */

    public static function objectives(): array
    {
        return config('schoolfinder.campaigns.objectives', []);
    }

    public static function channels(): array
    {
        return config('schoolfinder.campaigns.channels', []);
    }

    public static function statuses(): array
    {
        return config('schoolfinder.campaigns.statuses', []);
    }

    public static function currencies(): array
    {
        return config('schoolfinder.campaigns.currencies', []);
    }

    public static function terminals(): array
    {
        return config('schoolfinder.campaigns.terminals', ['ended', 'archived']);
    }

    public static function targetGrades(): array
    {
        return config('schoolfinder.campaigns.target_grades', config('schoolfinder.org.target_grades', []));
    }

    public static function unattributedLabel(): string
    {
        return (string) config('schoolfinder.attribution.unattributed_label', 'غير منسوب');
    }

    public static function wizardSteps(): array
    {
        return ['basics', 'audience', 'channels', 'review'];
    }

    public static function statusLabel(string $status): string
    {
        return __('messages.campaigns.statuses.'.$status);
    }

    public static function statusColor(string $status): string
    {
        return (string) data_get(
            self::statuses()[$status] ?? [],
            'color',
            'gray'
        );
    }

    public static function objectiveLabel(string $objective): string
    {
        return __('messages.campaigns.objectives.'.$objective);
    }

    public static function objectiveColor(string $objective): string
    {
        return (string) data_get(
            self::objectives()[$objective] ?? [],
            'color',
            'gray'
        );
    }

    public static function channelLabel(string $channel): string
    {
        return __('messages.campaigns.channels.'.$channel);
    }

    public static function channelColor(string $channel): string
    {
        return (string) data_get(
            self::channels()[$channel] ?? [],
            'color',
            'gray'
        );
    }

    /* ------------------------------------------------------------------ */
    /* الإنشاء الخطوة بخطوة */
    /* ------------------------------------------------------------------ */

    /** يحفظ خطوة من خطوات الإنشاء ويعيد الحملة (يُنشئ مسودة في الخطوة الأولى). */
    public function saveStep(User $user, ?AdsCampaign $campaign, int $step, array $data): AdsCampaign
    {
        $this->assertStep($step);

        return match ($step) {
            1 => $this->saveBasics($user, $campaign, $data),
            2 => $this->saveAudience($user, $campaign, $data),
            3 => $this->saveChannels($user, $campaign, $data),
            4 => $this->review($user, $campaign, $data),
        };
    }

    private function saveBasics(User $user, ?AdsCampaign $campaign, array $data): AdsCampaign
    {
        $orgId = $user->organization_id;

        $campaign = $campaign ?? new AdsCampaign(['organization_id' => $orgId]);

        $campaign->fill([
            'organization_id' => $orgId,
            'name' => $data['name'],
            'objective' => $data['objective'],
            'notes' => $data['notes'] ?? null,
            'created_by' => $campaign->exists ? $campaign->created_by : $user->id,
            'status' => $campaign->status ?: 'draft',
        ]);
        $campaign->save();

        if ($campaign->wasRecentlyCreated) {
            $this->audit->log(
                'campaign.created',
                'M07',
                $campaign->getMorphClass(),
                $campaign->id,
                null,
                ['name' => $campaign->name, 'objective' => $campaign->objective],
                $user->id,
                $orgId,
            );
        }

        return $campaign->fresh();
    }

    private function saveAudience(User $user, ?AdsCampaign $campaign, array $data): AdsCampaign
    {
        $this->guardOwned($user, $campaign);

        $grades = array_values(array_intersect($data['target_grades'] ?? [], self::targetGrades()));

        $branches = $data['target_branches'] ?? [];
        $validBranches = Branch::where('organization_id', $user->organization_id)
            ->whereIn('id', $branches)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $campaign->update([
            'target_grades' => $grades,
            'target_branches' => $validBranches,
        ]);

        return $campaign->fresh();
    }

    private function saveChannels(User $user, ?AdsCampaign $campaign, array $data): AdsCampaign
    {
        $this->guardOwned($user, $campaign);

        $campaign->update([
            'channels' => array_values(array_intersect($data['channels'] ?? [], array_keys(self::channels()))),
            'budget' => isset($data['budget']) && $data['budget'] !== null ? round((float) $data['budget'], 2) : null,
            'currency' => in_array($data['currency'] ?? 'SAR', self::currencies(), true) ? $data['currency'] : 'SAR',
            'start_at' => $data['start_at'] ?? null,
            'end_at' => $data['end_at'] ?? null,
            'goal_leads' => isset($data['goal_leads']) && $data['goal_leads'] !== '' ? (int) $data['goal_leads'] : null,
        ]);

        return $campaign->fresh();
    }

    private function review(User $user, ?AdsCampaign $campaign, array $data): AdsCampaign
    {
        $this->guardOwned($user, $campaign);

        if (($data['commit'] ?? null) === 'launch') {
            return $this->launch($user, $campaign);
        }

        return $campaign->fresh();
    }

    /** الخطوات المكتملة قبل الإطلاق. */
    public function missingForLaunch(AdsCampaign $campaign): array
    {
        $missing = [];

        if (blank($campaign->name) || blank($campaign->objective)) {
            $missing['basics'] = __('messages.campaigns.step_basics');
        }
        if (blank($campaign->target_grades) || blank($campaign->target_branches)) {
            $missing['audience'] = __('messages.campaigns.step_audience');
        }
        if (blank($campaign->channels)) {
            $missing['channels'] = __('messages.campaigns.step_channels');
        }

        return $missing;
    }

    /* ------------------------------------------------------------------ */
    /* دورة الحياة */
    /* ------------------------------------------------------------------ */

    public function launch(User $user, AdsCampaign $campaign): AdsCampaign
    {
        $this->guardOwned($user, $campaign);

        if ($campaign->status !== 'draft') {
            $this->throwStatus();
        }

        $missing = $this->missingForLaunch($campaign);
        if ($missing !== []) {
            // 409 لا 422: الطلب صحيح الصياغة، لكن الحملة ناقصة
            // خطوات ولا يمكن إطلاقها. الكود كان معرّفاً في
            // ErrorCode منذ البداية ولم يُرمى قط، فكان كل انتقال
            // غير قانوني يصل العميل invalid_field بـ 422 — أي
            // «صحّح حقلاً» وحقلٌ لا يوجد.
            throw DomainRuleViolation::make(
                ErrorCode::CAMPAIGN_LAUNCH_INCOMPLETE,
                ['launch' => __('messages.campaigns.launch_incomplete').' — '.implode('، ', array_values($missing))],
            );
        }

        return $this->transition($user, $campaign, 'active', 'campaign.launched', ['draft' => 'active']);
    }

    public function pause(User $user, AdsCampaign $campaign): AdsCampaign
    {
        return $this->transition($user, $campaign, 'paused', 'campaign.paused', ['active' => 'paused']);
    }

    public function resume(User $user, AdsCampaign $campaign): AdsCampaign
    {
        return $this->transition($user, $campaign, 'active', 'campaign.resumed', ['paused' => 'active']);
    }

    public function end(User $user, AdsCampaign $campaign): AdsCampaign
    {
        $this->guardOwned($user, $campaign);

        if (! in_array($campaign->status, ['active', 'paused'], true)) {
            $this->throwStatus();
        }

        $old = $campaign->status;
        $campaign->update(['status' => 'ended', 'ended_at' => now()]);

        $this->audit->log(
            'campaign.ended',
            'M07',
            $campaign->getMorphClass(),
            $campaign->id,
            ['status' => $old],
            ['status' => 'ended'],
            $user->id,
            $user->organization_id,
        );

        return $campaign->fresh();
    }

    public function archive(User $user, AdsCampaign $campaign): AdsCampaign
    {
        $this->guardOwned($user, $campaign);

        if ($campaign->status !== 'ended') {
            $this->throwStatus();
        }

        $campaign->update(['status' => 'archived']);

        $this->audit->log(
            'campaign.archived',
            'M07',
            $campaign->getMorphClass(),
            $campaign->id,
            ['status' => 'ended'],
            ['status' => 'archived'],
            $user->id,
            $user->organization_id,
        );

        return $campaign->fresh();
    }

    public function deleteDraft(User $user, AdsCampaign $campaign): void
    {
        $this->guardOwned($user, $campaign);

        if ($campaign->status !== 'draft') {
            $this->throwStatus();
        }

        $id = $campaign->id;
        $name = $campaign->name;
        $campaign->delete();

        $this->audit->log(
            'campaign.deleted',
            'M07',
            $campaign->getMorphClass(),
            $id,
            null,
            ['name' => $name],
            $user->id,
            $user->organization_id,
        );
    }

    private function transition(User $user, AdsCampaign $campaign, string $to, string $audit, array $allowed): AdsCampaign
    {
        $this->guardOwned($user, $campaign);

        if (! isset($allowed[$campaign->status]) || $allowed[$campaign->status] !== $to) {
            $this->throwStatus();
        }

        $old = $campaign->status;
        $payload = ['status' => $to];
        if ($audit === 'campaign.launched') {
            $payload['launched_at'] = now();
        }
        $campaign->update($payload);

        $this->audit->log(
            $audit,
            'M07',
            $campaign->getMorphClass(),
            $campaign->id,
            ['status' => $old],
            ['status' => $to],
            $user->id,
            $user->organization_id,
        );

        return $campaign->fresh();
    }

    /* ------------------------------------------------------------------ */
    /* إعدادات ملف الحملة */
    /* ------------------------------------------------------------------ */

    public function updateSettings(User $user, AdsCampaign $campaign, array $data): AdsCampaign
    {
        $this->guardOwned($user, $campaign);

        $old = $campaign->only(['name', 'objective', 'notes', 'budget', 'currency', 'start_at', 'end_at', 'goal_leads']);

        $campaign->update([
            'name' => $data['name'],
            'objective' => $data['objective'],
            'notes' => $data['notes'] ?? null,
            'budget' => isset($data['budget']) && $data['budget'] !== null ? round((float) $data['budget'], 2) : null,
            'currency' => in_array($data['currency'] ?? 'SAR', self::currencies(), true) ? $data['currency'] : 'SAR',
            'start_at' => $data['start_at'] ?? null,
            'end_at' => $data['end_at'] ?? null,
            'goal_leads' => isset($data['goal_leads']) && $data['goal_leads'] !== '' ? (int) $data['goal_leads'] : null,
        ]);

        $changed = collect($old)
            ->filter(fn ($value, $key) => $campaign->{$key} != ($value == '' ? null : $value))
            ->put('name', $campaign->name)
            ->all();

        $this->audit->log(
            'campaign.settings_updated',
            'M07',
            $campaign->getMorphClass(),
            $campaign->id,
            $old,
            $changed,
            $user->id,
            $user->organization_id,
        );

        return $campaign->fresh();
    }

    /* ------------------------------------------------------------------ */
    /* الإسناد */
    /* ------------------------------------------------------------------ */

    /** إسناد يدوي — لا يُوزَّع غير المنسوب تلقائياً على الحملات. */
    public function attribute(User $user, AdsCampaign $campaign, array $opportunityIds): int
    {
        $this->guardOwned($user, $campaign);

        // حملة منتهية أو مؤرشفة حالة نهائية: لا تستقبل إسناداً جديداً، وإلا
        // تستمر أرقامها في التضخّم بلا حدّ. الفصل (unattribute) يبقى مسموحاً
        // حتى يمكن تنظيف سجلها التاريخي.
        if (in_array($campaign->status, self::terminals(), true)) {
            throw DomainRuleViolation::make(
                ErrorCode::INVALID_CAMPAIGN_TRANSITION,
                ['attribute' => __('messages.campaigns.attribute_terminal')],
            );
        }

        $targets = $this->orgOpportunities($user, $opportunityIds);

        if ($targets->isEmpty()) {
            throw ValidationException::withMessages([
                'attribute' => __('messages.campaigns.attribute_empty'),
            ]);
        }

        $now = now();
        $reassignedFrom = [];
        $changed = 0;

        foreach ($targets as $opportunity) {
            $previous = $opportunity->campaign_id;

            if ($previous !== null && $previous !== $campaign->id) {
                $reassignedFrom[(int) $opportunity->id] = (int) $previous;
            }

            if ($previous !== $campaign->id) {
                $changed++;
            }

            $opportunity->update([
                'campaign_id' => $campaign->id,
                'updated_by' => $user->id,
                'last_activity_at' => $now,
            ]);
        }

        $this->audit->log(
            'campaign.attributed',
            'M07',
            $campaign->getMorphClass(),
            $campaign->id,
            null,
            [
                'count' => $changed,
                'opportunity_ids' => $targets->pluck('id')->all(),
                // النقل من حملة أخرى مسموح لكنه غير معلن في الـUI، فتسجَّل
                // حملته السابقة مفتاحاً حتى يبقى أثر النقل قابلاً للتتبع.
                'reassigned_from' => $reassignedFrom,
            ],
            $user->id,
            $user->organization_id,
        );

        return $changed;
    }

    public function unattribute(User $user, AdsCampaign $campaign, array $opportunityIds): int
    {
        $this->guardOwned($user, $campaign);

        $targets = Opportunity::where('organization_id', $user->organization_id)
            ->where('campaign_id', $campaign->id)
            ->whereIn('id', $opportunityIds)
            ->get();

        if ($targets->isEmpty()) {
            throw ValidationException::withMessages([
                'attribute' => __('messages.campaigns.unattribute_empty'),
            ]);
        }

        $now = now();
        foreach ($targets as $opportunity) {
            $opportunity->update([
                'campaign_id' => null,
                'updated_by' => $user->id,
                'last_activity_at' => $now,
            ]);
        }

        $this->audit->log(
            'campaign.unattributed',
            'M07',
            $campaign->getMorphClass(),
            $campaign->id,
            null,
            ['count' => $targets->count(), 'opportunity_ids' => $targets->pluck('id')->all()],
            $user->id,
            $user->organization_id,
        );

        return $targets->count();
    }

    private function orgOpportunities(User $user, array $opportunityIds): Collection
    {
        return Opportunity::where('organization_id', $user->organization_id)
            ->whereIn('id', collect($opportunityIds)->filter(fn ($id) => is_numeric($id))->all())
            ->get();
    }

    /* ------------------------------------------------------------------ */
    /* مؤشرات الأداء */
    /* ------------------------------------------------------------------ */

    public function kpis(AdsCampaign $campaign): array
    {
        $attributed = $campaign->attributed()->get();

        $applied = $attributed->whereIn('status', ['applied', 'decision', 'enrolled'])->count();
        $enrolled = $attributed->where('status', 'enrolled')->count();
        $rejected = $attributed->where('status', 'rejected')->count();

        return [
            'leads' => $attributed->count(),
            'applied' => $applied,
            'enrolled' => $enrolled,
            'rejected' => $rejected,
            'conversion_rate' => $attributed->isEmpty()
                ? null
                : (int) round(($applied / $attributed->count()) * 100),
            'stages' => $attributed->groupBy('status')->map->count()->sortKeys()->all(),
        ];
    }

    /** ملخص قائمة الحملات (مجموع نطاق المؤسسة أو الفلتر الحالي). */
    public function indexTotals(int $orgId, ?string $statusFilter): array
    {
        $query = AdsCampaign::where('organization_id', $orgId);

        if ($statusFilter && array_key_exists($statusFilter, self::statuses())) {
            $query->where('status', $statusFilter);
        }

        $campaigns = $query->get(['id', 'status', 'goal_leads', 'budget']);

        $attributedLeads = Opportunity::where('organization_id', $orgId)
            ->whereNotNull('campaign_id')
            ->when($statusFilter && array_key_exists($statusFilter, self::statuses()), function ($q) use ($campaigns) {
                $q->whereIn('campaign_id', $campaigns->pluck('id'));
            })
            ->count();

        $totalGoal = $campaigns->whereNotIn('status', self::terminals())->sum('goal_leads');

        return [
            'total' => $campaigns->count(),
            'active' => $campaigns->where('status', 'active')->count(),
            'paused' => $campaigns->where('status', 'paused')->count(),
            'draft' => $campaigns->where('status', 'draft')->count(),
            'ended' => $campaigns->where('status', 'ended')->count(),
            'archived' => $campaigns->where('status', 'archived')->count(),
            'attributed' => $attributedLeads,
            'goal' => (int) $totalGoal,
        ];
    }

    /* ------------------------------------------------------------------ */
    /* أدوات مساعدة */
    /* ------------------------------------------------------------------ */

    private function assertStep(int $step): void
    {
        if (! in_array($step, [1, 2, 3, 4], true)) {
            throw ValidationException::withMessages([
                'step' => __('messages.campaigns.step_invalid'),
            ]);
        }
    }

    private function guardOwned(User $user, ?AdsCampaign $campaign): void
    {
        if ($campaign === null || $campaign->organization_id !== $user->organization_id) {
            // 404 لا 403: السجل عابرٌ للمستأجر، وإعلان وجوده
            // تسريب. المتحكمات تردّ 404 قبل الوصول إلى هنا أيضاً،
            // فهذه طبقة ثانية لا بديلة عن الأولى.
            throw DomainRuleViolation::make(
                ErrorCode::CROSS_TENANT,
                ['record' => __('messages.comms.out_of_scope')],
                404,
            );
        }
    }

    private function throwStatus(): void
    {
        // 409: الانتقال مرفوض لأن الحالة الحالية لا تسمح به، لا
        // لأن الحقل خطأ. رمي ValidationException هنا كان يجعل
        // المعالج يشتقّ الكود من نص عربي فيسقط إلى invalid_field.
        throw DomainRuleViolation::make(
            ErrorCode::INVALID_CAMPAIGN_TRANSITION,
            ['status' => __('messages.campaigns.status_transition')],
        );
    }
}
