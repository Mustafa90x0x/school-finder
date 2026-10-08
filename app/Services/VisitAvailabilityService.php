<?php

namespace App\Services;

use App\Exceptions\DomainRuleViolation;
use App\Models\Branch;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitAvailabilityException;
use App\Models\VisitBranchSetting;
use App\Models\VisitCoordinator;
use App\Models\VisitWeeklyHour;
use App\Support\VisitRuleCode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * M03 S04 — التوافر لكل فرع: ساعات العمل الأسبوعية، الفترات المستثناة، السعة المتزامنة،
 * إيقاف الحجز، ومنسقو المواعيد. ومنه تُشتق فترات الحجز وإعادة الجدولة وقواعد المنع.
 *
 * قواعد التصميم:
 * - إيقاف الحجز يمنع الجديد ولا يلغي القائم؛ ومثله إيقاف قبول المنسق، والاستثناء.
 * - إغلاق يوم ممنوع إن كان فيه موعد قائم (يُعاد جدولته أولاً من قائمة الزيارات).
 * - السعة المتزامنة لا تكون صفراً، ولا تُخفض تحت أكبر تزامن قائم.
 * - التعارض عدد محسوب من المواعيد القائمة وسعة صاحبها، لا نص مكتوب.
 * - الفرع بلا ساعات أسبوعية = «لا توافر مضبوطاً بعد»، فلا تُفرض عليه قواعد الساعات/السعة
 *   (يبقى سلوك الحجز السابق كما هو حتى يُضبط الأسبوع).
 */
class VisitAvailabilityService
{
    /** أيام الأسبوع بترتيب العرض (يبدأ الأسبوع حسب S01 في الواجهة). */
    public const WEEKDAYS = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'];

    public const TIME_REGEX = '/^([01]\d|2[0-3]):[0-5]\d$/';

    public function __construct(
        private AuditLogService $audit,
        private SettingService $settings,
    ) {}

    public static function weekdayOf(Carbon $date): string
    {
        return strtolower($date->format('D'));
    }

    /* ------------------------------------------------------------------ */
    /* القراءة                                                              */
    /* ------------------------------------------------------------------ */

    public function settingsFor(Branch $branch): VisitBranchSetting
    {
        return VisitBranchSetting::firstOrNew(
            ['branch_id' => $branch->id],
            ['organization_id' => $branch->organization_id],
        );
    }

    /** @return Collection<string, VisitWeeklyHour> */
    public function weeklyHours(Branch $branch): Collection
    {
        return VisitWeeklyHour::where('branch_id', $branch->id)->get()->keyBy('weekday');
    }

    public function isConfigured(Branch $branch): bool
    {
        return VisitWeeklyHour::where('branch_id', $branch->id)->exists();
    }

    /**
     * ساعات العمل في تاريخ بعينه، أو null إن كان اليوم مغلقاً / الفرع غير مضبوط.
     *
     * @return array{0: Carbon, 1: Carbon}|null
     */
    public function hoursOn(Branch $branch, Carbon $date, ?Collection $weekly = null): ?array
    {
        $weekly ??= $this->weeklyHours($branch);
        $row = $weekly->get(self::weekdayOf($date));

        if (! $row || ! $row->is_open || ! $row->opens_at || ! $row->closes_at) {
            return null;
        }

        $open = $date->copy()->startOfDay()->setTimeFromTimeString($row->opens_at);
        $close = $date->copy()->startOfDay()->setTimeFromTimeString($row->closes_at);

        return $close->gt($open) ? [$open, $close] : null;
    }

    /** @return Collection<int, VisitAvailabilityException> */
    public function exceptions(Branch $branch, bool $upcomingOnly = true): Collection
    {
        return VisitAvailabilityException::where('branch_id', $branch->id)
            ->when($upcomingOnly, fn ($q) => $q->whereDate('date', '>=', now()->toDateString()))
            ->orderBy('date')->orderBy('starts_at')
            ->get();
    }

