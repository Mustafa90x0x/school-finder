<?php

namespace App\Services\Reports;

use App\Http\Controllers\ApplicationController;
use App\Models\AdsCampaign;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Capacity;
use App\Models\AcademicYear;
use App\Models\Fee;
use App\Models\FeeScheduleAmount;
use App\Models\FeeScheduleItem;
use App\Models\Inquiry;
use App\Models\Opportunity;
use App\Models\OpportunityTask;
use App\Models\RoleUser;
use App\Models\User;
use App\Models\Visit;
use App\Services\CampaignService;
use App\Services\FeeScheduleService;
use App\Services\TaskService;
use App\Services\SeatScreenService;
use App\Support\ReportFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * شاشات M08 كما في لوحة التصميم (ص 45–51) — تجميعات حقيقية من القاعدة، مقيّدة
 * بالمؤسسة ونطاق الفروع عبر ReportFilter.
 *
 * قواعد الشاشات (من نصوص التصميم نفسها):
 * - كل رقم بوحدته (حدث · فرصة · موعد · طلب)؛ لا تُجمع وحدات مختلفة.
 * - الأزمنة وسيط بين حدثين فعليين مسجلين (أعمدة التاريخ أو سجل التدقيق)؛ ما لا
 *   حدثين له لا يدخل الوسيط، وغياب أي زوج يُعرض «—» لا صفرًا.
 * - ما لا مصدر بيانات له في النظام (الظهور والجلسات على ملف المؤسسة) يُعرض
 *   «لم تصل بعد» ولا يُعرض صفرًا.
 * - «غير منسوب» فئة معلنة ولا تُوزع على المصادر أو الحملات.
 *
 * ReportService القائمة تبقى عقد واجهة /api/v1/reports كما هو؛ هذه الخدمة إضافة.
 */
class ReportInsightService
{
    /** الحالات التي تعني «مؤهلة أو أبعد» في مرحلة CRM. */
    public const QUALIFIED_STAGES = ['qualified', 'visit_booked', 'ready', 'converted'];

    /** حالات «قيد المراجعة» (الطلب أُرسل ولم يصدر قرار). */
    public const IN_REVIEW = ['docs_review', 'evaluation', 'interview'];

    /* ================================================================== */
    /* S01 نظرة عامة                                                        */
    /* ================================================================== */

    public function overview(ReportFilter $f): array
    {
        $newLeads = $this->leads($f)->count();
        $submitted = $this->apps($f)->where('status', '!=', 'draft')->count();
        $accepted = $this->apps($f, 'decided_at')->where('decision_type', 'accept')->count();
        $enrolled = $this->apps($f, $f->from || $f->to ? 'registered_at' : 'created_at')->where('status', 'enrolled')->count();

        return [
            'metrics' => [
                // لا مصدر بيانات لأحداث الظهور والجلسات في النظام: «لم تصل» لا صفر.
                'impressions' => null,
                'sessions' => null,
                'new_leads' => $newLeads,
                'submitted' => $submitted,
                'accepted' => $accepted,
                'enrolled' => $enrolled,
            ],
            'trend' => $this->monthlyTrend($f),
            'has_data' => $newLeads + $submitted + $accepted + $enrolled > 0,
            'computed_at' => now(),
        ];
    }

    /**
     * الاتجاه الشهري: فوج الفرص حسب شهر الإنشاء، وما بلغه الفوج نفسه حتى اليوم
     * (طلب مرسل · تسجيل). خمسة أشهر تنتهي بنهاية الفترة (أو الشهر الحالي).
     *
     * @return array<int, array<string, mixed>>
     */
    public function monthlyTrend(ReportFilter $f, int $months = 5): array
    {
        $end = ($f->to ?? now())->copy()->startOfMonth();
        $start = $end->copy()->subMonths($months - 1)->startOfMonth();

        if ($f->from && $f->from->copy()->startOfMonth()->gt($start)) {
            $start = $f->from->copy()->startOfMonth();
        }

        $base = fn () => $this->leadsNoRange($f)->whereBetween('opportunities.created_at', [$start, $end->copy()->endOfMonth()]);
        $month = $this->monthExpr('opportunities.created_at');

        $leads = $base()->selectRaw("$month as m, COUNT(*) as c")->groupBy(DB::raw($month))->pluck('c', 'm');

        $submitted = $base()
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('applications')
                ->whereColumn('applications.opportunity_id', 'opportunities.id')
                ->where('applications.status', '!=', 'draft'))
            ->selectRaw("$month as m, COUNT(*) as c")->groupBy(DB::raw($month))->pluck('c', 'm');

