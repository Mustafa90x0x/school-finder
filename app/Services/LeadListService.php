<?php

namespace App\Services;

use App\Models\Inquiry;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * M02 (Phase 2) — استعلامات قوائم العملاء المحتملين ولوحتها: العروض المحفوظة (ص 3)،
 * عدّاداتها، توزيع الفرص، مؤشرات النظرة العامة (ص 2) وأسباب منع إجراءات الصف (ص 4).
 *
 * مصدر واحد للويب والـ API: كل عدّاد استعلام مقيَّد بالمؤسسة ونطاق الفروع، ولا رقم مكتوب.
 * النطاق الفارغ مغلق: [] لا يعني «كل الفروع» أبداً.
 */
class LeadListService
{
    /** العروض المحفوظة بترتيب شريطها في PDF ص 3. */
    public const VIEWS = ['all', 'new', 'needs_follow_up', 'qualified', 'visit_booked', 'ready', 'converted', 'no_reply', 'overdue'];

    /** @param  array<int, int>  $branchIds */
    public static function base(int $organizationId, array $branchIds): Builder
    {
        return Opportunity::query()
            ->where('opportunities.organization_id', $organizationId)
            ->where(fn (Builder $q) => $branchIds
                ? $q->whereIn('opportunities.branch_id', $branchIds)
                : $q->whereRaw('1 = 0'));
    }

    public static function normalizeView(?string $view): string
    {
        return in_array($view, self::VIEWS, true) ? $view : 'all';
    }

    /**
     * تعريف كل عرض — هو نفسه نصّ وسمه في الواجهة (m02.views.hints.*).
     */
    public static function applyView(Builder $query, string $view, ?Carbon $now = null): Builder
    {
        $now ??= now();
        $open = fn (Builder $q) => $q->where('opportunities.outcome', 'open');
        $activeTasks = fn (Builder $t) => $t->whereIn('opportunity_tasks.status', TaskService::activeStatuses());

        return match ($view) {
            'new' => $open($query)->where('opportunities.crm_stage', 'new'),
            'qualified', 'visit_booked', 'ready' => $open($query)->where('opportunities.crm_stage', $view),
            'converted' => $query->where('opportunities.crm_stage', 'converted'),
            // «يحتاج متابعة»: مهمة نشطة مستحقة اليوم أو متأخرة.
            'needs_follow_up' => $open($query)->whereHas('tasks', fn (Builder $t) => $activeTasks($t)
                ->where('opportunity_tasks.due_at', '<=', $now->copy()->endOfDay())),
            // «متأخرات المتابعة»: مهمة نشطة فات موعدها.
            'overdue' => $open($query)->whereHas('tasks', fn (Builder $t) => $activeTasks($t)
                ->where('opportunity_tasks.due_at', '<', $now)),
            // «بدون رد»: استفسار مفتوح آخر كلام فيه وارد (أو رد فشل تسليمه) — الردّ علينا.
            'no_reply' => $open($query)->whereHas('inquiries', fn (Builder $i) => InquiryService::whereWaiting(
                $i->whereNull('inquiries.parent_id')->where('inquiries.direction', 'in'), 'us')),
            default => $query,
        };
    }

    /** @return array<string, int> */
    public static function viewCounts(Builder $base, ?Carbon $now = null): array
    {
        $counts = [];
        foreach (self::VIEWS as $view) {
            $counts[$view] = self::applyView(clone $base, $view, $now)->count();
        }

        return $counts;
    }