    /** المواعيد القائمة (محجوزة أو مؤكدة) في الفرع، مرتبة بالوقت. */
    public function liveVisits(Branch $branch, ?Carbon $from = null, ?Carbon $to = null, ?int $excludeId = null): Collection
    {
        return Visit::where('branch_id', $branch->id)
            ->where('status', 'scheduled')
            ->when($from, fn ($q) => $q->where('scheduled_at', '>=', $from->copy()->subHours(8)))
            ->when($to, fn ($q) => $q->where('scheduled_at', '<', $to))
            ->when($excludeId, fn ($q) => $q->whereKeyNot($excludeId))
            ->orderBy('scheduled_at')
            ->get()
            ->when($from, fn ($c) => $c->filter(fn (Visit $v) => $v->ends_at->gt($from))->values());
    }

    /** المواعيد القائمة التي لم تنتهِ بعد. */
    public function upcomingLive(Branch $branch): Collection
    {
        return $this->liveVisits($branch, now());
    }

    /** أكبر عدد مواعيد متداخلة في لحظة واحدة ([بداية، نهاية) لكل موعد). */
    public static function peak(iterable $visits): int
    {
        $events = [];
        foreach ($visits as $visit) {
            $events[] = [$visit->scheduled_at->getTimestamp(), 1];
            $events[] = [$visit->ends_at->getTimestamp(), -1];
        }

        // عند تساوي اللحظة تُحسب النهاية قبل البداية: موعد ينتهي 10:00 لا يتداخل مع موعد يبدأ 10:00.
        usort($events, fn ($a, $b) => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);

        $current = 0;
        $max = 0;
        foreach ($events as [, $delta]) {
            $current += $delta;
            $max = max($max, $current);
        }

        return $max;
    }

    /** عدد المواعيد التي تتداخل مع الفترة [start, end). */
    public static function overlapping(iterable $visits, Carbon $start, Carbon $end): int
    {
        $n = 0;
        foreach ($visits as $visit) {
            if ($visit->scheduled_at->lt($end) && $visit->ends_at->gt($start)) {
                $n++;
            }
        }

        return $n;
    }

    /** أرضية السعة المتزامنة للفرع: أكبر تزامن قائم، ولا تكون أقل من 1. */
    public function capacityFloor(Branch $branch): int
    {
        return max(1, self::peak($this->upcomingLive($branch)));
    }

    /**
     * المنسقون في الفرع: المضبوطون هنا + من تُسند إليهم مواعيد قائمة في الفرع دون ضبط.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function coordinators(Branch $branch): Collection
    {
        $live = $this->upcomingLive($branch)->load('opportunity');
        $rows = VisitCoordinator::with('user')->where('branch_id', $branch->id)->get()->keyBy('user_id');

        $userIds = $rows->keys()->merge($live->pluck('responsible_id')->filter())->unique()->values();
        $users = User::whereIn('id', $userIds)->where('organization_id', $branch->organization_id)->get()->keyBy('id');

        return $userIds->map(function ($userId) use ($rows, $users, $live) {
            $user = $users->get($userId);
            if (! $user) {
                return null;
            }
            $mine = $live->where('responsible_id', $userId)->values();
            $row = $rows->get($userId);

            return [
                'row' => $row,
                'user' => $user,
                'capacity' => $row?->concurrent_capacity,
                'accepting' => $row ? $row->accepting_new : true,
                'configured' => $row !== null,
                'live' => $mine,
                'peak' => self::peak($mine),
            ];
        })->filter()->sortBy(fn ($c) => $c['user']->name)->values();
    }

    /**
     * التعارض المحسوب للفرع (التصميم: «التعارض — محسوب»).
     * fx3-leads: الموعد القائم في يوم مغلق أو خارج ساعات يومه أو داخل فترة مستثناة تعارضٌ أيضًا
     * (off_availability) — الإغلاق والاستثناء يمنعان الجديد ولا يلغيان القائم، فيبقى ظاهرًا حتى يُعاد جدولته.
     *
     * @return array{coordinator_conflicts:int, over_branch:int, off_availability:int, peak:int, live:int, open_days:int, total:int}
     */
    public function conflicts(Branch $branch): array
    {
        $live = $this->upcomingLive($branch);
        $peak = self::peak($live);
        $capacity = $this->settingsFor($branch)->concurrent_capacity;

        $coordinatorConflicts = $this->coordinators($branch)
            ->filter(fn ($c) => $c['capacity'] !== null && $c['peak'] > $c['capacity'])
            ->count();
        $overBranch = $capacity !== null && $peak > $capacity ? 1 : 0;
        $offAvailability = $this->offAvailabilityVisits($branch, $live)->count();

        return [
            'coordinator_conflicts' => $coordinatorConflicts,
            'over_branch' => $overBranch,
            'off_availability' => $offAvailability,
            'peak' => $peak,
            'live' => $live->count(),
            'open_days' => $this->weeklyHours($branch)->filter(fn ($r) => $r->is_open)->count(),
            'total' => $coordinatorConflicts + $overBranch + $offAvailability,
        ];
    }

