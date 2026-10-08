<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Capacity;
use App\Models\DiscountEntitlement;
use App\Models\DiscountRule;
use App\Models\Fee;
use App\Models\FeeSchedule;
use App\Models\SeatHold;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * بيانات شاشات M05 الأربع (لوحة التصميم ص 24–27) — مصدر واحد للويب والـ API.
 * كل رقم من قاعدة البيانات ضمن مؤسسة المستخدم ونطاق فروعه.
 */
class SeatScreenService
{
    public function __construct(
        private SeatHoldService $holds,
        private SettingService $settings,
    ) {}

    /** @return array<int, int> فروع نطاق المستخدم (لا تُعامل [] ككل الفروع). */
    public static function branchIds(User $user): array
    {
        return PermissionScopeService::coversAllBranches($user, $user->organization_id)
            ? Branch::where('organization_id', $user->organization_id)->pluck('id')->map('intval')->all()
            : array_map('intval', PermissionScopeService::branchScope($user, $user->organization_id) ?? []);
    }

    public static function stageLabel(?string $stage): string
    {
        return $stage ? __('m05.stages.'.$stage) : __('m05.stages.none');
    }

    /**
     * مفتاح ترتيب الصفوف الموحّد (مصفوفة المقاعد وتقرير «الإشغال حسب الصف»):
     * المرحلة بترتيب config(schoolfinder.seats.stages) ثم رتبة الصف (KG1، الأول، الثاني…) ثم الاسم.
     *
     * @return array{0: int, 1: int, 2: string}
     */
    public static function gradeSortKey(?string $stage, string $grade): array
    {
        $stageOrder = array_flip(config('schoolfinder.seats.stages', []));

        return [
            $stage !== null ? ($stageOrder[$stage] ?? 90) : 99,
            self::gradeOrdinal($grade),
            $grade,
        ];
    }

    /** رتبة الصف داخل مرحلته من اسمه (KG1 / «الأول» … «الثاني عشر»)؛ 99 = غير معروفة. */
    public static function gradeOrdinal(string $grade): int
    {
        if (preg_match('/\d+/u', $grade, $m)) {
            return (int) $m[0];
        }

        $ordinals = [
            'الحادي عشر' => 11, 'الثاني عشر' => 12,
            'الأول' => 1, 'الثاني' => 2, 'الثالث' => 3, 'الرابع' => 4, 'الخامس' => 5, 'السادس' => 6,
            'السابع' => 7, 'الثامن' => 8, 'التاسع' => 9, 'العاشر' => 10,
        ];
        foreach ($ordinals as $word => $n) {
            if (preg_match('/(^|\s)'.preg_quote($word, '/').'(\s|$)/u', $grade)) {
                return $n;
            }
        }

        return 99;
    }

    /* ------------------------------------------------------------------ */
    /* S01 مصفوفة المقاعد                                                   */
    /* ------------------------------------------------------------------ */

