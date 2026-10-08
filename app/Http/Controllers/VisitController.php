<?php

namespace App\Http\Controllers;

use App\Http\Requests\Filters\VisitIndexRequest;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\Visit;
use App\Services\PermissionScopeService;
use App\Services\SettingService;
use App\Services\VisitAvailabilityService;
use App\Services\VisitService;
use Illuminate\Support\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class VisitController extends Controller
{
    public function __construct(private VisitService $visits)
    {
    }

    /* ------------------------------------------------------------------ */
    /* نطاق الزيارات (نطاق الفروع)                                          */
    /* ------------------------------------------------------------------ */

    private function canAccessRecord(Request $request, Visit $visit): bool
    {
        $user = $request->user();

        if (PermissionScopeService::coversAllBranches($user, $user->organization_id)) {
            return true;
        }

        return in_array($visit->branch_id, PermissionScopeService::branchScope($user, $user->organization_id), true);
    }

    private function denyRecord(): Response
    {
        return response()->view('errors.permission', [
            'module' => 'M03',
            'requiredPermission' => 'm03.record',
            'record' => true,
        ], 403);
    }

    /** الكتابة على الموعد تحتاج m03.record — الشاشة وحدها لا تكفي. */
    private function denyWrite(Request $request): ?Response
    {
        return PermissionScopeService::can($request->user(), 'M03', 'record')
            ? null
            : response()->view('errors.permission', ['module' => 'M03', 'requiredPermission' => 'm03.record'], 403);
    }

    private function scopeBranches(Request $request): array
    {
        $user = $request->user();

        return PermissionScopeService::coversAllBranches($user, $user->organization_id)
            ? Branch::where('organization_id', $user->organization_id)->pluck('id')->all()
            : PermissionScopeService::branchScope($user, $user->organization_id);
    }

    /* ------------------------------------------------------------------ */
    /* الزيارات والمواعيد — ثلاث شاشات (M03): التقويم · قائمة الزيارات · التوافر */
    /* ------------------------------------------------------------------ */

    /** فلاتر «قائمة الزيارات» — كانت تبويبات سابقاً وصارت مقاطع داخل الشاشة نفسها (روابط قديمة). */
    private const LIST_SEGMENTS = ['today', 'upcoming', 'past', 'cancelled'];

    /**
     * عروض «قائمة الزيارات» (M03 S02): الكل · اليوم · القادمة · السابقة (عروض زمنية تتقاطع)
     * · لم يحضروا · الملغاة (حالات).
     */
    public const LIST_VIEWS = ['all', 'today', 'upcoming', 'past', 'no_show', 'cancelled'];

    /** مرشح «التاريخ» في القائمة. */
    public const PERIODS = ['this_week', 'next_7', 'last_30', 'this_month'];

    private const LIST_PER_PAGE = 6;

    private const VIEWS = ['week', 'day', 'month'];

    /** مرشحات M03 المشتركة: الفرع · المنسق · نوع الموعد · الحالة + البحث. */
    private function filters(Request $request, array $branchIds): array
    {
        $branch = $request->query('branch');
        $coordinator = $request->query('coordinator');
        $type = $request->query('type');
        $status = $request->query('status');

        return [
            'branch' => $branch && in_array((int) $branch, $branchIds, true) ? (string) (int) $branch : null,
            'coordinator' => $coordinator === 'none' ? 'none' : ($coordinator && ctype_digit((string) $coordinator) ? (string) $coordinator : null),
            'type' => in_array($type, VisitService::types(), true) ? $type : null,
            'status' => in_array($status, VisitService::displayStatuses(), true) ? $status : null,
            'period' => in_array($request->query('period'), self::PERIODS, true) ? $request->query('period') : null,
            'search' => trim((string) $request->query('search', '')),
        ];
    }

    private function applyFilters($query, array $f)
    {
        return $query
            ->when($f['branch'], fn ($q) => $q->where('branch_id', (int) $f['branch']))
            ->when($f['coordinator'] === 'none', fn ($q) => $q->whereNull('responsible_id'))
            ->when($f['coordinator'] && $f['coordinator'] !== 'none', fn ($q) => $q->where('responsible_id', (int) $f['coordinator']))
            ->when($f['type'], fn ($q) => $q->where('type', $f['type']))
            ->when($f['status'], fn ($q) => VisitService::whereDisplayStatus($q, $f['status']))
            ->when($f['period'] ?? null, fn ($q) => $q->whereBetween('scheduled_at', $this->periodRange($f['period'])))
            ->when($f['search'] !== '', fn ($q) => $q->whereHas('opportunity', fn ($o) => $o->where(fn ($w) => $w
                ->where('first_name', 'like', '%'.$f['search'].'%')
                ->orWhere('last_name', 'like', '%'.$f['search'].'%')
                ->orWhere('guardian_name', 'like', '%'.$f['search'].'%')
                ->orWhere('phone', 'like', '%'.$f['search'].'%'))));
    }

    private function scopedBase(Request $request, array $branchIds)
    {
        return Visit::query()
            ->where('organization_id', $request->user()->organization_id)
            ->where(function ($q) use ($branchIds) {
                return $branchIds ? $q->whereIn('branch_id', $branchIds) : $q->whereRaw('1 = 0');
            });
    }

    private function weekStartsOn($organization, SettingService $settings): int
    {
        return match ($organization ? $settings->get($organization, 'week_start') : 'sun') {
            'sat' => Carbon::SATURDAY,
            'mon' => Carbon::MONDAY,
            default => Carbon::SUNDAY,
        };
    }

    public function index(VisitIndexRequest $request, SettingService $settings): View
    {
        $user = $request->user();
        $orgId = $user->organization_id;
        $branchIds = $this->scopeBranches($request);
        $organization = $user->organization;

        // روابط قديمة (?tab=today…) تُفتح على «قائمة الزيارات» بالمقطع نفسه.
        $requested = (string) $request->query('tab', 'calendar');
        $segment = in_array($requested, self::LIST_SEGMENTS, true)
            ? $requested
            : (in_array($request->query('when'), self::LIST_VIEWS, true) ? $request->query('when') : 'all');
        $tab = in_array($requested, self::LIST_SEGMENTS, true) ? 'list' : $requested;
        $tab = in_array($tab, ['calendar', 'list', 'availability'], true) ? $tab : 'calendar';

        $f = $this->filters($request, $branchIds);
        $base = $this->scopedBase($request, $branchIds);

        $team = User::where('organization_id', $orgId)->where('is_active', true)->orderBy('name')->get(['id', 'name']);

        $data = [
            'tab' => $tab,
            'segment' => $segment,
            'filters' => $f,
            'search' => $f['search'],
            'branches' => $branchIds ? Branch::whereIn('id', $branchIds)->orderBy('sort')->get() : collect(),
            'team' => $team,
            'filterBranch' => $f['branch'],
            'hasFilters' => collect($f)->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty(),
            'canExport' => PermissionScopeService::can($user, 'M03', 'export'),
            'canWrite' => PermissionScopeService::can($user, 'M03', 'record'),
            // عدّاد «قائمة الزيارات» في شريط الشاشات = المواعيد القائمة (محجوزة أو مؤكدة).
            'liveCount' => (clone $base)->where('status', 'scheduled')->count(),
            'sessionLog' => \App\Support\VisitSessionLog::lines(),
            'tzLabel' => $this->timezoneLabel($organization, $settings),
            // حجز موعد من التقويم: الفرص المفتوحة ضمن النطاق.
            'bookingLeads' => Opportunity::where('organization_id', $orgId)
                ->whereIn('branch_id', $branchIds ?: [0])
                ->whereNotIn('status', \App\Services\OpportunityService::terminalStages())
                ->orderByDesc('last_activity_at')
                ->limit(300)
                ->get(['id', 'first_name', 'last_name', 'guardian_name', 'phone', 'branch_id']),
            'defaultDuration' => $settings->appointmentDuration($organization),
        ];

        if ($tab === 'calendar') {
            $data += $this->calendar($request, $base, $f, $organization, $settings);
        }

        if ($tab === 'list') {
            $data += $this->listData($request, $base, $f, $segment);
        }

        if ($tab === 'availability') {
            $data += $this->availabilityData($request, $data['branches'], $f['branch'] ? (int) $f['branch'] : null, $organization, $settings);
        }

        return view('visits.index', $data);
    }

    /**
     * التقويم (M03 S01): أسبوع (أيام العمل من S01) · يوم · شهر.
     * كل يوم يحمل السعة (المحجوز من سعة اليوم = ساعات العمل ÷ مدة الموعد المعتمدة)،
     * وأيام إيقاف الحجز (S05 closed_dates) تظهر «مغلق — الحجز موقوف».
     */
    private function calendar(Request $request, $base, array $f, $organization, SettingService $settings): array
    {
        $view = in_array($request->query('view'), self::VIEWS, true) ? $request->query('view') : 'week';
        $date = $this->parseDate($request->query('date')) ?? $this->parseDate($request->query('week')) ?? now()->startOfDay();
        $weekStartsOn = $this->weekStartsOn($organization, $settings);

        [$from, $to] = match ($view) {
            'day' => [$date->copy()->startOfDay(), $date->copy()->endOfDay()],
            'month' => [$date->copy()->startOfMonth()->startOfWeek($weekStartsOn)->startOfDay(), $date->copy()->endOfMonth()->endOfWeek(($weekStartsOn + 6) % 7)->endOfDay()],
            default => [$date->copy()->startOfWeek($weekStartsOn)->startOfDay(), $date->copy()->startOfWeek($weekStartsOn)->addDays(6)->endOfDay()],
        };

        $visits = $this->applyFilters((clone $base)->with(['opportunity', 'responsible', 'branch']), $f)
            ->whereBetween('scheduled_at', [$from, $to])
            ->orderBy('scheduled_at')
            ->get();

        // السعة تُحسب على المحجوز الفعلي (غير الملغى) ضمن نطاق الفرع، لا على مرشحات العرض.
        $bookedPerDay = (clone $base)
            ->when($f['branch'], fn ($q) => $q->where('branch_id', (int) $f['branch']))
            ->where('status', '!=', 'cancelled')
            ->whereBetween('scheduled_at', [$from, $to])
            ->get(['scheduled_at'])
            ->groupBy(fn ($v) => $v->scheduled_at->format('Y-m-d'))
            ->map->count();

        $hours = (string) ($organization ? $settings->get($organization, 'working_hours') : '07:00-15:00');
        [$open, $close] = $this->parseHours($hours, $date);
        $durationAdopted = $organization ? $settings->adopted($organization, 'appointment_duration_min') : false;
        $capacity = ($open && $close && $durationAdopted)
            ? intdiv($open->diffInMinutes($close), max(5, $settings->appointmentDuration($organization)))
            : null;

        $workDays = VisitService::workDays($organization);
        $closed = VisitService::closedDates($organization);

        // فرع محدد بتوافر مضبوط (S04): أيامه المستثناة كاملةً تظهر «مغلق · الحجز موقوف» أيضاً.
        if ($f['branch']) {
            $closed = array_values(array_unique(array_merge($closed, \App\Models\VisitAvailabilityException::where('branch_id', (int) $f['branch'])
                ->whereNull('starts_at')->whereBetween('date', [$from->toDateString(), $to->toDateString()])
                ->pluck('date')->map(fn ($d) => Carbon::parse($d)->format('Y-m-d'))->all())));
        }

        // fx3-leads (ص 12/15): موعد قائم خارج توافر فرعه (يوم مغلق · خارج الساعات · فترة مستثناة) أو في يوم عطلة/إيقاف
        // على مستوى المؤسسة = تعارض ظاهر على بطاقته — الإغلاق يمنع الجديد ولا يلغي القائم.
        $availability = app(\App\Services\VisitAvailabilityService::class);
        $weeklyByBranch = [];
        $exceptionsByBranch = [];
        $visitConflicts = [];
        foreach ($visits->where('status', 'scheduled') as $v) {
            $dayKey = $v->scheduled_at->format('Y-m-d');
            $reason = (! in_array(strtolower($v->scheduled_at->format('D')), $workDays, true) || in_array($dayKey, $closed, true)) ? 'day_closed' : null;
            if ($reason === null && $v->branch) {
                $weeklyByBranch[$v->branch_id] ??= $availability->weeklyHours($v->branch);
                $exceptionsByBranch[$v->branch_id] ??= \App\Models\VisitAvailabilityException::where('branch_id', $v->branch_id)->get();
                $reason = $availability->availabilityConflict($v->branch, $v, $weeklyByBranch[$v->branch_id], $exceptionsByBranch[$v->branch_id]);
            }
            if ($reason !== null) {
                $visitConflicts[$v->id] = $reason;
            }
        }

        $makeDay = function (Carbon $day) use ($visits, $bookedPerDay, $workDays, $closed, $capacity) {
            $key = $day->format('Y-m-d');

            return [
                'date' => $day,
                'key' => $key,
                'isToday' => $day->isToday(),
                'isWorkDay' => in_array(strtolower($day->format('D')), $workDays, true),
                'isClosed' => in_array($key, $closed, true),
                'visits' => $visits->filter(fn (Visit $v) => $v->scheduled_at->format('Y-m-d') === $key)->values(),
                'booked' => (int) ($bookedPerDay[$key] ?? 0),
                'capacity' => $capacity,
            ];
        };

        $days = collect();
        for ($d = $from->copy()->startOfDay(); $d->lte($to); $d->addDay()) {
            $days->push($makeDay($d->copy()));
        }

        // الأسبوع: أعمدة أيام العمل فقط، ويظهر يوم عطلة أسبوعية إن حمل مواعيد.
        $columns = $view === 'week'
            ? $days->filter(fn ($day) => $day['isWorkDay'] || $day['visits']->isNotEmpty())->values()
            : ($view === 'day' ? $days : collect());

        // صفوف الساعات: تبدأ من أول موعد معروض (أو من بداية ساعات العمل إن لم توجد مواعيد)،
        // وتمتد ست ساعات على الأقل داخل ساعات العمل، وتتسع لأي موعد خارجها.
        $openHour = $open ? $open->hour : 8;
        $closeHour = $close ? ($close->minute > 0 ? $close->hour : $close->hour - 1) : 15;
        $visitHours = $columns->flatMap(fn ($column) => $column['visits']->map(fn ($v) => $v->scheduled_at->hour));
        $firstHour = $visitHours->isEmpty() ? $openHour : min($visitHours->min(), max($openHour, $closeHour - 5));
        $lastHour = $visitHours->isEmpty() ? $closeHour : max($visitHours->max(), min($closeHour, $firstHour + 5));

        $step = match ($view) { 'day' => 'addDay', 'month' => 'addMonthNoOverflow', default => 'addWeek' };
        $back = match ($view) { 'day' => 'subDay', 'month' => 'subMonthNoOverflow', default => 'subWeek' };

        return [
            'view' => $view,
            'date' => $date,
            'columns' => $columns,
            'monthWeeks' => $view === 'month' ? $days->chunk(7)->map->values() : collect(),
            'hours' => range($firstHour, max($firstHour, $lastHour)),
            'rangeLabel' => $this->rangeLabel($view, $date, $columns),
            'prevDate' => $date->copy()->{$back}()->format('Y-m-d'),
            'nextDate' => $date->copy()->{$step}()->format('Y-m-d'),
            'hasAnyVisit' => (clone $base)->exists(),
            'capacityAdopted' => $capacity !== null,
            'visitConflicts' => $visitConflicts,
        ];
    }

    private function rangeLabel(string $view, Carbon $date, $columns): string
    {
        if ($view === 'month') {
            return $date->translatedFormat('F Y');
        }
        if ($view === 'day' || $columns->isEmpty()) {
            return $date->translatedFormat('l j F Y');
        }

        $first = $columns->first()['date'];
        $last = $columns->last()['date'];

        return $first->month === $last->month
            ? $first->format('j').'–'.$last->format('j').' '.$last->translatedFormat('F Y')
            : $first->translatedFormat('j F').' – '.$last->translatedFormat('j F Y');
    }

    /** «توقيت القاهرة (GMT+3)» من منطقة المؤسسة الزمنية. */
    private function timezoneLabel($organization, SettingService $settings): string
    {
        return self::timezoneLabelFor($organization, $settings);
    }

    /** نفس التسمية لشاشة تفاصيل الزيارة (S03). */
    public static function timezoneLabelFor($organization, SettingService $settings): string
    {
        $tz = $organization ? ($settings->adoptedValue($organization, 'org_timezone', $organization->timezone) ?: 'Asia/Riyadh') : 'Asia/Riyadh';

        try {
            $offset = Carbon::now($tz)->format('P');
        } catch (\Throwable) {
            return (string) $tz;
        }

        [$h, $m] = explode(':', ltrim($offset, '+-'));
        $gmt = 'GMT'.$offset[0].((int) $h).((int) $m ? ':'.$m : '');
        $names = (array) __('messages.visits.tz');

        return __('messages.visits.calendar.tz_label', ['city' => $names[$tz] ?? $tz, 'gmt' => $gmt]);
    }

    /** نطاق مرشح «التاريخ». @return array{0: Carbon, 1: Carbon} */
    private function periodRange(string $period): array
    {
        return match ($period) {
            'this_week' => [now()->startOfWeek(Carbon::SUNDAY)->startOfDay(), now()->startOfWeek(Carbon::SUNDAY)->addDays(6)->endOfDay()],
            'next_7' => [now()->startOfDay(), now()->addDays(7)->endOfDay()],
            'last_30' => [now()->subDays(30)->startOfDay(), now()->endOfDay()],
            default => [now()->startOfMonth(), now()->endOfMonth()],
        };
    }

    /** عرض واحد من عروض القائمة على الاستعلام. */
    private function applyListView($query, string $view)
    {
        return match ($view) {
            'today' => $query->whereBetween('scheduled_at', [now()->startOfDay(), now()->endOfDay()]),
            'upcoming' => $query->where('scheduled_at', '>', now()->endOfDay()),
            'past' => $query->where('scheduled_at', '<', now()->startOfDay()),
            'no_show' => VisitService::whereDisplayStatus($query, 'no_show'),
            'cancelled' => VisitService::whereDisplayStatus($query, 'cancelled'),
            default => $query,
        };
    }

    /**
     * قائمة الزيارات (M03 S02): العروض بعدّاداتها، الصفوف بإجراءاتها وأسباب المنع،
     * وبطاقات «الحالات» و«قواعد الحالة» و«الأثر على المسار».
     */
    private function listData(Request $request, $base, array $f, string $view): array
    {
        $filtered = fn () => $this->applyFilters(clone $base, $f);

        $views = collect(self::LIST_VIEWS)->mapWithKeys(fn ($v) => [$v => $this->applyListView($filtered(), $v)->count()])->all();

        $listQuery = $this->applyListView($filtered(), $view)
            ->with(['opportunity.branch', 'responsible', 'branch']);
        if ($view === 'all') {
            // fx-leads (ص 13): الأقرب أولاً — مواعيد اليوم وما بعده تصاعديًا، ثم الماضية من الأحدث.
            $startOfToday = now()->startOfDay()->format('Y-m-d H:i:s');
            $listQuery->orderByRaw('CASE WHEN scheduled_at >= ? THEN 0 ELSE 1 END', [$startOfToday])
                ->orderByRaw('CASE WHEN scheduled_at >= ? THEN scheduled_at END ASC', [$startOfToday])
                ->orderBy('scheduled_at', 'desc');
        } else {
            $listQuery->orderBy('scheduled_at', in_array($view, ['today', 'upcoming'], true) ? 'asc' : 'desc');
        }
        $visits = $listQuery
            ->orderBy('id')
            ->paginate(self::LIST_PER_PAGE)
            ->withQueryString();

        $statusCounts = collect(VisitService::displayStatuses())
            ->mapWithKeys(fn ($s) => [$s => VisitService::whereDisplayStatus($filtered(), $s)->count()])->all();

        $done = VisitService::whereDisplayStatus($filtered(), 'done');
        $branchIds = $f['branch'] ? [(int) $f['branch']] : $this->scopeBranches($request);
        $applications = \App\Models\Application::where('organization_id', $request->user()->organization_id)
            ->whereIn('branch_id', $branchIds ?: [0]);
        $visitedFirst = fn ($q) => $q->whereExists(fn ($e) => $e->selectRaw('1')->from('visits')
            ->whereColumn('visits.opportunity_id', 'applications.opportunity_id')
            ->where('visits.status', 'completed')->where('visits.result', 'attended')
            ->whereColumn('visits.scheduled_at', '<=', 'applications.created_at'));
        $withVisit = $visitedFirst(clone $applications)->count();

        return [
            'listViews' => $views,
            'visits' => $visits,
            'statusCounts' => $statusCounts,
            'statusTotal' => array_sum($statusCounts),
            'pathImpact' => [
                'done' => (clone $done)->count(),
                'opportunities' => (clone $done)->distinct()->count('opportunity_id'),
                'rescheduled' => $filtered()->where('rescheduled_count', '>', 0)->count(),
                'apps_with_visit' => $withVisit,
                'apps_without_visit' => (clone $applications)->count() - $withVisit,
            ],
        ];
    }

    /**
     * التوافر (M03 S04) لفرع واحد: ساعات الأسبوع، الاستثناءات، إعدادات الموعد، المنسقون،
     * إيقاف الحجز، والتعارض المحسوب.
     */
    private function availabilityData(Request $request, $branches, ?int $branchFilter, $organization, SettingService $settings): array
    {
        $service = app(\App\Services\VisitAvailabilityService::class);
        $branch = $branchFilter ? $branches->firstWhere('id', $branchFilter) : $branches->first();

        if (! $branch) {
            return ['availBranch' => null];
        }

        $weekly = $service->weeklyHours($branch);
        $live = $service->upcomingLive($branch);
        $weekStart = $organization ? (string) $settings->get($organization, 'week_start') : 'sun';
        $order = VisitAvailabilityService::WEEKDAYS;
        $startAt = array_search(in_array($weekStart, $order, true) ? $weekStart : 'sun', $order, true);
        $order = array_merge(array_slice($order, $startAt), array_slice($order, 0, $startAt));

        $days = collect($order)->map(function (string $weekday) use ($weekly, $service, $branch) {
            $row = $weekly->get($weekday);
            $date = now()->startOfDay();
            while (VisitAvailabilityService::weekdayOf($date) !== $weekday) {
                $date->addDay();
            }
            $onWeekday = $service->liveOnWeekday($branch, $weekday);

            return [
                'weekday' => $weekday,
                'date' => $date,
                'row' => $row,
                'open' => (bool) $row?->is_open,
                'live' => $onWeekday,
                'blocker' => $row?->is_open ? $service->closeDayBlocker($branch, $weekday) : null,
            ];
        })->sortBy(fn ($d) => $d['date']->getTimestamp())->values();

        $exceptions = $service->exceptions($branch)->map(fn ($e) => [
            'model' => $e,
            'weekdayOpen' => (bool) $weekly->get(VisitAvailabilityService::weekdayOf(Carbon::parse($e->date)))?->is_open,
        ]);

        $branchSettings = $service->settingsFor($branch);

        return [
            'availBranch' => $branch,
            'availConfigured' => $weekly->isNotEmpty(),
            'availDays' => $days,
            'availExceptions' => $exceptions,
            'availCoordinators' => $service->coordinators($branch),
            'availSettings' => $branchSettings,
            'availFloor' => $service->capacityFloor($branch),
            'availConflicts' => $service->conflicts($branch),
            'availOffVisits' => $service->offAvailabilityVisits($branch),
            'availLive' => $live->count(),
            'availDuration' => $organization && $settings->adopted($organization, 'appointment_duration_min') ? $settings->appointmentDuration($organization) : null,
            'availBuffer' => $service->bufferMinutes($organization),
            'availHorizon' => $service->maxAdvanceDays($organization),
            'availWeekly' => $weekly,
        ];
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array{0: ?Carbon, 1: ?Carbon} */
    private function parseHours(string $hours, Carbon $day): array
    {
        if (! preg_match('/^(\d{1,2}):(\d{2})\s*-\s*(\d{1,2}):(\d{2})$/', trim($hours), $m)) {
            return [null, null];
        }

        $open = $day->copy()->setTime((int) $m[1], (int) $m[2]);
        $close = $day->copy()->setTime((int) $m[3], (int) $m[4]);

        return $close->gt($open) ? [$open, $close] : [null, null];
    }

    /* ------------------------------------------------------------------ */
    /* جدولة زيارة (من ملف العميل)                                          */
    /* ------------------------------------------------------------------ */

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $branchIds = $this->scopeBranches($request);

        $validator = Validator::make($request->all(), [
            'opportunity_id' => ['required', 'integer'],
            'scheduled_at' => ['required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:480'],
            'location' => ['nullable', 'string', 'max:120'],
            'responsible_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where('organization_id', $user->organization_id),
            ],
            'notes' => ['nullable', 'string'],
            'type' => ['nullable', Rule::in(VisitService::types())],
        ], [], (array) __('messages.visits.attributes'));

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'visit_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        $opportunity = Opportunity::where('organization_id', $user->organization_id)->find($request->input('opportunity_id'));
        if (! $opportunity || ! in_array($opportunity->branch_id, $branchIds, true)) {
            return back()->withErrors(['opportunity_id' => __('validation.exists', ['attribute' => 'opportunity'])]);
        }

        try {
            $visit = $this->visits->create($user, $validator->validated());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'visit_form' => collect($e->errors())->flatten()->implode(' • ')])->withInput();
        }

        // «حجز موعد» من التقويم يعود إلى التقويم على يوم الموعد؛ ومن ملف العميل يعود إلى تبويب الزيارات.
        $target = $request->input('return') === 'calendar'
            ? redirect()->route('visits.index', ['tab' => 'calendar', 'view' => in_array($request->input('return_view'), self::VIEWS, true) ? $request->input('return_view') : 'week', 'date' => $visit->scheduled_at->format('Y-m-d')])
            : redirect()->route('leads.show', ['opportunity' => $opportunity, 'tab' => 'visits']);

        return $target->with('sf_toast', ['type' => 'success', 'message' => __('messages.visits.scheduled')]);
    }

    /* ------------------------------------------------------------------ */
    /* إكمال / إلغاء الزيارة                                                */
    /* ------------------------------------------------------------------ */

    public function complete(Request $request, Visit $visit): RedirectResponse|Response
    {
        if ($visit->organization_id !== $request->user()->organization_id || ! $this->canAccessRecord($request, $visit)) {
            return $this->denyRecord();
        }
        if ($deny = $this->denyWrite($request)) {
            return $deny;
        }

        $validator = Validator::make($request->all(), [
            'result' => ['required', Rule::in(VisitService::validResults())],
            'notes' => ['nullable', 'string'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'visit_complete_form' => collect($validator->errors()->all())->implode(' • ')]);
        }

        $this->visits->complete($request->user(), $visit, $validator->validated());

        $message = $validator->validated()['result'] === 'no_show' ? __('messages.visits.marked_no_show') : __('messages.visits.completed');

        return ($request->input('return') === 'back' ? back() : redirect()->route('visits.index', ['tab' => 'list', 'when' => 'past']))
            ->with('sf_toast', ['type' => 'success', 'message' => $message]);
    }

    public function confirm(Request $request, Visit $visit): RedirectResponse|Response
    {
        if ($visit->organization_id !== $request->user()->organization_id || ! $this->canAccessRecord($request, $visit)) {
            return $this->denyRecord();
        }
        if ($deny = $this->denyWrite($request)) {
            return $deny;
        }

        $this->visits->confirm($request->user(), $visit);
        \App\Support\VisitSessionLog::push(__('m03.log.confirmed', ['no' => $visit->reference]));

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.visits.confirmed')]);
    }

    /**
     * تصدير CSV للمواعيد في النطاق المعروض وبالمرشحات نفسها.
     * التصدير إذن مستقل (m03.export) ويُقيد كل تصدير في سجل التدقيق.
     */
    public function export(VisitIndexRequest $request, SettingService $settings): Response
    {
        $user = $request->user();

        if (! PermissionScopeService::can($user, 'M03', 'export')) {
            return response()->view('errors.permission', ['module' => 'M03', 'requiredPermission' => 'm03.export'], 403);
        }

        $branchIds = $this->scopeBranches($request);
        $f = $this->filters($request, $branchIds);
        $view = in_array($request->query('view'), self::VIEWS, true) ? $request->query('view') : 'week';
        $date = $this->parseDate($request->query('date')) ?? now()->startOfDay();
        $weekStartsOn = $this->weekStartsOn($user->organization, $settings);

        [$from, $to] = match ($view) {
            'day' => [$date->copy()->startOfDay(), $date->copy()->endOfDay()],
            'month' => [$date->copy()->startOfMonth(), $date->copy()->endOfMonth()],
            default => [$date->copy()->startOfWeek($weekStartsOn)->startOfDay(), $date->copy()->startOfWeek($weekStartsOn)->addDays(6)->endOfDay()],
        };

        $visits = $this->applyFilters($this->scopedBase($request, $branchIds)->with(['opportunity', 'responsible', 'branch']), $f)
            ->whereBetween('scheduled_at', [$from, $to])
            ->orderBy('scheduled_at')
            ->get();

        app(\App\Services\AuditLogService::class)->log(
            'visits.exported', 'M03', null, null, null,
            ['count' => $visits->count(), 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')],
            $user->id, $user->organization_id,
        );

        $cols = ['date', 'time', 'duration', 'guardian', 'child', 'phone', 'type', 'coordinator', 'location', 'branch', 'status'];

        return response()->streamDownload(function () use ($visits, $cols) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn ($c) => __('messages.visits.export_cols.'.$c), $cols));
            foreach ($visits as $v) {
                fputcsv($out, [
                    $v->scheduled_at->format('Y-m-d'), $v->scheduled_at->format('H:i'), $v->duration_minutes,
                    $v->opportunity?->contact_name, $v->opportunity?->full_name, $v->opportunity?->phone,
                    $v->type_label, $v->responsible?->name, $v->location, $v->branch?->name, $v->display_status_label,
                ]);
            }
            fclose($out);
        }, 'visits-'.$from->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function cancel(Request $request, Visit $visit): RedirectResponse|Response
    {
        if ($visit->organization_id !== $request->user()->organization_id || ! $this->canAccessRecord($request, $visit)) {
            return $this->denyRecord();
        }
        if ($deny = $this->denyWrite($request)) {
            return $deny;
        }

        // «الإلغاء لا يُسجَّل بلا سبب» (M03 S02) — والقاعدة نفسها في VisitService.
        $validator = Validator::make($request->all(), [
            'cancel_reason' => ['required', 'string', 'max:200'],
            'cancelled_by_party' => ['nullable', Rule::in(VisitService::cancelParties())],
        ], [], (array) __('m03.attributes'));

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'visit_cancel_form' => collect($validator->errors()->all())->implode(' • ')])
                ->withErrors($validator->errors(), 'm03')->withInput()
                ->with('sf_toast', ['type' => 'error', 'message' => $validator->errors()->first()]);
        }

        $from = $visit->display_status_label;
        $this->visits->cancel($request->user(), $visit, $validator->validated());
        \App\Support\VisitSessionLog::push(__('m03.log.cancelled', ['no' => $visit->reference, 'from' => $from, 'reason' => $validator->validated()['cancel_reason']]));

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.visits.cancelled')]);
    }

    /* ------------------------------------------------------------------ */
    /* نشاط الزيارة (يُدرج في ملف العميل)                                   */
    /* ------------------------------------------------------------------ */

    public function activityEvents(Opportunity $opportunity): array
    {
        $logs = AuditLog::query()
            ->where('entity_type', (new Visit)->getMorphClass())
            ->whereIn('entity_id', $opportunity->visits()->pluck('id')->map(fn ($id) => (string) $id))
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        return $logs->map(function ($log) {
            $icon = 'calendar';
            $title = $log->action;

            if ($log->action === 'visit.scheduled') {
                $title = __('messages.visits.scheduled_event');
            } elseif ($log->action === 'visit.completed') {
                $title = __('messages.visits.completed_event') . ' — ' . VisitService::resultLabel($log->new_values['result'] ?? $log->old_values['result'] ?? '');
            } elseif ($log->action === 'visit.cancelled') {
                $title = __('messages.visits.cancelled_event');
                $icon = 'ticket';
            }

            return [
                'title' => $title,
                'by' => $log->user_id ? $log->user?->name : null,
                'at' => $log->created_at,
                'icon' => $icon,
            ];
        })->all();
    }

    /** أعضاء الفريق المرشحون لتولي الزيارة (نطاق المؤسسة). */
    public static function teamMembers(Request $request): \Illuminate\Support\Collection
    {
        return User::where('organization_id', $request->user()->organization_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }
}