    /**
     * سبب وقوع موعد خارج توافر فرعه: day_closed · outside_hours · exception — أو null.
     * الفرع غير المضبوط (بلا ساعات أسبوعية) لا تُفرض عليه قواعد الساعات، فلا تعارض.
     */
    public function availabilityConflict(Branch $branch, Visit $visit, ?Collection $weekly = null, ?Collection $exceptions = null): ?string
    {
        $weekly ??= $this->weeklyHours($branch);
        if ($weekly->isEmpty() || ! $visit->scheduled_at) {
            return null;
        }

        $start = $visit->scheduled_at->copy();
        $end = $visit->ends_at;
        $hours = $this->hoursOn($branch, $start, $weekly);
        if ($hours === null) {
            return 'day_closed';
        }
        if ($start->lt($hours[0]) || $end->gt($hours[1])) {
            return 'outside_hours';
        }

        $exceptions ??= VisitAvailabilityException::where('branch_id', $branch->id)->get();
        foreach ($exceptions as $exception) {
            if (Carbon::parse($exception->date)->toDateString() !== $start->toDateString()) {
                continue;
            }
            $exFrom = $exception->isFullDay() ? $start->copy()->startOfDay() : $start->copy()->startOfDay()->setTimeFromTimeString($exception->starts_at);
            $exTo = $exception->isFullDay() ? $start->copy()->endOfDay() : $start->copy()->startOfDay()->setTimeFromTimeString($exception->ends_at);
            if ($start->lt($exTo) && $end->gt($exFrom)) {
                return 'exception';
            }
        }

        return null;
    }

    /** المواعيد القائمة الواقعة خارج توافر الفرع (يوم مغلق · خارج الساعات · فترة مستثناة). */
    public function offAvailabilityVisits(Branch $branch, ?Collection $live = null): Collection
    {
        $live ??= $this->upcomingLive($branch);
        $weekly = $this->weeklyHours($branch);
        $exceptions = $weekly->isEmpty() ? collect() : VisitAvailabilityException::where('branch_id', $branch->id)->get();

        return $live->filter(fn (Visit $v) => $this->availabilityConflict($branch, $v, $weekly, $exceptions) !== null)->values();
    }

    /** المواعيد القائمة القادمة في يوم أسبوع بعينه (ما يمنع إغلاقه). */
    public function liveOnWeekday(Branch $branch, string $weekday): Collection
    {
        return $this->liveVisits($branch, now()->startOfDay())
            ->filter(fn (Visit $v) => self::weekdayOf($v->scheduled_at) === $weekday)
            ->values();
    }

