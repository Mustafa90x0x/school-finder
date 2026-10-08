<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\BranchPublicProfile;
use App\Models\Organization;
use App\Models\OrganizationCredential;
use App\Models\OrganizationFacility;
use App\Models\OrganizationFollower;
use App\Models\OrganizationMedia;
use App\Models\OrganizationProgram;
use App\Models\OrganizationPublicProfile;
use App\Models\OrganizationPublishLog;
use App\Models\OrganizationReview;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * M06 — قراءات ملف المؤسسة (لوحة التصميم ص 28–37): اكتمال الملف الموزون، حالة النشر،
 * بطاقات الفروع، إحصاءات البرامج، ملخص المراجعات، إشارات المتابعين المجمعة.
 * لا كتابة هنا؛ الكتابة في OrgProfileService / OrgVersionService.
 */
class OrgInsightService
{
    public function __construct(private OrgService $org, private OrgDraftService $drafts)
    {
    }

    /* ------------------------------------------------------------------ */
    /* نطاق الفروع                                                         */
    /* ------------------------------------------------------------------ */

    /** معرّفات الفروع ضمن نطاق المستخدم (null = كل فروع المؤسسة). [] يعني لا فرع — لا «الكل». */
    public static function scopeIds(User $user): ?array
    {
        if (PermissionScopeService::coversAllBranches($user, $user->organization_id)) {
            return null;
        }

        return array_values(array_map('intval', PermissionScopeService::branchScope($user, $user->organization_id) ?? []));
    }

    public static function inScope(User $user, int $branchId): bool
    {
        $ids = self::scopeIds($user);

        return $ids === null || in_array($branchId, $ids, true);
    }

    /* ------------------------------------------------------------------ */
    /* اكتمال الملف (S01)                                                   */
    /* ------------------------------------------------------------------ */

    /**
     * قواعد معلنة وموزونة: كل عنصر {key,label,sub,required,done,weight,tab,available}.
     * الإلزامي هو ما يمنع النشر في OrgService::completeness (+ قواعد الفروع إن ضُبطت إلزامية).
     */
    public function completenessItems(Organization $org): Collection
    {
        $weights = config('m06.completeness.weights', ['required' => 3, 'optional' => 1]);
        $profile = OrganizationPublicProfile::for($org->id);
        $items = collect();

        $push = function (string $key, string $label, bool $required, bool $done, string $tab, ?string $sub = null, bool $available = true) use ($items, $weights) {
            $items->push([
                'key' => $key,
                'label' => $label,
                'sub' => $sub ?? __($required ? 'm06.overview.required_sub' : 'm06.overview.optional_sub'),
                'required' => $required,
                'done' => $done,
                'weight' => $available ? (int) ($weights[$required ? 'required' : 'optional'] ?? 1) : 0,
                'tab' => $tab,
                'available' => $available,
            ]);
        };

        foreach (config('schoolfinder.org.publish.required_fields', []) as $field) {
            $push('field.'.$field, OrgDraftService::fieldLabel($field), true, ! blank($org->{$field}), 'basic');
        }

        $activeBranches = Branch::where('organization_id', $org->id)->where('is_active', true)->orderBy('sort')->orderBy('id')->get();
        $push('branch', __('messages.org.required_active_branch'), true, $activeBranches->isNotEmpty(), 'branches');
        $push('program', __('messages.org.required_active_program'), true,
            OrganizationProgram::where('organization_id', $org->id)->where('is_active', true)->exists(), 'programs');

        $profiles = BranchPublicProfile::whereIn('branch_id', $activeBranches->pluck('id'))->get()->keyBy('branch_id');
        $descRequired = config('m06.completeness.branch_description') === 'required';
        $coverRequired = config('m06.completeness.branch_cover') === 'required';
        foreach ($activeBranches as $branch) {
            $bp = $profiles->get($branch->id);
            $push('branch_description.'.$branch->id, __('m06.overview.branch_description', ['name' => self::branchLabel($branch->name)]), $descRequired,
                ! blank($bp?->public_description), 'branches');
            $push('branch_cover.'.$branch->id, __('m06.overview.branch_cover', ['name' => self::branchLabel($branch->name)]), $coverRequired,
                $bp?->cover_media_id !== null, 'branches');
        }

        if ($profile->showsEnglish()) {
            $push('description_en', __('m06.overview.org_english'), false, ! blank($profile->description_en), 'basic');
        }

        $activePrograms = OrganizationProgram::where('organization_id', $org->id)->where('is_active', true)->get();
        if ($activePrograms->isNotEmpty()) {
            $push('programs_en', __('m06.overview.programs_english'), false,
                $activePrograms->every(fn ($p) => ! blank($p->description_en)), 'programs');
        }

        $media = OrganizationMedia::where('organization_id', $org->id)->get();
        if ($media->isNotEmpty()) {
            $push('media_alt', __('m06.overview.media_alt'), false, $media->every(fn ($m) => ! blank($m->alt_text)), 'media');
        }

        $tour = (bool) config('m06.virtual_tour_supported', false);
        $push('virtual_tour', __('m06.overview.virtual_tour'), false, false, 'facilities',
            $tour ? null : __('m06.overview.virtual_tour_sub'), $tour);

        return $items;
    }