    /**
     * @param  array{year: ?int, branch: ?int, stage: ?string}  $f
     */
    public function matrix(User $user, array $f): array
    {
        $branchIds = self::branchIds($user);
        $threshold = (int) config('schoolfinder.seats.low_available_threshold', 4);
        $capacities = Capacity::query()
            ->where('organization_id', $user->organization_id)
            ->whereIn('branch_id', $branchIds)
            ->when($f['year'], fn ($q) => $q->where('academic_year_id', $f['year']))
            ->when($f['branch'], fn ($q) => $q->where('branch_id', $f['branch']))
            ->when($f['stage'] === 'none', fn ($q) => $q->whereNull('stage'))
            ->when($f['stage'] && $f['stage'] !== 'none', fn ($q) => $q->where('stage', $f['stage']))
            ->with(['branch', 'academicYear'])
            ->get();

        $rows = $capacities->map(function (Capacity $c) use ($threshold) {
            $new = SeatService::newEnrolledFor($c);
            $registered = (int) $c->continuing + $new;
            $holds = SeatService::activeHoldsFor($c);
            $committed = $registered + $holds;
            $available = $c->approved - $committed;

            return [
                'capacity' => $c,
                'continuing' => (int) $c->continuing,
                'new' => $new,
                'registered' => $registered,
                'holds' => $holds,
                'min' => $committed,
                'available' => $available,
                'pct' => $c->approved > 0 ? (int) round(100 * $committed / $c->approved) : ($committed > 0 ? 100 : 0),
                'low' => $available <= $threshold,
                'at_min' => $c->approved <= $committed,
            ];
        })->sortBy(function ($r) {
            [$stage, $ordinal, $name] = self::gradeSortKey($r['capacity']->stage, (string) $r['capacity']->grade);

            return [$stage, $r['capacity']->branch?->sort ?? 0, $ordinal, $name];
        })->values();

        $sum = fn (Collection $rs, string $k) => (int) $rs->sum($k);

        $groups = $rows->groupBy(fn ($r) => $r['capacity']->stage ?? 'none')
            ->map(fn (Collection $rs, string $stage) => [
                'stage' => $stage,
                'label' => self::stageLabel($stage === 'none' ? null : $stage),
                'approved' => (int) $rs->sum(fn ($r) => $r['capacity']->approved),
                'registered' => $sum($rs, 'registered'),
                'holds' => $sum($rs, 'holds'),
                'available' => $sum($rs, 'available'),
                'rows' => $rs->values(),
            ])->values();

        $lastLog = AuditLog::query()
            ->where('organization_id', $user->organization_id)
            ->where('module', 'M05')
            ->where('action', 'like', 'capacity.%')
            ->with('user')
            ->orderByDesc('id')
            ->first();

        return [
            'rows' => $rows,
            'groups' => $groups,
            'totals' => [
                'approved' => (int) $rows->sum(fn ($r) => $r['capacity']->approved),
                'registered' => $sum($rows, 'registered'),
                'holds' => $sum($rows, 'holds'),
                'available' => $sum($rows, 'available'),
            ],
            'low' => $rows->filter(fn ($r) => $r['low'])->values(),
            'threshold' => $threshold,
            'lastUpdate' => $lastLog,
            'hasAny' => Capacity::where('organization_id', $user->organization_id)->whereIn('branch_id', $branchIds)->exists(),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* S02 حجوزات المقاعد                                                   */
    /* ------------------------------------------------------------------ */

    public const HOLD_VIEWS = ['all', 'active', 'expiring', 'converted', 'expired', 'released'];

    /**
     * @param  array{year: ?int, branch: ?int, stage: ?string, view: string}  $f
     */
    public function holds(User $user, array $f): array
    {
        $branchIds = self::branchIds($user);
        $this->holds->sync($user->organization_id, $branchIds);

        $stageGrades = null;
        if ($f['stage']) {
            $stageGrades = Capacity::query()
                ->where('organization_id', $user->organization_id)
                ->when($f['stage'] === 'none', fn ($q) => $q->whereNull('stage'), fn ($q) => $q->where('stage', $f['stage']))
                ->pluck('grade')->unique()->values()->all();
        }

        $base = SeatHold::query()
            ->where('organization_id', $user->organization_id)
            ->whereIn('branch_id', $branchIds)
            ->when($f['year'], fn ($q) => $q->where('academic_year_id', $f['year']))
            ->when($f['branch'], fn ($q) => $q->where('branch_id', $f['branch']))
            ->when($stageGrades !== null, fn ($q) => $q->whereIn('grade', $stageGrades));

        $all = (clone $base)->with(['application', 'branch', 'academicYear'])->orderByDesc('starts_at')->orderByDesc('id')->get();

        $match = fn (SeatHold $h, string $v) => match ($v) {
            'all' => true,
            'expiring' => SeatHoldService::isExpiring($h),
            default => $h->status === $v,
        };

        $views = collect(self::HOLD_VIEWS)->mapWithKeys(fn ($v) => [$v => $all->filter(fn ($h) => $match($h, $v))->count()]);
        $shown = $all->filter(fn ($h) => $match($h, $f['view']))->values();

        // سطر «المتاح من السعة» لكل صف من المعادلة نفسها.
        $capacityCache = [];
        $rows = $shown->map(function (SeatHold $h) use (&$capacityCache) {
            $key = $h->branch_id.'|'.$h->academic_year_id.'|'.$h->grade;
            if (! array_key_exists($key, $capacityCache)) {
                $c = Capacity::where('branch_id', $h->branch_id)->where('academic_year_id', $h->academic_year_id)->where('grade', $h->grade)->first();
                $capacityCache[$key] = $c ? ['available' => SeatService::availableFor($c), 'approved' => $c->approved] : null;
            }

            return [
                'hold' => $h,
                'capacity' => $capacityCache[$key],
                'actions' => SeatHoldService::actionStates($h),
            ];
        });

        $pipeline = Application::query()
            ->where('organization_id', $user->organization_id)
            ->whereIn('branch_id', $branchIds)
            ->whereNotIn('status', ['draft', 'withdrawn'])
            ->when($f['year'], fn ($q) => $q->where('academic_year_id', $f['year']))
            ->when($f['branch'], fn ($q) => $q->where('branch_id', $f['branch']))
            ->count();

        return [
            'rows' => $rows,
            'views' => $views,
            'total' => $all->count(),
            'active' => $views['active'],
            'converted' => $views['converted'],
            'pipeline' => $pipeline,
            'holdDays' => $this->holds->holdDays($user->organization),
            'extMax' => SeatHoldService::extensionMax(),
            'extDays' => SeatHoldService::extensionDays(),
            'autoRelease' => (bool) $this->settings->get($user->organization, 'seat_hold_auto_release'),
            'holdable' => $this->holds->holdableApplications($user->organization_id, $branchIds, $f['year']),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* S03 دليل الرسوم                                                      */
    /* ------------------------------------------------------------------ */

    /**
     * @param  array{year: ?int, branch: ?int, version: ?int, history: bool}  $f
     */
    public function fees(User $user, array $f): array
    {
        $orgId = $user->organization_id;
        $branchIds = self::branchIds($user);

        $schedules = FeeSchedule::query()
            ->where('organization_id', $orgId)
            ->with(['academicYear', 'approver', 'publisher'])
            ->get()
            ->sortByDesc(fn ($s) => [$s->academicYear?->sort ?? 0, $s->version])
            ->values();

        $current = $schedules->where('status', '!=', 'superseded')->values();
        $previous = $schedules->where('status', 'superseded')->values();

        $selected = $f['version'] ? $schedules->firstWhere('id', $f['version']) : null;
        $selected ??= $f['year']
            ? ($current->first(fn ($s) => (int) $s->academic_year_id === (int) $f['year'] && $s->status === 'approved')
                ?? $current->first(fn ($s) => (int) $s->academic_year_id === (int) $f['year']))
            : null;
        $selected ??= $current->first();

        $branches = Branch::where('organization_id', $orgId)->whereIn('id', $branchIds)
            ->when($f['branch'], fn ($q) => $q->where('id', $f['branch']))
            ->orderBy('sort')->get();

        $items = collect();
        $matrices = [];
        $cells = 0;

        if ($selected) {
            $selected->load('items.amounts', 'items.schedule');
            $items = $selected->items;

            foreach ($items->filter(fn ($i) => $i->variesByGrade()) as $item) {
                $matrices[$item->id] = FeeScheduleService::gradeMatrix($item, $branches);
                $cells += collect($matrices[$item->id])->sum(fn ($r) => collect($r['cells'])->filter(fn ($c) => is_float($c))->count());
            }
        }

        $draftForYear = $selected
            ? $current->first(fn ($s) => (int) $s->academic_year_id === (int) $selected->academic_year_id && $s->status === 'draft')
            : null;

        return [
            'schedules' => $current,
            'previous' => $previous,
            'selected' => $selected,
            'items' => $items,
            'matrices' => $matrices,
            'branches' => $branches,
            'cells' => $cells,
            'gaps' => $selected && $selected->isDraft() ? FeeScheduleService::approvalGaps($selected) : [],
            'draftForYear' => $draftForYear,
            'boundApplications' => $selected ? Application::where('organization_id', $orgId)->where('fee_schedule_id', $selected->id)->count() : 0,
            // البنود القديمة (خارج الإصدارات) لكل الأعوام داخل نطاق الفروع — شفافية لا قراءة في العروض.
            'legacyFees' => Fee::where('organization_id', $orgId)->whereIn('branch_id', $branchIds)
                ->when($f['branch'], fn ($q) => $q->where('branch_id', $f['branch']))
                ->with(['branch', 'academicYear'])->orderByDesc('academic_year_id')->orderBy('name')->get(),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* S04 الخصومات والمنح                                                  */
    /* ------------------------------------------------------------------ */

    public const DISCOUNT_STATUSES = ['all', 'draft', 'approved', 'superseded'];

    /**
     * @param  array{year: ?int, branch: ?int, stage: ?string, status: string}  $f
     */
    public function discounts(User $user, array $f): array
    {
        $orgId = $user->organization_id;
        $branchIds = self::branchIds($user);

        $rules = DiscountRule::query()
            ->where('organization_id', $orgId)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhereIn('branch_id', $branchIds))
            ->when($f['year'], fn ($q) => $q->where('academic_year_id', $f['year']))
            ->when($f['branch'], fn ($q) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhere('branch_id', $f['branch'])))
            ->when($f['stage'], fn ($q) => $q->where(fn ($w) => $w->whereNull('stage')->orWhere('stage', $f['stage'])))
            ->when($f['status'] === 'all', fn ($q) => $q->where('status', '!=', 'superseded'))
            ->when($f['status'] !== 'all', fn ($q) => $q->where('status', $f['status']))
            ->withCount(['entitlements' => fn ($q) => $q->whereIn('branch_id', $branchIds)])
            ->with(['academicYear', 'branch'])
            ->orderByRaw("case status when 'approved' then 0 when 'draft' then 1 else 2 end")
            ->orderBy('name')
            ->get();

        $entitlements = DiscountEntitlement::query()
            ->where('organization_id', $orgId)
            ->whereIn('branch_id', $branchIds)
            ->whereHas('rule', fn ($q) => $q->when($f['year'], fn ($w) => $w->where('academic_year_id', $f['year'])))
            ->when($f['branch'], fn ($q) => $q->where('branch_id', $f['branch']))
            ->with(['rule', 'application', 'feeSchedule.academicYear'])
            ->orderByDesc('id')
            ->get();

        $offers = Application::query()
            ->where('organization_id', $orgId)
            ->whereIn('branch_id', $branchIds)
            ->where('decision_type', 'accept')
            ->when($f['year'], fn ($q) => $q->where('academic_year_id', $f['year']))
            ->when($f['branch'], fn ($q) => $q->where('branch_id', $f['branch']))
            ->count();

        $readSchedule = $f['year'] ? FeeScheduleService::currentApproved($orgId, (int) $f['year']) : null;

        $linkable = Application::query()
            ->where('organization_id', $orgId)
            ->whereIn('branch_id', $branchIds)
            ->whereNotIn('status', ['draft', 'withdrawn'])
            ->when($f['year'], fn ($q) => $q->where('academic_year_id', $f['year']))
            ->orderBy('first_name')
            ->get();

        return [
            'rules' => $rules,
            'approvedRules' => DiscountRule::where('organization_id', $orgId)->where('status', 'approved')
                ->when($f['year'], fn ($q) => $q->where('academic_year_id', $f['year']))
                ->where(fn ($q) => $q->whereNull('branch_id')->orWhereIn('branch_id', $branchIds))
                ->orderBy('name')->get(),
            'entitlements' => $entitlements,
            'offers' => $offers,
            'applied' => $entitlements->where('status', 'applied')->count(),
            'pending' => $entitlements->where('status', 'pending_proof')->count(),
            'readSchedule' => $readSchedule,
            'linkable' => $linkable,
        ];
    }
}