    /** الفاصل بين المواعيد (دقيقة) — إعداد S05 إن وُجد واعتُمد، وإلا null (لم يُعتمد). */
    public function bufferMinutes(?\App\Models\Organization $organization): ?int
    {
        return $this->adoptedNumber($organization, 'appointment_buffer_min');
    }

    /** أقصى حجز مسبق (يوم) — إعداد S05 إن وُجد واعتُمد، وإلا null. */
    public function maxAdvanceDays(?\App\Models\Organization $organization): ?int
    {
        return $this->adoptedNumber($organization, 'booking_horizon_days');
    }

    private function adoptedNumber(?\App\Models\Organization $organization, string $key): ?int
    {
        if (! $organization || ! in_array($key, $this->settings->schemaKeys(), true) || ! $this->settings->adopted($organization, $key)) {
            return null;
        }

        $value = $this->settings->get($organization, $key);

        return is_numeric($value) ? max(0, (int) $value) : null;
    }

    /* ------------------------------------------------------------------ */
    /* قواعد الحجز                                                          */
    /* ------------------------------------------------------------------ */

    /**
     * سبب منع الحجز في هذا الوقت، أو null. $isNew = حجز جديد (يخضع للإيقاف وقبول المنسق)؛
     * إعادة الجدولة ليست حجزاً جديداً لكنها تأخذ فترتها من التوافر (الساعات/الاستثناءات/السعة).
     *
     * @return array{0: string, 1: string}|null [code, message]
     */
    public function bookingBlocker(Branch $branch, Carbon $start, int $duration, ?int $coordinatorId = null, ?int $excludeVisitId = null, bool $isNew = true): ?array
    {
        if (! $this->isConfigured($branch)) {
            return null;
        }

        $end = $start->copy()->addMinutes(max(1, $duration));
        $settings = $this->settingsFor($branch);

        if ($isNew && $settings->isPaused()) {
            return [VisitRuleCode::BOOKING_PAUSED, __('m03.rules.booking_paused')];
        }

        $horizon = $this->maxAdvanceDays($branch->organization);
        if ($horizon !== null && $start->gt(now()->addDays($horizon)->endOfDay())) {
            return [VisitRuleCode::OUTSIDE_HOURS, __('m03.rules.beyond_horizon', ['days' => $horizon])];
        }

        $hours = $this->hoursOn($branch, $start);
        if ($hours === null) {
            return [VisitRuleCode::OUTSIDE_HOURS, __('m03.rules.day_closed', ['day' => $start->translatedFormat('l')])];
        }
        [$open, $close] = $hours;
        if ($start->lt($open) || $end->gt($close)) {
            return [VisitRuleCode::OUTSIDE_HOURS, __('m03.rules.outside_hours', ['from' => $open->format('H:i'), 'to' => $close->format('H:i')])];
        }

        foreach (VisitAvailabilityException::where('branch_id', $branch->id)->whereDate('date', $start->toDateString())->get() as $exception) {
            $exFrom = $exception->isFullDay() ? $start->copy()->startOfDay() : $start->copy()->startOfDay()->setTimeFromTimeString($exception->starts_at);
            $exTo = $exception->isFullDay() ? $start->copy()->endOfDay() : $start->copy()->startOfDay()->setTimeFromTimeString($exception->ends_at);
            if ($start->lt($exTo) && $end->gt($exFrom)) {
                return [VisitRuleCode::EXCEPTION_PERIOD, __('m03.rules.exception', ['reason' => $exception->reason])];
            }
        }

        $live = $this->liveVisits($branch, $start->copy()->startOfDay(), $start->copy()->endOfDay(), $excludeVisitId);

        if ($settings->concurrent_capacity !== null && self::overlapping($live, $start, $end) >= $settings->concurrent_capacity) {
            return [VisitRuleCode::CAPACITY_REACHED, __('m03.rules.branch_capacity', ['cap' => $settings->concurrent_capacity])];
        }

        if ($coordinatorId) {
            $row = VisitCoordinator::where('branch_id', $branch->id)->where('user_id', $coordinatorId)->first();
            if ($row) {
                if ($isNew && ! $row->accepting_new) {
                    return [VisitRuleCode::COORDINATOR_NOT_ACCEPTING, __('m03.rules.coordinator_paused')];
                }
                $mine = $live->where('responsible_id', $coordinatorId);
                if (self::overlapping($mine, $start, $end) >= $row->concurrent_capacity) {
                    return [VisitRuleCode::CAPACITY_REACHED, __('m03.rules.coordinator_capacity', ['cap' => $row->concurrent_capacity])];
                }
            }
        }

        return null;
    }