    /**
     * توزيع الفرص (ص 3): «مفتوحة» و«مغلقة» محور النتيجة ومجموعهما الإجمالي؛
     * «بدأت تقديمًا» و«بلا إسناد» مقطعان داخلهما لا يُجمعان معهما.
     *
     * @return array{open: int, closed: int, converted: int, unassigned: int, total: int}
     */
    public static function distribution(Builder $base): array
    {
        $row = (clone $base)
            ->selectRaw("sum(case when outcome = 'open' then 1 else 0 end) as open_count")
            ->selectRaw("sum(case when outcome = 'closed' then 1 else 0 end) as closed_count")
            ->selectRaw("sum(case when crm_stage = 'converted' then 1 else 0 end) as converted_count")
            ->selectRaw('sum(case when assigned_to is null then 1 else 0 end) as unassigned_count')
            ->selectRaw('count(*) as total_count')
            ->toBase()
            ->first();

        return [
            'open' => (int) ($row->open_count ?? 0),
            'closed' => (int) ($row->closed_count ?? 0),
            'converted' => (int) ($row->converted_count ?? 0),
            'unassigned' => (int) ($row->unassigned_count ?? 0),
            'total' => (int) ($row->total_count ?? 0),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* أسباب منع إجراءات الصف (ص 4 «ممنوع الآن — …»)                        */
    /* ------------------------------------------------------------------ */

    /** «إسناد لي»: null = متاح، وإلا السبب. */
    public static function assignToMeBlocker(Opportunity $o, User $user, bool $canRecord): ?string
    {
        return match (true) {
            ! $canRecord => __('m02.inquiry.reasons.no_permission'),
            $o->isClosed() => __('m02.reasons.closed'),
            (int) $o->assigned_to === (int) $user->id => __('m02.reasons.already_mine'),
            $o->assigned_to !== null => __('m02.reasons.assigned_to', ['name' => $o->assignee?->name ?? '—']),
            default => null,
        };
    }

    /**
     * «بدء طلب تقديم»: العبور يبدأ من مرحلة «جاهز للتقديم» (PDF ص 4 و9)، ولا طلب ثانٍ لفرصة لها طلب.
     * قاعدة واجهة M02 وإجراء «بدء طلب» فيها؛ ApplicationService لم تتغير (docs/PHASE_2_M02_IMPLEMENTATION.md §16).
     */
    public static function startApplicationBlocker(Opportunity $o, bool $canApply): ?string
    {
        $application = $o->applications->sortByDesc('id')->first();

        return match (true) {
            ! $canApply => __('m02.reasons.no_m04'),
            $application !== null => __('m02.reasons.has_application', ['ref' => $application->reference]),
            $o->isClosed() => __('m02.reasons.closed'),
            $o->crm_stage !== 'ready' => __('m02.reasons.stage_not_ready', ['stage' => $o->crm_stage_label]),
            default => null,
        };
    }

    /** «وسم جاهزًا للتقديم»: السبب من OpportunityService::readyBlocker (القاعدة نفسها). */
    public static function markReadyBlocker(Opportunity $o, bool $canRecord): ?string
    {
        if (! $canRecord) {
            return __('m02.inquiry.reasons.no_permission');
        }

        $blocker = app(OpportunityService::class)->readyBlocker($o);

        return match (true) {
            $blocker === null => null,
            $blocker['fields'] !== [] => __('m02.reasons.ready_missing', [
                'fields' => collect($blocker['fields'])->map(fn ($f) => __('m02.ready.missing.'.$f))->implode('، '),
            ]),
            $o->isClosed() => __('m02.reasons.closed'),
            default => __('m02.reasons.already_ready', ['stage' => $o->crm_stage_label]),
        };
    }

    /** «إغلاق الفرصة»: مغلقة أصلاً، أو لها مهام مفتوحة. */
    public static function closeBlocker(Opportunity $o, bool $canRecord): ?string
    {
        $open = $o->relationLoaded('tasks')
            ? $o->tasks->filter(fn ($t) => TaskService::isActiveStatus($t->status))->count()
            : $o->tasks()->whereIn('status', TaskService::activeStatuses())->count();

        return match (true) {
            ! $canRecord => __('m02.inquiry.reasons.no_permission'),
            $o->isClosed() => __('m02.reasons.closed'),
            $open > 0 => __('m02.reasons.open_tasks', ['count' => $open]),
            default => null,
        };
    }

    /* ------------------------------------------------------------------ */
    /* النظرة العامة (ص 2)                                                  */
    /* ------------------------------------------------------------------ */

    /**
     * المؤشرات الأربعة — كلٌّ منها يفتح عرضه المحفوظ.
     *
     * @param  array<int, int>  $branchIds
     * @return array{new: int, needs_follow_up: int, upcoming_visits: int, ready: int}
     */
    public static function overviewKpis(int $organizationId, array $branchIds, ?Carbon $now = null): array
    {
        $now ??= now();
        $base = self::base($organizationId, $branchIds);

        return [
            'new' => self::applyView(clone $base, 'new', $now)->count(),
            'needs_follow_up' => self::applyView(clone $base, 'needs_follow_up', $now)->count(),
            'upcoming_visits' => self::upcomingVisits($organizationId, $branchIds, $now)->count(),
            'ready' => self::applyView(clone $base, 'ready', $now)->count(),
        ];
    }

    /** مواعيد قائمة لم تقع بعد (غير ملغاة ولا مكتملة) لفرص مفتوحة داخل النطاق. */
    public static function upcomingVisits(int $organizationId, array $branchIds, ?Carbon $now = null): Builder
    {
        return Visit::query()
            ->where('visits.organization_id', $organizationId)
            ->where(fn (Builder $q) => $branchIds ? $q->whereIn('visits.branch_id', $branchIds) : $q->whereRaw('1 = 0'))
            ->where('visits.status', 'scheduled')
            ->where('visits.scheduled_at', '>', $now ?? now())
            ->whereHas('opportunity', fn (Builder $o) => $o->where('outcome', 'open'));
    }

    /**
     * «يحتاج انتباهك»: كل بند سجلٌّ باسمه ومعه فعله المباشر. ما نُفّذ يخرج لأن سببه زال.
     *
     * @param  array<int, int>  $branchIds
     * @return array<string, array{count: int, items: \Illuminate\Support\Collection}>
     */
    public static function attention(int $organizationId, array $branchIds, int $limit = 5, ?Carbon $now = null): array
    {
        $now ??= now();

        // استفسار الردّ فيه علينا ووقت وروده ليس اليوم.
        $noReply = InquiryService::whereWaiting(
            Inquiry::query()->threads()
                ->where('inquiries.organization_id', $organizationId)
                ->whereHas('opportunity', fn (Builder $o) => $branchIds ? $o->whereIn('branch_id', $branchIds) : $o->whereRaw('1 = 0'))
                ->where(fn (Builder $q) => $q->where('inquiries.sent_at', '<', $now->copy()->startOfDay())
                    ->orWhere(fn (Builder $qq) => $qq->whereNull('inquiries.sent_at')->where('inquiries.created_at', '<', $now->copy()->startOfDay()))),
            'us',
        );

        // موعدٌ قائم حالته «محجوزة» ولم يُؤكَّد بعد.
        $unconfirmed = self::upcomingVisits($organizationId, $branchIds, $now)->whereNull('visits.confirmed_at');

        // مرحلتهم «جاهز للتقديم» ولم يبدأ لهم طلب.
        $ready = self::applyView(self::base($organizationId, $branchIds), 'ready', $now)->whereDoesntHave('applications');

        // مهمة مفتوحة فات موعدها.
        $overdueTasks = TaskService::whereBucket(TaskService::scoped($organizationId, $branchIds), 'overdue', $now)
            ->whereHas('opportunity', fn (Builder $o) => $o->where('outcome', 'open'));

        return [
            'no_reply' => [
                'count' => (clone $noReply)->count(),
                'items' => $noReply->with(['opportunity.branch', 'assignee', 'messages'])->orderBy('inquiries.sent_at')->limit($limit)->get(),
            ],
            'unconfirmed_visits' => [
                'count' => (clone $unconfirmed)->count(),
                'items' => $unconfirmed->with(['opportunity'])->orderBy('visits.scheduled_at')->limit($limit)->get(),
            ],
            'ready' => [
                'count' => (clone $ready)->count(),
                'items' => $ready->with(['branch', 'assignee', 'applications'])->orderByDesc('last_activity_at')->limit($limit)->get(),
            ],
            'overdue_tasks' => [
                'count' => (clone $overdueTasks)->count(),
                'items' => $overdueTasks->with(['opportunity', 'assignee'])->orderBy('opportunity_tasks.due_at')->limit($limit)->get(),
            ],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* لوحة قواعد المهام (ص 6) — أعداد محسوبة لا جمل مكتوبة                  */
    /* ------------------------------------------------------------------ */

    /** @param  array<int, int>  $branchIds */
    public static function taskRuleCounters(int $organizationId, array $branchIds): array
    {
        $active = fn () => TaskService::scoped($organizationId, $branchIds)
            ->whereIn('opportunity_tasks.status', TaskService::activeStatuses());

        return [
            'on_closed' => $active()->whereHas('opportunity', fn (Builder $o) => $o->where('outcome', 'closed'))->count(),
            'assignee_mismatch' => $active()->whereHas('opportunity', fn (Builder $o) => $o->whereNotNull('assigned_to')
                ->whereColumn('opportunities.assigned_to', '!=', 'opportunity_tasks.assigned_to'))->count(),
            'on_unassigned' => $active()->whereHas('opportunity', fn (Builder $o) => $o->whereNull('assigned_to'))->count(),
            'postponed' => $active()->where('opportunity_tasks.postpone_count', '>', 0)->count(),
        ];
    }

    /** @return array<string, int> */
    public static function taskCounters(Builder $scoped, ?Carbon $now = null, int $weekStartsOn = Carbon::SUNDAY): array
    {
        $counts = ['open' => (clone $scoped)->whereIn('opportunity_tasks.status', TaskService::activeStatuses())->count()];

        foreach (TaskService::buckets() as $bucket) {
            $counts[$bucket] = TaskService::whereBucket(clone $scoped, $bucket, $now, $weekStartsOn)->count();
        }

        $counts['done'] = (clone $scoped)->where('opportunity_tasks.status', 'done')->count();
        $counts['cancelled'] = (clone $scoped)->where('opportunity_tasks.status', 'cancelled')->count();
        $counts['all'] = (clone $scoped)->count();

        return $counts;
    }

    /** عرض قائمة المهام (ص 6): الافتراضي «المفتوحة». */
    public static function applyTaskView(Builder $scoped, string $view, ?Carbon $now = null, int $weekStartsOn = Carbon::SUNDAY): Builder
    {
        return match ($view) {
            'overdue', 'today', 'this_week', 'later' => TaskService::whereBucket($scoped, $view, $now, $weekStartsOn),
            'done', 'cancelled' => $scoped->where('opportunity_tasks.status', $view),
            'all' => $scoped,
            default => $scoped->whereIn('opportunity_tasks.status', TaskService::activeStatuses()),
        };
    }

    /* ------------------------------------------------------------------ */
    /* الاستفسارات (ص 5)                                                    */
    /* ------------------------------------------------------------------ */

    public const INQUIRY_VIEWS = ['open', 'new', 'in_progress', 'replied', 'closed', 'waiting_us', 'waiting_guardian'];

    /** محادثات المؤسسة داخل نطاق الفروع (الاستفسار الجذر الوارد وحده). */
    public static function inquiryThreads(int $organizationId, array $branchIds): Builder
    {
        return Inquiry::query()->threads()
            ->where('inquiries.organization_id', $organizationId)
            ->whereHas('opportunity', fn (Builder $o) => $branchIds ? $o->whereIn('branch_id', $branchIds) : $o->whereRaw('1 = 0'));
    }

    public static function applyInquiryView(Builder $threads, string $view): Builder
    {
        return match ($view) {
            'new', 'in_progress', 'replied', 'closed' => $threads->where('inquiries.processing_status', $view),
            'waiting_us' => InquiryService::whereWaiting($threads, 'us'),
            'waiting_guardian' => InquiryService::whereWaiting($threads, 'guardian'),
            default => $threads->where('inquiries.processing_status', '!=', 'closed'),
        };
    }

    /** @return array<string, int> */
    public static function inquiryCounters(Builder $threads): array
    {
        $counts = [];
        foreach (self::INQUIRY_VIEWS as $view) {
            $counts[$view] = self::applyInquiryView(clone $threads, $view)->count();
        }

        // «ما يحتاج إجراءً» (ص 5): «تحتاج ردًّا أول» هي التي لا رد مسجَّل عليها — وهي نفسها التي يُعطَّل عليها الإغلاق.
        $successfulReply = fn (Builder $q) => $q->whereExists(fn ($e) => $e->selectRaw('1')->from('inquiries as r')
            ->whereColumn('r.parent_id', 'inquiries.id')->where('r.direction', 'out')->where('r.status', '!=', 'failed'));

        $open = fn () => (clone $threads)->where('inquiries.processing_status', '!=', 'closed');
        $counts['needs_first_reply'] = $open()->whereNot(fn (Builder $q) => $successfulReply($q))->count();
        $counts['unassigned'] = $open()->whereNull('inquiries.assigned_to')->count();
        $counts['replied_waiting'] = InquiryService::whereWaiting($open(), 'guardian')->count();
        $counts['ready_to_close'] = $successfulReply($open())->count();

        return $counts;
    }

    /** ترتيب صفوف المهام بالأقرب استحقاقاً — لا N+1 في الجدول. */
    public static function taskListQuery(Builder $scoped): Builder
    {
        return $scoped->with(['opportunity.branch', 'assignee'])->orderBy('opportunity_tasks.due_at')->orderBy('opportunity_tasks.id');
    }
}