        $enrolled = $base()
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('applications')
                ->whereColumn('applications.opportunity_id', 'opportunities.id')
                ->where('applications.status', 'enrolled'))
            ->selectRaw("$month as m, COUNT(*) as c")->groupBy(DB::raw($month))->pluck('c', 'm');

        $rows = [];
        for ($cursor = $start->copy(); $cursor->lte($end); $cursor->addMonth()) {
            $key = $cursor->format('Y-m');
            $rows[] = [
                'month' => $key,
                'label' => $cursor->translatedFormat('F'),
                'leads' => (int) ($leads[$key] ?? 0),
                'submitted' => (int) ($submitted[$key] ?? 0),
                'enrolled' => (int) ($enrolled[$key] ?? 0),
            ];
        }

        $max = max(1, ...array_map(fn ($r) => $r['leads'], $rows ?: [['leads' => 0]]));

        return array_map(fn ($r) => $r + [
            'h_leads' => (int) round($r['leads'] / $max * 150),
            'h_submitted' => (int) round($r['submitted'] / $max * 150),
            'h_enrolled' => (int) round($r['enrolled'] / $max * 150),
        ], $rows);
    }

    /* ================================================================== */
    /* S02 مسار التحويل                                                     */
    /* ================================================================== */

    public function funnel(ReportFilter $f): array
    {
        $cohort = fn () => $this->leads($f);
        $leadCount = $cohort()->count();

        $qualified = $cohort()->whereIn('crm_stage', self::QUALIFIED_STAGES)->count();

        $visited = $cohort()->whereExists(fn ($q) => $q->selectRaw('1')->from('visits')
            ->whereColumn('visits.opportunity_id', 'opportunities.id')
            ->where('visits.status', 'completed')->where('visits.result', 'attended'))->count();

        $appsOfCohort = fn () => Application::query()
            ->where('applications.organization_id', $f->organizationId)
            ->whereIn('applications.opportunity_id', $cohort()->select('opportunities.id'));

        $started = $cohort()->whereExists(fn ($q) => $q->selectRaw('1')->from('applications')
            ->whereColumn('applications.opportunity_id', 'opportunities.id'))->count();
        $submitted = $appsOfCohort()->where('status', '!=', 'draft')->count();
        $accepted = $appsOfCohort()->where('decision_type', 'accept')->count();
        $enrolled = $appsOfCohort()->where('status', 'enrolled')->count();

        // المسار المباشر: نفس حساب «أثر الزيارة» في تقرير الزيارات (visitPathSplit).
        $split = $this->visitPathSplit($f);

        $medians = $this->funnelMedians($f);

        $pct = fn (int $n, int $d) => $d > 0 ? (int) round($n / $d * 100) : null;

        $steps = [
            ['key' => 'sessions', 'count' => null, 'pct' => null, 'base' => null, 'median' => null, 'no_source' => true],
            ['key' => 'leads', 'count' => $leadCount, 'pct' => null, 'base' => 'sessions', 'median' => null],
            ['key' => 'qualified', 'count' => $qualified, 'pct' => $pct($qualified, $leadCount), 'base' => 'leads', 'median' => $medians['qualified']],
            ['key' => 'visited', 'count' => $visited, 'pct' => $pct($visited, $leadCount), 'base' => 'leads', 'median' => $medians['visited']],
            ['key' => 'started', 'count' => $started, 'pct' => $pct($started, $leadCount), 'base' => 'leads', 'median' => $medians['started']],
            ['key' => 'submitted', 'count' => $submitted, 'pct' => $pct($submitted, $started), 'base' => 'started', 'median' => $medians['submitted']],
            ['key' => 'accepted', 'count' => $accepted, 'pct' => $pct($accepted, $submitted), 'base' => 'submitted', 'median' => $medians['accepted']],
            ['key' => 'enrolled', 'count' => $enrolled, 'pct' => $pct($enrolled, $accepted), 'base' => 'accepted', 'median' => $medians['enrolled']],
        ];

        return [
            'steps' => $steps,
            'direct' => [
                'started' => $started,
                'after_visit' => $split['visited_applied'],
                'without_visit' => $split['not_visited_applied'],
            ],
            'stalls' => $this->stalls($f),
            'has_data' => $leadCount > 0,
            'computed_at' => now(),
        ];
    }

    /**
     * وسيط الزمن بين حدثين مسجلين لكل خطوة (بالثواني)؛ null = لا أزواج.
     *
     * @return array<string, ?int>
     */
    private function funnelMedians(ReportFilter $f): array
    {
        $created = $this->leads($f)->pluck('created_at', 'id');

        if ($created->isEmpty()) {
            return array_fill_keys(['qualified', 'visited', 'started', 'submitted', 'accepted', 'enrolled'], null);
        }

        $ids = $this->leads($f)->select('opportunities.id');

        // أول انتقال إلى «مؤهلة أو أبعد» من سجل التدقيق.
        $qualifiedAt = [];
        AuditLog::where('organization_id', $f->organizationId)
            ->where('action', 'opportunity.stage_changed')
            ->where('entity_type', (new Opportunity)->getMorphClass())
            ->whereIn('entity_id', $this->leads($f)->selectRaw('CAST(opportunities.id AS CHAR)'))
            ->orderBy('created_at')
            ->get(['entity_id', 'new_values', 'created_at'])
            ->each(function ($log) use (&$qualifiedAt) {
                $stage = $log->new_values['crm_stage'] ?? null;
                if (in_array($stage, self::QUALIFIED_STAGES, true) && ! isset($qualifiedAt[(int) $log->entity_id])) {
                    $qualifiedAt[(int) $log->entity_id] = $log->created_at;
                }
            });

        $firstVisit = Visit::where('organization_id', $f->organizationId)
            ->whereIn('opportunity_id', $ids)
            ->where('status', 'completed')->where('result', 'attended')
            ->selectRaw('opportunity_id, MIN(scheduled_at) as at')->groupBy('opportunity_id')
            ->pluck('at', 'opportunity_id');

        $apps = Application::where('organization_id', $f->organizationId)
            ->whereIn('opportunity_id', $this->leads($f)->select('opportunities.id'))
            ->get(['id', 'opportunity_id', 'created_at', 'decided_at', 'decision_type', 'registered_at']);

        $statusTimes = $this->applicationStatusTimes($f->organizationId, $apps->pluck('id')->all());

        $pairs = ['qualified' => [], 'visited' => [], 'started' => [], 'submitted' => [], 'accepted' => [], 'enrolled' => []];

        foreach ($qualifiedAt as $oppId => $at) {
            if (isset($created[$oppId])) {
                $pairs['qualified'][] = $this->diff($created[$oppId], $at);
            }
        }

        foreach ($firstVisit as $oppId => $at) {
            if (isset($created[$oppId])) {
                $pairs['visited'][] = $this->diff($created[$oppId], $at);
            }
        }

        foreach ($apps->groupBy('opportunity_id') as $oppId => $group) {
            if (isset($created[$oppId])) {
                $pairs['started'][] = $this->diff($created[$oppId], $group->min('created_at'));
            }
        }

        foreach ($apps as $app) {
            $submittedAt = $statusTimes[$app->id]['submitted'] ?? null;
            if ($submittedAt) {
                $pairs['submitted'][] = $this->diff($app->created_at, $submittedAt);
            }
            if ($app->decision_type === 'accept' && $app->decided_at && $submittedAt) {
                $pairs['accepted'][] = $this->diff($submittedAt, $app->decided_at);
            }
            if ($app->registered_at && $app->decided_at) {
                $pairs['enrolled'][] = $this->diff($app->decided_at, $app->registered_at);
            }
        }

        return array_map(fn ($list) => self::median($list), $pairs);
    }

    /**
     * «أين تتوقف الفرص» — لقطة الآن داخل النطاق والمرشحات (لا الفترة).
     *
     * @return array<int, array<string, mixed>>
     */
    private function stalls(ReportFilter $f): array
    {
        $open = fn () => $this->leadsNoRange($f)->where('outcome', 'open');
        $dayAgo = now()->subDay();

        $noContact = $open()->where('crm_stage', 'new')->where('created_at', '<', $dayAgo)->count();

        $qualifiedNoApp = $open()->whereIn('crm_stage', ['qualified', 'visit_booked', 'ready'])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('applications')->whereColumn('applications.opportunity_id', 'opportunities.id'));
        $qualifiedCount = (clone $qualifiedNoApp)->count();
        $oldest = (clone $qualifiedNoApp)->min('created_at');

        $appsNow = fn () => $this->appsNoRange($f);
        $drafts = $appsNow()->where('status', 'draft')->count();

        $waitingDecision = $appsNow()->where(fn ($q) => $q->whereIn('status', ['submitted', ...self::IN_REVIEW])
            ->orWhere(fn ($q2) => $q2->where('status', 'decision')->whereNull('decision_type')));
        $waitingCount = (clone $waitingDecision)->count();
        $waitingMedian = self::median((clone $waitingDecision)->pluck('created_at')
            ->map(fn ($at) => $this->diff($at, now()))->all());

        $acceptedNotEnrolled = $appsNow()->where('decision_type', 'accept')->whereNotIn('status', ['enrolled', 'withdrawn']);
        $acceptedCount = (clone $acceptedNotEnrolled)->count();
        $activeHolds = (clone $acceptedNotEnrolled)->where('seat_hold_until', '>', now());
        $holdCount = (clone $activeHolds)->count();
        $nextExpiry = (clone $activeHolds)->min('seat_hold_until');

        return [
            ['key' => 'no_contact', 'count' => $noContact, 'detail' => ['no_contact'], 'link' => ['leads.index', ['tab' => 'all', 'crm_stage' => 'new', 'outcome' => 'open'], 'M02']],
            ['key' => 'qualified_no_app', 'count' => $qualifiedCount,
                'detail' => $oldest ? ['longest_wait', ['duration' => self::formatDays($this->diff($oldest, now()))]] : ['none'],
                'link' => ['leads.index', ['tab' => 'all', 'view' => 'qualified'], 'M02']],
            ['key' => 'drafts', 'count' => $drafts, 'detail' => ['drafts'], 'link' => ['applications.index', ['status' => 'draft'], 'M04']],
            ['key' => 'awaiting_decision', 'count' => $waitingCount,
                'detail' => $waitingMedian !== null ? ['median_wait', ['duration' => self::formatDays($waitingMedian)]] : ['none'],
                'link' => ['applications.index', ['status' => 'awaiting_decision'], 'M04']],
            ['key' => 'accepted_not_enrolled', 'count' => $acceptedCount,
                'detail' => $holdCount > 0
                    ? ['holds', ['count' => $holdCount, 'date' => Carbon::parse($nextExpiry)->translatedFormat('j F Y')]]
                    : ['no_holds'],
                'link' => ['applications.index', ['status' => 'accepted'], 'M04']],
        ];
    }

    /* ================================================================== */
    /* S03 المصادر والحملات                                                 */
    /* ================================================================== */

    public function sources(ReportFilter $f): array
    {
        $rows = $this->leads($f)
            ->selectRaw('source, COUNT(*) as leads, SUM(CASE WHEN campaign_id IS NOT NULL THEN 1 ELSE 0 END) as attributed')
            ->groupBy('source')
            ->get()
            ->keyBy('source');

        $ids = fn () => $this->leads($f)->select('opportunities.id');

        $apps = Application::query()
            ->join('opportunities', 'opportunities.id', '=', 'applications.opportunity_id')
            ->where('applications.organization_id', $f->organizationId)
            ->whereIn('opportunities.id', $ids())
            ->selectRaw('opportunities.source as source')
            ->selectRaw("SUM(CASE WHEN applications.status != 'draft' THEN 1 ELSE 0 END) as submitted")
            ->selectRaw("SUM(CASE WHEN applications.status = 'enrolled' THEN 1 ELSE 0 END) as enrolled")
            ->groupBy('opportunities.source')
            ->get()->keyBy('source');

        $visits = Visit::query()
            ->join('opportunities', 'opportunities.id', '=', 'visits.opportunity_id')
            ->where('visits.organization_id', $f->organizationId)
            ->whereIn('opportunities.id', $ids())
            ->where('visits.status', 'completed')->where('visits.result', 'attended')
            ->selectRaw('opportunities.source as source, COUNT(*) as done')
            ->groupBy('opportunities.source')
            ->pluck('done', 'source');

        $list = $rows->map(function ($row, $source) use ($apps, $visits) {
            $leads = (int) $row->leads;
            $submitted = (int) ($apps[$source]->submitted ?? 0);

            return [
                'key' => (string) $source,
                'label' => __('messages.leads.channels.'.$source),
                'leads' => $leads,
                'attributed' => (int) $row->attributed,
                'funded' => (int) $row->attributed > 0,
                'submitted' => $submitted,
                'enrolled' => (int) ($apps[$source]->enrolled ?? 0),
                'visits_done' => (int) ($visits[$source] ?? 0),
                'conversion' => $leads > 0 ? (int) round($submitted / $leads * 100) : null,
            ];
        })->sortByDesc('leads')->values();

        $totalLeads = (int) $list->sum('leads');
        $totalSubmitted = (int) $list->sum('submitted');

        $best = $list->filter(fn ($r) => $r['conversion'] !== null)->sortByDesc('conversion')->first();
        $biggest = $list->first();

        $orgLeads = Opportunity::where('organization_id', $f->organizationId)
            ->whereIn('branch_id', $f->branchIds ?? Branch::where('organization_id', $f->organizationId)->pluck('id'))
            ->count();

        return [
            'rows' => $list->all(),
            'totals' => [
                'leads' => $totalLeads,
                'submitted' => $totalSubmitted,
                'enrolled' => (int) $list->sum('enrolled'),
                'conversion' => $totalLeads > 0 ? (int) round($totalSubmitted / $totalLeads * 100) : null,
            ],
            'unattributed' => $this->leads($f)->whereNull('campaign_id')->count(),
            'scope_leads' => $orgLeads,
            'quality' => [
                'best_conversion' => $best,
                'biggest' => $biggest,
                'any_funded' => $list->contains(fn ($r) => $r['funded']),
            ],
            'campaigns' => $this->campaignRows($f),
            'has_data' => $totalLeads > 0,
            'computed_at' => now(),
        ];
    }

    /**
     * الحملات المعروضة (لا المسودات) بما نُسب إليها داخل النطاق والفترة.
     *
     * @return array<int, array<string, mixed>>
     */
    private function campaignRows(ReportFilter $f): array
    {
        $campaigns = AdsCampaign::where('organization_id', $f->organizationId)
            ->where('status', '!=', 'draft')
            ->when($f->campaignId, fn ($q) => $q->whereKey($f->campaignId))
            ->orderByDesc('id')->get();

        $tally = $this->leads($f)->whereNotNull('campaign_id')
            ->selectRaw('campaign_id, COUNT(*) as leads')
            ->groupBy('campaign_id')->pluck('leads', 'campaign_id');

        $apps = Application::query()
            ->join('opportunities', 'opportunities.id', '=', 'applications.opportunity_id')
            ->whereIn('opportunities.id', $this->leads($f)->whereNotNull('campaign_id')->select('opportunities.id'))
            ->selectRaw('opportunities.campaign_id as campaign_id')
            ->selectRaw("SUM(CASE WHEN applications.status != 'draft' THEN 1 ELSE 0 END) as submitted")
            ->selectRaw("SUM(CASE WHEN applications.status = 'enrolled' THEN 1 ELSE 0 END) as enrolled")
            ->groupBy('opportunities.campaign_id')->get()->keyBy('campaign_id');

        return $campaigns->map(function (AdsCampaign $c) use ($tally, $apps) {
            $leads = (int) ($tally[$c->id] ?? 0);
            $submitted = (int) ($apps[$c->id]->submitted ?? 0);

            return [
                'id' => $c->id,
                'name' => $c->name,
                'status_label' => CampaignService::statusLabel($c->status),
                'status_color' => $c->status_color,
                'package' => $c->package,
                'package_label' => filled($c->package) ? __('messages.campaigns.packages.'.$c->package.'.name') : null,
                'leads' => $leads,
                'submitted' => $submitted,
                'enrolled' => (int) ($apps[$c->id]->enrolled ?? 0),
                'conversion' => $leads > 0 ? (int) round($submitted / $leads * 100) : null,
            ];
        })->values()->all();
    }

    /* ================================================================== */
    /* S04 فريق القبول                                                       */
    /* ================================================================== */

    /**
     * @param  int|null  $onlyUserId  عضو بلا صلاحية إدارية يرى صفّه فقط.
     */
    public function team(ReportFilter $f, ?int $onlyUserId = null): array
    {
        // أول استجابة: من دخول الفرصة إلى أول رد صادر ناجح (رسالة فاشلة لا تحققها).
        $leads = $this->leads($f)->get(['id', 'assigned_to', 'created_at', 'outcome']);
        $firstReply = Inquiry::where('organization_id', $f->organizationId)
            ->whereIn('opportunity_id', $this->leads($f)->select('opportunities.id'))
            ->where('direction', 'out')->where('status', '!=', 'failed')
            ->selectRaw('opportunity_id, MIN(created_at) as at')->groupBy('opportunity_id')
            ->pluck('at', 'opportunity_id');

        $responses = [];
        foreach ($leads as $lead) {
            if ($lead->assigned_to && isset($firstReply[$lead->id])) {
                $responses[(int) $lead->assigned_to][] = $this->diff($lead->created_at, $firstReply[$lead->id]);
            }
        }

        // عبء العمل: فرص مفتوحة مسندة الآن (لقطة، داخل النطاق والمرشحات بلا الفترة).
        $workload = $this->leadsNoRange($f)->where('outcome', 'open')
            ->selectRaw('assigned_to, COUNT(*) as c')->groupBy('assigned_to')->get()
            ->keyBy(fn ($r) => (string) ($r->assigned_to ?? ''));

        $taskScope = fn () => OpportunityTask::where('organization_id', $f->organizationId)
            ->whereIn('opportunity_id', $this->leadsNoRange($f)->select('opportunities.id'));

        $overdue = $taskScope()->whereIn('status', TaskService::activeStatuses())->where('due_at', '<', now())
            ->selectRaw('assigned_to, COUNT(*) as c')->groupBy('assigned_to')->pluck('c', 'assigned_to');

        $done = $taskScope()->where('status', 'done')
            ->when($f->from || $f->to, fn ($q) => $q->whereBetween('completed_at', [
                $f->from ?? Carbon::create(1970), $f->to ?? now()->addYears(50),
            ]))
            ->selectRaw('assigned_to, COUNT(*) as c')->groupBy('assigned_to')->pluck('c', 'assigned_to');

        $members = User::where('organization_id', $f->organizationId)
            ->where('is_active', true)
            ->when($onlyUserId, fn ($q) => $q->whereKey($onlyUserId))
            ->orderBy('name')->get(['id', 'name']);

        $branchNames = Branch::where('organization_id', $f->organizationId)->pluck('name', 'id');
        $scopes = RoleUser::where('organization_id', $f->organizationId)
            ->whereIn('user_id', $members->pluck('id'))->get(['user_id', 'branch_scope'])->groupBy('user_id');

        $rows = $members->map(function (User $u) use ($workload, $responses, $overdue, $done, $scopes, $branchNames) {
            $all = false;
            $ids = [];
            foreach ($scopes->get($u->id, collect()) as $ru) {
                $scope = $ru->branch_scope;
                if ($scope === null) {
                    $all = true;
                } else {
                    $ids = array_merge($ids, array_map('intval', (array) (is_string($scope) ? json_decode($scope, true) : $scope)));
                }
            }

            return [
                'id' => $u->id,
                'name' => $u->name,
                'branch' => $all ? __('m08.filters.all_branches')
                    : (collect(array_unique($ids))->map(fn ($id) => $branchNames[$id] ?? null)->filter()->implode('، ') ?: '—'),
                'workload' => (int) ($workload[(string) $u->id]->c ?? 0),
                'median_response' => self::median($responses[$u->id] ?? []),
                'unassigned' => 0,
                'overdue' => (int) ($overdue[$u->id] ?? 0),
                'done' => (int) ($done[$u->id] ?? 0),
            ];
        })->values();

        // التوزيع على الشرائح الزمنية: كل الفرص المسندة التي لها استجابة.
        $all = collect($responses)->when($onlyUserId, fn ($c) => $c->only([$onlyUserId]))->flatten()->all();
        $buckets = ['lt1h' => 0, '1to4h' => 0, '4to24h' => 0, 'gt1d' => 0];
        foreach ($all as $s) {
            $key = match (true) {
                $s < 3600 => 'lt1h',
                $s < 4 * 3600 => '1to4h',
                $s < 24 * 3600 => '4to24h',
                default => 'gt1d',
            };
            $buckets[$key]++;
        }
        $responded = count($all);
        $maxBucket = max(1, ...array_values($buckets));

        $unassignedOpen = (int) ($workload['']->c ?? 0);

        // تجاوزت يومًا بلا رد: محادثات تنتظرنا منذ أكثر من يوم.
        $waitingOverDay = Inquiry::where('organization_id', $f->organizationId)
            ->whereNull('parent_id')->where('direction', 'in')
            ->whereIn('processing_status', ['new', 'in_progress'])
            ->where('created_at', '<', now()->subDay())
            ->whereIn('opportunity_id', $this->leadsNoRange($f)->select('opportunities.id'))
            ->count();

        return [
            'rows' => $rows->all(),
            'unassigned' => $onlyUserId ? null : [
                'workload' => $unassignedOpen,
                'unassigned' => $unassignedOpen,
            ],
            'buckets' => collect($buckets)->map(fn ($c) => [
                'count' => $c,
                'pct' => $responded > 0 ? (int) round($c / $responded * 100) : 0,
                'width' => round($c / $maxBucket * 100, 2),
            ])->all(),
            'responded' => $responded,
            'attention' => [
                'unassigned' => $unassignedOpen,
                'waiting_over_day' => $waitingOverDay,
                'overdue' => (int) ($onlyUserId ? ($overdue[$onlyUserId] ?? 0) : $overdue->sum()),
            ],
            'own_only' => $onlyUserId !== null,
            'has_data' => $leads->isNotEmpty() || $workload->sum('c') > 0,
            'computed_at' => now(),
        ];
    }

    /* ================================================================== */
    /* S05 الزيارات                                                          */
    /* ================================================================== */

    public function visits(ReportFilter $f, int $cancellationHours = 24): array
    {
        $q = fn () => $this->visitsQuery($f);

        $byDisplay = $q()->selectRaw(
            "SUM(CASE WHEN status = 'scheduled' AND confirmed_at IS NULL THEN 1 ELSE 0 END) as booked,"
            ." SUM(CASE WHEN status = 'scheduled' AND confirmed_at IS NOT NULL THEN 1 ELSE 0 END) as confirmed,"
            ." SUM(CASE WHEN status = 'completed' AND (result IS NULL OR result != 'no_show') THEN 1 ELSE 0 END) as done,"
            ." SUM(CASE WHEN status = 'completed' AND result = 'no_show' THEN 1 ELSE 0 END) as no_show,"
            ." SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,"
            .' COUNT(*) as total,'
            .' COUNT(DISTINCT opportunity_id) as opps'
        )->first();

        $counts = [];
        foreach (['booked', 'confirmed', 'done', 'no_show', 'cancelled'] as $k) {
            $counts[$k] = (int) ($byDisplay->{$k} ?? 0);
        }

        $doneOpps = $q()->where('status', 'completed')->where(fn ($w) => $w->whereNull('result')->orWhere('result', '!=', 'no_show'))
            ->distinct()->count('opportunity_id');

        // أثر الزيارة: الوحدة «فرصة» — فوج الفرص المنشأة في الفترة (نفس حساب «المسار المباشر»).
        $split = $this->visitPathSplit($f);
        $visited = $split['visited'];
        $visitedApplied = $split['visited_applied'];
        $notVisited = $split['not_visited'];
        $notVisitedApplied = $split['not_visited_applied'];
        $total = $split['total'];

        // الطلب على المواعيد: أكثر الأيام والساعات حجزًا (بلا الملغاة).
        $times = $q()->where('status', '!=', 'cancelled')->pluck('scheduled_at');
        $byDay = $times->countBy(fn ($t) => Carbon::parse($t)->dayOfWeek)->sortDesc();
        $byHour = $times->countBy(fn ($t) => intdiv((int) Carbon::parse($t)->format('G'), 2) * 2)->sortDesc();

        $topDays = $byDay->isEmpty() ? [] : $byDay->filter(fn ($c) => $c === $byDay->first())->keys()->take(2)
            ->map(fn ($d) => Carbon::now()->startOfWeek(Carbon::SUNDAY)->addDays($d)->translatedFormat('l'))->all();
        $topHour = $byHour->isEmpty() ? null : (int) $byHour->keys()->first();

        $finished = $counts['done'] + $counts['no_show'];

        $lateCancels = $q()->where('status', 'cancelled')
            ->whereRaw($this->hoursBeforeExpr('updated_at', 'scheduled_at').' < ?', [$cancellationHours])
            ->count();

        $past = $q()->where('scheduled_at', '<', now())->where('status', '!=', 'cancelled');
        $pastCount = (clone $past)->count();
        $withResult = (clone $past)->where('status', 'completed')->whereNotNull('result')->count();

        return [
            'counts' => $counts,
            'total' => (int) ($byDisplay->total ?? 0),
            'done_opps' => $doneOpps,
            'impact' => [
                'visited' => $visited,
                'visited_applied' => $visitedApplied,
                'visited_pct' => $visited > 0 ? (int) round($visitedApplied / $visited * 100) : null,
                'not_visited' => $notVisited,
                'not_visited_applied' => $notVisitedApplied,
                'not_visited_pct' => $notVisited > 0 ? (int) round($notVisitedApplied / $notVisited * 100) : null,
                'max' => max(1, $visited, $notVisited),
            ],
            'demand' => [
                'top_days' => $topDays,
                'top_hour' => $topHour,
            ],
            'quality' => [
                'no_show_pct' => $finished > 0 ? (int) round($counts['no_show'] / $finished * 100) : null,
                'late_cancels' => $lateCancels,
                'cancellation_hours' => $cancellationHours,
                'with_result' => $withResult,
                'past' => $pastCount,
            ],
            'has_data' => (int) ($byDisplay->total ?? 0) > 0 || $total > 0,
            'computed_at' => now(),
        ];
    }

    /* ================================================================== */
    /* S06 القبول والتسجيل                                                   */
    /* ================================================================== */

    public function admissions(ReportFilter $f): array
    {
        // لقطة حالات في لحظة العرض: كل طلب يظهر في حالته الحالية فقط.
        $states = [
            'draft' => fn ($q) => $q->where('status', 'draft'),
            'submitted' => fn ($q) => $q->where('status', 'submitted'),
            'needs_completion' => fn ($q) => ApplicationController::applyListStatus($q, 'needs_completion'),
            'in_review' => fn ($q) => $q->whereIn('status', self::IN_REVIEW),
            'processed' => fn ($q) => $q->where('status', 'decision')->whereNull('decision_type'),
            'accepted' => fn ($q) => $q->where('decision_type', 'accept')->whereNotIn('status', ['enrolled', 'withdrawn']),
            'waitlist' => fn ($q) => $q->where('decision_type', 'waitlist')->where('status', '!=', 'withdrawn'),
            'rejected' => fn ($q) => $q->where('decision_type', 'reject')->where('status', '!=', 'withdrawn'),
            'withdrawn' => fn ($q) => $q->where('status', 'withdrawn'),
            'enrolled' => fn ($q) => $q->where('status', 'enrolled'),
        ];

        $counts = [];
        foreach ($states as $key => $apply) {
            $counts[$key] = $apply($this->apps($f))->count();
        }

        $apps = $this->apps($f)->where('status', '!=', 'draft')
            ->get(['id', 'decided_at', 'registered_at']);
        $times = $this->applicationStatusTimes($f->organizationId, $apps->pluck('id')->all());

        $steps = ['to_review' => [], 'docs_review' => [], 'to_decision' => [], 'to_enroll' => []];
        foreach ($apps as $app) {
            $t = $times[$app->id] ?? [];
            if (isset($t['submitted'], $t['docs_review'])) {
                $steps['to_review'][] = $this->diff($t['submitted'], $t['docs_review']);
            }
            $afterDocs = collect([$t['evaluation'] ?? null, $t['interview'] ?? null, $t['decision'] ?? null])->filter()->min();
            if (isset($t['docs_review']) && $afterDocs) {
                $steps['docs_review'][] = $this->diff($t['docs_review'], $afterDocs);
            }
            if (isset($t['decision']) && $app->decided_at) {
                $steps['to_decision'][] = $this->diff($t['decision'], $app->decided_at);
            }
            if ($app->decided_at && $app->registered_at) {
                $steps['to_enroll'][] = $this->diff($app->decided_at, $app->registered_at);
            }
        }

        $medians = array_map(fn ($l) => self::median($l), $steps);
        $maxDays = max(1, ...array_map(fn ($m) => $m === null ? 0 : $m / 86400, array_values($medians)));

        $acceptedAll = $this->apps($f)->where('decision_type', 'accept');
        $acceptedTotal = (clone $acceptedAll)->count();
        $registered = (clone $acceptedAll)->where('status', 'enrolled')->count();
        $lost = (clone $acceptedAll)->where(fn ($q) => $q->where('status', 'withdrawn')->orWhereNotNull('hold_expired_at'))
            ->where('status', '!=', 'enrolled')->count();

        $missingDocs = ApplicationDocument::query()
            ->whereIn('application_id', $this->apps($f)->whereNotIn('status', ['draft', 'enrolled', 'withdrawn'])->select('id'))
            ->where('required', true)->whereIn('status', ['missing', 'rejected'])
            ->distinct()->count('application_id');

        return [
            'counts' => $counts,
            'steps' => collect($medians)->map(fn ($m) => [
                'median' => $m,
                'days' => $m === null ? null : (int) round($m / 86400),
                'width' => $m === null ? 0 : round(($m / 86400) / $maxDays * 100, 2),
            ])->all(),
            'to_enrollment' => [
                'accepted' => $acceptedTotal,
                'registered' => $registered,
                'pending' => max(0, $acceptedTotal - $registered - $lost),
                'lost' => $lost,
            ],
            'incomplete' => [
                'missing_docs' => $missingDocs,
            ],
            'has_data' => array_sum($counts) > 0,
            'computed_at' => now(),
        ];
    }

    /* ================================================================== */
    /* S07 المقاعد والرسوم                                                   */
    /* ================================================================== */

    public function seats(ReportFilter $f): array
    {
        $capQuery = fn () => $f->applyTo(Capacity::where('organization_id', $f->organizationId), 'branch_id', null, hasAcademicYear: true);
        $capacity = $capQuery()->selectRaw('grade, SUM(approved) as approved')->groupBy('grade')->pluck('approved', 'grade');
        // مرحلة كل صف — للترتيب بنفس ترتيب مصفوفة المقاعد (المرحلة ثم رتبة الصف).
        $stages = $capQuery()->selectRaw('grade, MIN(stage) as stage')->groupBy('grade')->pluck('stage', 'grade');

        $appsNoRange = fn () => $f->applyTo(Application::where('organization_id', $f->organizationId), 'branch_id', null, hasAcademicYear: true);

        $enrolled = $appsNoRange()->where('status', 'enrolled')
            ->selectRaw('grade, COUNT(*) as c')->groupBy('grade')->pluck('c', 'grade');

        // نفس تعريف SeatService: قرار قبول لم يُسجَّل وحجزه لم ينتهِ.
        $holds = $appsNoRange()->where('status', 'decision')->where('decision_type', 'accept')
            ->where('seat_hold_until', '>', now())
            ->selectRaw('grade, COUNT(*) as c')->groupBy('grade')->pluck('c', 'grade');

        $rows = $capacity->map(function ($approved, $grade) use ($enrolled, $holds) {
            $approved = (int) $approved;
            $enr = (int) ($enrolled[$grade] ?? 0);
            $hold = (int) ($holds[$grade] ?? 0);

            return [
                'grade' => (string) $grade,
                'approved' => $approved,
                'enrolled' => $enr,
                'holds' => $hold,
                'available' => $approved - $enr - $hold,
                'w_enrolled' => $approved > 0 ? round(min(100, $enr / $approved * 100), 2) : 0,
                'w_holds' => $approved > 0 ? round(min(100, $hold / $approved * 100), 2) : 0,
            ];
        })->sortBy(fn ($r, $grade) => SeatScreenService::gradeSortKey($stages[$grade] ?? null, (string) $grade))->values();

        $sorted = $rows->sortByDesc('available');

        $soon = $appsNoRange()->where('status', 'decision')->where('decision_type', 'accept')
            ->whereBetween('seat_hold_until', [now(), now()->addDays(3)])->count();

        $fees = $f->applyTo(Fee::where('organization_id', $f->organizationId), 'branch_id', null, hasAcademicYear: true)
            ->where('active', true)
            ->with(['branch:id,name', 'academicYear:id,name'])
            ->orderBy('kind')->orderBy('grade')->get()
            ->map(fn (Fee $fee) => [
                'name' => $fee->name,
                'amount' => (float) $fee->amount,
                'kind' => (string) $fee->kind,
                'kind_label' => $fee->kind_label,
                'grade' => $fee->grade,
                'branch' => $fee->branch?->name,
                'year' => $fee->academicYear?->name,
            ])->all();

        return [
            'rows' => $rows->all(),
            'highest' => $sorted->first(),
            'lowest' => $rows->count() > 1 ? $sorted->last() : null,
            'holds_expiring' => $soon,
            'fees' => $fees,
            'fee_schedule' => $schedule = $this->feeScheduleRows($f),
            'has_data' => $rows->isNotEmpty() || $fees !== [] || ($schedule['items'] ?? []) !== [],
            'computed_at' => now(),
        ];
    }

    /**
     * دليل الرسوم المعتمد (M05) للعام المرشَّح أو العام الحالي: البند والمبلغ والدورية والنطاق.
     * البند الذي يختلف حسب الصف يُعرض مدى مبالغه داخل فروع النطاق فقط.
     * null = لا إصدار معتمد لذلك العام؛ تعرض الشاشة جدول الرسوم القديم بعمود «النوع».
     *
     * @return array{label: string, items: array<int, array<string, mixed>>}|null
     */
    private function feeScheduleRows(ReportFilter $f): ?array
    {
        $yearId = $f->academicYearId ?? AcademicYear::where('organization_id', $f->organizationId)
            ->where('is_current', true)->value('id');

        $schedule = $yearId ? FeeScheduleService::currentApproved($f->organizationId, (int) $yearId) : null;

        if ($schedule === null) {
            return null;
        }

        $schedule->load(['academicYear:id,name', 'items' => fn ($q) => $q->orderBy('sort')->orderBy('id')]);

        $items = $schedule->items->map(function (FeeScheduleItem $item) use ($f) {
            $min = $max = $item->amount !== null ? (float) $item->amount : null;

            if ($item->variesByGrade()) {
                $range = $f->applyTo(FeeScheduleAmount::where('fee_schedule_item_id', $item->id), 'branch_id', null, hasAcademicYear: false)
                    ->selectRaw('MIN(amount) as lo, MAX(amount) as hi')->first();
                $min = $range?->lo !== null ? (float) $range->lo : null;
                $max = $range?->hi !== null ? (float) $range->hi : null;
            }

            return [
                'name' => $item->name,
                'amount_min' => $min,
                'amount_max' => $max,
                'periodicity' => (string) $item->periodicity,
                'periodicity_label' => __('m05.fees.periodicity.'.$item->periodicity),
                'scope' => (string) $item->scope,
                'scope_label' => $item->scope_note ?: __('m05.fees.scope.'.$item->scope),
                'mandatory' => (bool) $item->mandatory,
            ];
        })->values()->all();

        return ['label' => FeeScheduleService::label($schedule), 'items' => $items];
    }

    /* ================================================================== */
    /* أدوات                                                                 */
    /* ================================================================== */

    /**
     * تقسيم فوج الفرص حسب الزيارة والوصول للتقديم — حساب واحد يشترك فيه
     * «المسار المباشر» (مسار التحويل) و«أثر الزيارة على المسار» (الزيارات).
     * زارت = لها زيارة تمت بحضور مسجل؛ وصلت للتقديم = لها طلب (بدأ التقديم).
     *
     * @return array{total: int, visited: int, visited_applied: int, not_visited: int, not_visited_applied: int, started: int}
     */
    public function visitPathSplit(ReportFilter $f): array
    {
        $cohort = fn () => $this->leads($f);
        $hasVisit = fn ($qq) => $qq->whereExists(fn ($v) => $v->selectRaw('1')->from('visits')
            ->whereColumn('visits.opportunity_id', 'opportunities.id')
            ->where('visits.status', 'completed')->where('visits.result', 'attended'));
        $hasApp = fn ($qq) => $qq->whereExists(fn ($a) => $a->selectRaw('1')->from('applications')
            ->whereColumn('applications.opportunity_id', 'opportunities.id'));

        $total = $cohort()->count();
        $visited = $hasVisit($cohort())->count();
        $started = $hasApp($cohort())->count();
        $visitedApplied = $hasApp($hasVisit($cohort()))->count();

        return [
            'total' => $total,
            'visited' => $visited,
            'visited_applied' => $visitedApplied,
            'not_visited' => $total - $visited,
            'not_visited_applied' => $started - $visitedApplied,
            'started' => $started,
        ];
    }

    /** @return Builder<Opportunity> فوج الفرص: المنشأة داخل الفترة. */
    public function leads(ReportFilter $f): Builder
    {
        return $f->applyTo(Opportunity::where('opportunities.organization_id', $f->organizationId),
            'opportunities.branch_id', 'opportunities.created_at', hasAcademicYear: true, hasCampaign: true);
    }

    /** @return Builder<Opportunity> نفس المرشحات بلا الفترة (لقطة الآن). */
    public function leadsNoRange(ReportFilter $f): Builder
    {
        return $f->applyTo(Opportunity::where('opportunities.organization_id', $f->organizationId),
            'opportunities.branch_id', null, hasAcademicYear: true, hasCampaign: true);
    }

    /** @return Builder<Application> */
    public function apps(ReportFilter $f, string $rangeColumn = 'created_at'): Builder
    {
        $q = $f->applyTo(Application::where('applications.organization_id', $f->organizationId),
            'applications.branch_id', 'applications.'.$rangeColumn, hasAcademicYear: true);

        return $f->campaignId
            ? $q->whereIn('applications.opportunity_id', Opportunity::where('campaign_id', $f->campaignId)->select('id'))
            : $q;
    }

    /** @return Builder<Application> */
    private function appsNoRange(ReportFilter $f): Builder
    {
        $q = $f->applyTo(Application::where('applications.organization_id', $f->organizationId),
            'applications.branch_id', null, hasAcademicYear: true);

        return $f->campaignId
            ? $q->whereIn('applications.opportunity_id', Opportunity::where('campaign_id', $f->campaignId)->select('id'))
            : $q;
    }

    /** @return Builder<Visit> */
    private function visitsQuery(ReportFilter $f): Builder
    {
        return $f->applyTo(Visit::where('visits.organization_id', $f->organizationId),
            'visits.branch_id', 'visits.scheduled_at', hasAcademicYear: false);
    }

    /**
     * أول وقت دخل فيه كل طلب كل حالة — من سجل التدقيق (application.status).
     *
     * @param  array<int, int>  $ids
     * @return array<int, array<string, Carbon>>
     */
    public function applicationStatusTimes(int $orgId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            AuditLog::where('organization_id', $orgId)
                ->where('action', 'application.status')
                ->where('entity_type', (new Application)->getMorphClass())
                ->whereIn('entity_id', array_map('strval', $chunk))
                ->orderBy('created_at')->orderBy('id')
                ->get(['entity_id', 'old_values', 'created_at'])
                ->each(function ($log) use (&$out) {
                    $to = $log->old_values['new'] ?? null;
                    $id = (int) $log->entity_id;
                    if ($to && ! isset($out[$id][$to])) {
                        $out[$id][$to] = $log->created_at;
                    }
                });
        }

        return $out;
    }

    private function diff($from, $to): int
    {
        return max(0, Carbon::parse($to)->getTimestamp() - Carbon::parse($from)->getTimestamp());
    }

    /** @param  array<int, int>  $values */
    public static function median(array $values): ?int
    {
        if ($values === []) {
            return null;
        }

        sort($values);
        $n = count($values);
        $mid = intdiv($n, 2);

        return $n % 2 ? (int) $values[$mid] : (int) round(($values[$mid - 1] + $values[$mid]) / 2);
    }

    /** «يوم واحد» · «يومان» · «3 أيام» · «20 يومًا» · «100 يوم» · «أقل من يوم». */
    public static function formatDays(?int $seconds): string
    {
        if ($seconds === null) {
            return '—';
        }

        $days = (int) round($seconds / 86400);

        return $days === 0 ? __('m08.duration.under_day') : self::dayCount($days);
    }

    /** عدد الأيام بتمييز عربي صحيح: 1 واحد، 2 مثنى، 3–10 جمع، 11–99 مفرد منصوب، والمئات مفرد مجرور. */
    public static function dayCount(int $days): string
    {
        $tail = $days % 100;

        return match (true) {
            $days === 1 => __('m08.duration.one_day'),
            $days === 2 => __('m08.duration.two_days'),
            $tail >= 3 && $tail <= 10 => __('m08.duration.days_few', ['n' => $days]),
            $tail >= 11 => __('m08.duration.days_acc', ['n' => $days]),
            default => __('m08.duration.days', ['n' => $days]),
        };
    }

    /** «2 س 40 د»؛ ومن يومين فأكثر «9 أيام» أو «9 أيام و3 س». */
    public static function formatHm(?int $seconds): string
    {
        if ($seconds === null) {
            return '—';
        }

        if ($seconds >= 48 * 3600) {
            $h = intdiv($seconds % 86400, 3600);
            $days = self::dayCount(intdiv($seconds, 86400));

            return $h > 0 ? __('m08.duration.dh', ['days' => $days, 'h' => $h]) : $days;
        }

        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);

        return $h > 0 ? __('m08.duration.hm', ['h' => $h, 'm' => $m]) : __('m08.duration.m', ['m' => $m]);
    }

    private function monthExpr(string $column): string
    {
        return match (DB::connection()->getDriverName()) {
            'sqlite' => "strftime('%Y-%m', $column)",
            'pgsql' => "to_char($column, 'YYYY-MM')",
            default => "DATE_FORMAT($column, '%Y-%m')",
        };
    }

    /** عدد الساعات بين عمودين (الثاني − الأول). */
    private function hoursBeforeExpr(string $earlier, string $later): string
    {
        return match (DB::connection()->getDriverName()) {
            'sqlite' => "((julianday($later) - julianday($earlier)) * 24)",
            'pgsql' => "(EXTRACT(EPOCH FROM ($later - $earlier)) / 3600)",
            default => "TIMESTAMPDIFF(HOUR, $earlier, $later)",
        };
    }

    /** @return Collection<int, mixed> */
    public static function feeKinds(): Collection
    {
        return collect(config('schoolfinder.seats.fee_kinds', []));
    }
}