    public function assertBookable(Branch $branch, Carbon $start, int $duration, ?int $coordinatorId = null, ?int $excludeVisitId = null, bool $isNew = true): void
    {
        if ($blocker = $this->bookingBlocker($branch, $start, $duration, $coordinatorId, $excludeVisitId, $isNew)) {
            throw DomainRuleViolation::make($blocker[0], ['scheduled_at' => $blocker[1]]);
        }
    }

    /**
     * فترات اليوم من التوافر: كل فترة بطول الموعد، بخطوة (المدة + الفاصل المعتمد).
     *
     * @return array<int, array{time: string, at: string, available: bool, why: ?string}>
     */
    public function slots(Branch $branch, Carbon $date, int $duration, ?int $coordinatorId = null, ?int $excludeVisitId = null, bool $isNew = false): array
    {
        $hours = $this->hoursOn($branch, $date);
        if ($hours === null) {
            return [];
        }

        [$open, $close] = $hours;
        $step = max(5, $duration + (int) ($this->bufferMinutes($branch->organization) ?? 0));
        $out = [];

        for ($at = $open->copy(); $at->copy()->addMinutes($duration)->lte($close); $at->addMinutes($step)) {
            $why = $at->lt(now())
                ? __('m03.rules.slot_past')
                : ($this->bookingBlocker($branch, $at->copy(), $duration, $coordinatorId, $excludeVisitId, $isNew)[1] ?? null);

            $out[] = ['time' => $at->format('H:i'), 'at' => $at->format('Y-m-d H:i'), 'available' => $why === null, 'why' => $why];
        }

        return $out;
    }

    /* ------------------------------------------------------------------ */
    /* الكتابة                                                              */
    /* ------------------------------------------------------------------ */

    /**
     * «ضبط الأسبوع»: يبدأ من ساعات العمل وأيام العمل في الإعدادات العامة (S01) ثم يُعدَّل هنا.
     */
    public function setupWeek(User $user, Branch $branch): void
    {
        if ($this->isConfigured($branch)) {
            return;
        }

        $organization = $branch->organization;
        $hours = (string) ($organization ? $this->settings->get($organization, 'working_hours') : '') ?: (string) $this->settings->default('working_hours');
        [$opens, $closes] = preg_match('/^(\d{1,2}:\d{2})\s*-\s*(\d{1,2}:\d{2})$/', trim($hours), $m)
            ? [str_pad($m[1], 5, '0', STR_PAD_LEFT), str_pad($m[2], 5, '0', STR_PAD_LEFT)]
            : [null, null];
        $workDays = VisitService::workDays($organization);

        foreach (self::WEEKDAYS as $weekday) {
            $open = in_array($weekday, $workDays, true) && $opens !== null;
            VisitWeeklyHour::create([
                'organization_id' => $branch->organization_id,
                'branch_id' => $branch->id,
                'weekday' => $weekday,
                'is_open' => $open,
                'opens_at' => $open ? $opens : null,
                'closes_at' => $open ? $closes : null,
            ]);
        }

        $this->log($user, $branch, 'visits.availability.week_setup', null, ['working_hours' => $hours, 'work_days' => $workDays]);
    }