    /** النسبة الموزونة؛ لا تبلغ 100 ما دام عنصر إلزامي ناقصاً. */
    public function score(Collection $items): int
    {
        $total = $items->sum('weight');
        if ($total === 0) {
            return 0;
        }

        $percent = (int) floor($items->where('done', true)->sum('weight') / $total * 100);

        return $items->contains(fn ($i) => $i['required'] && ! $i['done']) ? min($percent, 99) : $percent;
    }

    /* ------------------------------------------------------------------ */
    /* حالة النشر (S07)                                                      */
    /* ------------------------------------------------------------------ */

    /**
     * draft · ready · review · published · needs_fix · unpublished.
     */
    public function publishState(Organization $org, ?Collection $changes = null, ?array $missing = null): string
    {
        $changes ??= $this->drafts->changes($org);
        $missing ??= $this->org->completeness($org);
        $profile = OrganizationPublicProfile::for($org->id);

        $lastChange = $changes->max('at');
        if ($org->review_requested_at !== null && ($changes->isEmpty() || $lastChange?->lte($org->review_requested_at))) {
            return 'review';
        }

        if ($profile->review_returned_at !== null
            && ($org->published_at === null || $profile->review_returned_at->gt($org->published_at))
            && $org->review_requested_at === null) {
            return 'needs_fix';
        }

        if ($missing !== []) {
            return 'draft';
        }

        if ($changes->isEmpty()) {
            if ($org->is_published) {
                return 'published';
            }
            if ((int) $org->published_rev > 0) {
                return 'unpublished';
            }
        }

        return 'ready';
    }

    public function lastPublishedLog(Organization $org): ?OrganizationPublishLog
    {
        return OrganizationPublishLog::where('organization_id', $org->id)->where('action', 'published')
            ->with('author')->latest('id')->first();
    }

    /** آخر لقطة منشورة (لشارات «منشورة/مسودة» على العناصر). */
    public function publishedSnapshot(Organization $org): array
    {
        return (array) ($this->lastPublishedLog($org)?->snapshot ?? []);
    }

    /* ------------------------------------------------------------------ */
    /* الشهادات (S01)                                                        */
    /* ------------------------------------------------------------------ */