    /**
     * «تعديل الأسبوع»: ساعات كل يوم. لا يُغلق يوم فيه موعد قائم، ولا تُضيَّق ساعاته فتُخرج موعداً قائماً.
     *
     * @param  array<string, array{is_open?: mixed, opens_at?: ?string, closes_at?: ?string}>  $days
     */
    public function saveWeek(User $user, Branch $branch, array $days): void
    {
        $this->setupWeek($user, $branch);
        $weekly = $this->weeklyHours($branch);
        $old = $weekly->map(fn ($r) => [$r->is_open, $r->opens_at, $r->closes_at])->all();
        $errors = [];

        foreach (self::WEEKDAYS as $weekday) {
            $input = $days[$weekday] ?? [];
            $isOpen = filter_var($input['is_open'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $opens = $input['opens_at'] ?? null;
            $closes = $input['closes_at'] ?? null;

            if ($isOpen && (! $opens || ! $closes || $closes <= $opens)) {
                $errors['days.'.$weekday] = __('m03.rules.hours_invalid', ['day' => __('m03.weekdays.'.$weekday)]);

                continue;
            }

            foreach ($this->liveOnWeekday($branch, $weekday) as $visit) {
                $t = $visit->scheduled_at->format('H:i');
                $e = $visit->ends_at->format('H:i');
                if (! $isOpen || $t < $opens || $e > $closes) {
                    $errors['days.'.$weekday] = __('m03.rules.week_excludes_live', [
                        'day' => __('m03.weekdays.'.$weekday),
                        'when' => $visit->scheduled_at->translatedFormat('j F').' '.$t,
                    ]);

                    continue 2;
                }
            }
        }

        if ($errors) {
            throw DomainRuleViolation::make(VisitRuleCode::DAY_HAS_LIVE_VISITS, $errors);
        }

        foreach (self::WEEKDAYS as $weekday) {
            $input = $days[$weekday] ?? [];
            $isOpen = filter_var($input['is_open'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $weekly->get($weekday)?->update([
                'is_open' => $isOpen,
                'opens_at' => $isOpen ? $input['opens_at'] : null,
                'closes_at' => $isOpen ? $input['closes_at'] : null,
            ]);
        }

        $this->log($user, $branch, 'visits.availability.week_saved', $old,
            $this->weeklyHours($branch)->map(fn ($r) => [$r->is_open, $r->opens_at, $r->closes_at])->all());
    }

    /** سبب منع إغلاق يوم الأسبوع (مواعيد قائمة فيه)، أو null. */
    public function closeDayBlocker(Branch $branch, string $weekday): ?string
    {
        $live = $this->liveOnWeekday($branch, $weekday);

        if ($live->isEmpty()) {
            return null;
        }

        return __('m03.rules.close_day_has_live', [
            'day' => __('m03.weekdays.'.$weekday),
            'count' => trans_choice('m03.count.live', $live->count(), ['n' => $live->count()]),
            'times' => $live->take(4)->map(fn (Visit $v) => $v->scheduled_at->translatedFormat('j F').' '.$v->scheduled_at->format('H:i'))->implode(' · '),
        ]);
    }

    /**
     * إغلاق اليوم / إعادة فتحه. إعادة الفتح بالساعات المعتادة لليوم، وإلا ساعات الفرع الافتراضية (S01).
     */
    public function toggleDay(User $user, Branch $branch, string $weekday): VisitWeeklyHour
    {
        if (! in_array($weekday, self::WEEKDAYS, true)) {
            throw DomainRuleViolation::make(VisitRuleCode::INVALID_DAY, ['weekday' => __('m03.rules.invalid_day')], 422);
        }

        $this->setupWeek($user, $branch);
        $row = $this->weeklyHours($branch)->get($weekday);

        if ($row->is_open) {
            if ($why = $this->closeDayBlocker($branch, $weekday)) {
                throw DomainRuleViolation::make(VisitRuleCode::DAY_HAS_LIVE_VISITS, ['weekday' => $why]);
            }
            $row->update(['is_open' => false]);
            $this->log($user, $branch, 'visits.availability.day_closed', ['weekday' => $weekday, 'is_open' => true], ['weekday' => $weekday, 'is_open' => false]);

            return $row;
        }

        $opens = $row->opens_at;
        $closes = $row->closes_at;
        if (! $opens || ! $closes) {
            $default = (string) ($branch->organization ? $this->settings->get($branch->organization, 'working_hours') : '') ?: (string) $this->settings->default('working_hours');
            if (preg_match('/^(\d{1,2}:\d{2})\s*-\s*(\d{1,2}:\d{2})$/', trim($default), $m)) {
                [$opens, $closes] = [str_pad($m[1], 5, '0', STR_PAD_LEFT), str_pad($m[2], 5, '0', STR_PAD_LEFT)];
            }
        }
        if (! $opens || ! $closes) {
            throw DomainRuleViolation::make(VisitRuleCode::INVALID_DAY, ['weekday' => __('m03.rules.no_default_hours')], 422);
        }

        $row->update(['is_open' => true, 'opens_at' => $opens, 'closes_at' => $closes]);
        $this->log($user, $branch, 'visits.availability.day_opened', ['weekday' => $weekday, 'is_open' => false], ['weekday' => $weekday, 'is_open' => true, 'hours' => $opens.'-'.$closes]);

        return $row;
    }

    /** @param  array{date: string, starts_at?: ?string, ends_at?: ?string, reason: string}  $data */
    public function addException(User $user, Branch $branch, array $data): VisitAvailabilityException
    {
        $starts = $data['starts_at'] ?? null;
        $ends = $data['ends_at'] ?? null;

        if (($starts === null) !== ($ends === null) || ($starts !== null && $ends <= $starts)) {
            throw DomainRuleViolation::make(VisitRuleCode::INVALID_PERIOD, ['ends_at' => __('m03.rules.period_invalid')], 422);
        }
        if (Carbon::parse($data['date'])->lt(now()->startOfDay())) {
            throw DomainRuleViolation::make(VisitRuleCode::INVALID_PERIOD, ['date' => __('m03.rules.period_past')], 422);
        }
        if (trim((string) ($data['reason'] ?? '')) === '') {
            throw DomainRuleViolation::make(VisitRuleCode::REASON_REQUIRED, ['reason' => __('m03.rules.exception_reason_required')], 422);
        }

        $exception = VisitAvailabilityException::create([
            'organization_id' => $branch->organization_id,
            'branch_id' => $branch->id,
            'date' => $data['date'],
            'starts_at' => $starts,
            'ends_at' => $ends,
            'reason' => trim($data['reason']),
            'created_by' => $user->id,
        ]);

        $this->log($user, $branch, 'visits.availability.exception_added', null, [
            'id' => $exception->id, 'date' => $exception->date->toDateString(), 'from' => $starts, 'to' => $ends, 'reason' => $exception->reason,
        ]);

        return $exception;
    }

    public function deleteException(User $user, VisitAvailabilityException $exception): void
    {
        $old = ['id' => $exception->id, 'date' => $exception->date->toDateString(), 'from' => $exception->starts_at, 'to' => $exception->ends_at, 'reason' => $exception->reason];
        $branch = $exception->branch;
        $exception->delete();

        $this->log($user, $branch, 'visits.availability.exception_deleted', $old, null);
    }

    /** السعة المتزامنة للفرع: لا تكون صفراً ولا تُخفض تحت أكبر تزامن قائم. */
    public function setCapacity(User $user, Branch $branch, int $capacity): VisitBranchSetting
    {
        if ($capacity < 1) {
            throw DomainRuleViolation::make(VisitRuleCode::CAPACITY_BELOW_FLOOR, ['capacity' => __('m03.rules.capacity_zero')], 422);
        }

        $floor = $this->capacityFloor($branch);
        if ($capacity < $floor) {
            throw DomainRuleViolation::make(VisitRuleCode::CAPACITY_BELOW_FLOOR, ['capacity' => __('m03.rules.capacity_floor', ['floor' => $floor])]);
        }

        $settings = $this->settingsFor($branch);
        $old = $settings->concurrent_capacity;
        $settings->concurrent_capacity = $capacity;
        $settings->save();

        $this->log($user, $branch, 'visits.availability.capacity_changed', ['capacity' => $old], ['capacity' => $capacity]);

        return $settings;
    }

    /** إيقاف/استئناف الحجز للفرع — لا يغيّر المواعيد القائمة. */
    public function setPaused(User $user, Branch $branch, bool $paused): VisitBranchSetting
    {
        $settings = $this->settingsFor($branch);
        $was = $settings->isPaused();

        if ($was === $paused) {
            return $settings;
        }

        $settings->booking_paused_at = $paused ? now() : null;
        $settings->booking_paused_by = $paused ? $user->id : null;
        $settings->save();

        $this->log($user, $branch, $paused ? 'visits.availability.booking_paused' : 'visits.availability.booking_resumed',
            ['paused' => $was], ['paused' => $paused, 'live' => $this->upcomingLive($branch)->count()]);

        return $settings;
    }

    public function addCoordinator(User $user, Branch $branch, User $coordinator, int $capacity): VisitCoordinator
    {
        if ($coordinator->organization_id !== $branch->organization_id) {
            throw DomainRuleViolation::make(\App\Exceptions\ErrorCode::INVALID_REFERENCE, ['user_id' => __('validation.exists', ['attribute' => 'user'])], 422);
        }

        $floor = max(1, self::peak($this->upcomingLive($branch)->where('responsible_id', $coordinator->id)));
        if ($capacity < $floor) {
            throw DomainRuleViolation::make(VisitRuleCode::CAPACITY_BELOW_FLOOR, ['concurrent_capacity' => __('m03.rules.capacity_floor', ['floor' => $floor])]);
        }

        $row = VisitCoordinator::updateOrCreate(
            ['branch_id' => $branch->id, 'user_id' => $coordinator->id],
            ['organization_id' => $branch->organization_id, 'concurrent_capacity' => $capacity],
        );

        $this->log($user, $branch, 'visits.availability.coordinator_saved', null, ['user_id' => $coordinator->id, 'capacity' => $capacity]);

        return $row;
    }

    /** @param  array{accepting_new?: bool, concurrent_capacity?: int}  $data */
    public function updateCoordinator(User $user, VisitCoordinator $row, array $data): VisitCoordinator
    {
        $old = ['accepting_new' => $row->accepting_new, 'capacity' => $row->concurrent_capacity];

        if (array_key_exists('concurrent_capacity', $data)) {
            $floor = max(1, self::peak($this->upcomingLive($row->branch)->where('responsible_id', $row->user_id)));
            if ((int) $data['concurrent_capacity'] < $floor) {
                throw DomainRuleViolation::make(VisitRuleCode::CAPACITY_BELOW_FLOOR, ['concurrent_capacity' => __('m03.rules.capacity_floor', ['floor' => $floor])]);
            }
            $row->concurrent_capacity = (int) $data['concurrent_capacity'];
        }
        if (array_key_exists('accepting_new', $data)) {
            $row->accepting_new = (bool) $data['accepting_new'];
        }
        $row->save();

        $this->log($user, $row->branch, 'visits.availability.coordinator_updated', $old,
            ['user_id' => $row->user_id, 'accepting_new' => $row->accepting_new, 'capacity' => $row->concurrent_capacity]);

        return $row;
    }

    private function log(User $user, ?Branch $branch, string $action, ?array $old, ?array $new): void
    {
        $this->audit->log(
            $action, 'M03', $branch?->getMorphClass(), $branch?->id,
            $old, $new, $user->id, $user->organization_id,
        );
    }
}