    public function credentialsNeedingReview(Organization $org): Collection
    {
        $limit = now()->addDays((int) config('m06.credentials.expiry_warning_days', 60))->endOfDay();

        return OrganizationCredential::where('organization_id', $org->id)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $limit)
            ->orderBy('expires_at')
            ->get();
    }

    /* ------------------------------------------------------------------ */
    /* الفروع (S03)                                                          */
    /* ------------------------------------------------------------------ */

    public function branchCards(Organization $org, User $user): Collection
    {
        $scope = self::scopeIds($user);
        $branches = Branch::where('organization_id', $org->id)
            ->when($scope !== null, fn ($q) => $q->whereIn('id', $scope))
            ->orderBy('sort')->orderBy('id')->get();
        $profiles = BranchPublicProfile::with('cover')->whereIn('branch_id', $branches->pluck('id'))->get()->keyBy('branch_id');
        $facilities = OrganizationFacility::where('organization_id', $org->id)->where('status', '!=', 'unavailable')->orderBy('sort')->orderBy('id')->get();
        $snapshot = $this->publishedSnapshot($org)['branches'] ?? [];
        // نفس قاعدة الاكتمال في النظرة العامة (config m06.completeness.branch_description):
        // الوصف الناقص لا يُعرض عيبًا مانعًا («مسودة — الوصف ناقص») إلا حين يكون إلزاميًا.
        $descRequired = config('m06.completeness.branch_description') === 'required';

        return $branches->map(function (Branch $branch) use ($profiles, $facilities, $snapshot, $descRequired) {
            $profile = $profiles->get($branch->id);
            $published = $snapshot[$branch->id] ?? null;
            $current = [
                'public_description' => $profile?->public_description,
                'reception_hours' => $profile?->reception_hours,
                'cover_media_id' => $profile?->cover_media_id,
            ];

            $state = match (true) {
                ! $branch->is_active => 'inactive',
                $descRequired && blank($profile?->public_description) => 'missing_description',
                $published !== null && collect($current)->every(fn ($v, $k) => ($published[$k] ?? null) == $v) => 'published',
                default => 'draft',
            };

            return [
                'branch' => $branch,
                'profile' => $profile,
                'state' => $state,
                'description_missing' => blank($profile?->public_description),
                'description_required' => $descRequired,
                'facilities' => $facilities->filter(fn ($f) => in_array($branch->id, array_map('intval', (array) $f->branch_ids), true))->pluck('name')->values(),
            ];
        });
    }

    /* ------------------------------------------------------------------ */
    /* البرامج (S04)                                                         */
    /* ------------------------------------------------------------------ */

    public function programStats(Collection $programs): array
    {
        $active = $programs->where('is_active', true);
        $grades = fn ($set) => $set->flatMap(fn ($p) => (array) $p->grades)->map(fn ($g) => trim((string) $g))->filter()->unique();
        $open = $grades($active->where('admission_status', 'open'));
        $other = $grades($active->where('admission_status', '!=', 'open'))->diff($open);

        return [
            'stages' => $active->pluck('stage')->unique()->count(),
            'open_grades' => $open->count(),
            'described_grades' => $other->count(),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* المراجعات (S08)                                                       */
    /* ------------------------------------------------------------------ */

    /**
     * الاستعلام الأساسي لمراجعات المؤسسة داخل نطاق فروع المستخدم (null = كل الفروع).
     * المراجعات على مستوى المؤسسة (branch_id = null) تظهر لكل النطاقات.
     * قائمة التبويب ورقائق العدّ والملخص كلها تُبنى منه فتبقى أرقامها متسقة.
     */
    public function reviewBase(Organization $org, ?array $scope = null)
    {
        return OrganizationReview::where('organization_id', $org->id)
            ->when($scope !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('branch_id', $scope)->orWhereNull('branch_id')));
    }

    /** «تحت المراجعة»: طلبت المؤسسة مراجعة محتواها، أو ما زالت بانتظار إشراف المنصة. */
    public static function whereUnderReview($q)
    {
        return $q->where(fn ($w) => $w->whereNotNull('flagged_at')->orWhere('status', 'pending'));
    }

    public function reviewSummary(Organization $org, ?array $scope = null): array
    {
        $base = $this->reviewBase($org, $scope);
        $shown = (clone $base)->where('status', 'approved'); // المعروض للزوار بعد إشراف المنصة

        return [
            'avg' => (clone $shown)->avg('rating'),
            'shown' => (clone $shown)->count(),
            'total' => (clone $base)->count(),
            'unanswered' => (clone $base)->whereNull('reply_text')->count(),
            'flagged' => self::whereUnderReview(clone $base)->count(),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* المتابعون (S09) — أرقام مجمعة فقط                                      */
    /* ------------------------------------------------------------------ */

    public function followerInsights(Organization $org, User $user): array
    {
        $months = max(1, (int) config('m06.followers.months', 6));
        $recentDays = (int) config('m06.followers.recent_days', 30);
        $base = OrganizationFollower::where('organization_id', $org->id);

        $total = (clone $base)->count();
        $recent = (clone $base)->where('followed_at', '>=', now()->subDays($recentDays))->count();

        $series = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $end = now()->startOfMonth()->subMonths($i)->endOfMonth();
            $series[] = [
                'month' => $end->copy()->startOfMonth(),
                'label' => $end->translatedFormat('F'),
                'count' => (clone $base)->where('followed_at', '<=', $end)->count(),
            ];
        }

        $stageOrder = OrgService::stages();
        $withStage = (clone $base)->whereNotNull('interest_stage')->selectRaw('interest_stage, count(*) as c')->groupBy('interest_stage')->pluck('c', 'interest_stage');
        $stageTotal = $withStage->sum();
        $stages = collect($stageOrder)->filter(fn ($s) => isset($withStage[$s]))->map(fn ($s) => [
            'stage' => $s,
            'percent' => $stageTotal ? (int) round($withStage[$s] / $stageTotal * 100) : 0,
        ])->values();

        $withBranch = (clone $base)->whereNotNull('branch_id')->selectRaw('branch_id, count(*) as c')->groupBy('branch_id')->pluck('c', 'branch_id');
        $branchTotal = $withBranch->sum();
        $names = Branch::where('organization_id', $org->id)->whereIn('id', $withBranch->keys())->pluck('name', 'id');
        $branches = $withBranch->sortDesc()->map(fn ($c, $id) => [
            'name' => $names[$id] ?? '#'.$id,
            'percent' => $branchTotal ? (int) round($c / $branchTotal * 100) : 0,
        ])->values();

        return [
            'total' => $total,
            'recent' => $recent,
            'recent_days' => $recentDays,
            'series' => $series,
            'max' => max(1, collect($series)->max('count')),
            'stages' => $stages,
            'branches' => $branches,
        ];
    }

    /* ------------------------------------------------------------------ */
    /* أدوات                                                                */
    /* ------------------------------------------------------------------ */

    /** «اليوم 16:10 · نورهان فتحي» لآخر حدث تدقيق من أنواع معينة. */
    public function lastEvent(Organization $org, array $actions): ?array
    {
        $log = \App\Models\AuditLog::with('user:id,name')->where('organization_id', $org->id)
            ->whereIn('action', $actions)->latest('id')->first();

        return $log ? ['at' => $log->created_at, 'by' => $log->user?->name] : null;
    }

    /** «فرع التجمع» — دون تكرار «فرع» إن كان الاسم يبدأ بها. */
    public static function branchLabel(string $name): string
    {
        return preg_match('/^(ال)?فرع/u', $name) ? $name : __('m06.branch_prefix', ['name' => $name]);
    }

    public static function when(?Carbon $at): string
    {
        return OrgDraftService::when($at);
    }
}
