<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\AdsCampaign;
use App\Models\Application;
use App\Models\Branch;
use App\Models\Capacity;
use App\Models\Inquiry;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\Visit;
use App\Support\ReportFilter;
use Illuminate\Database\Eloquent\Builder;

/**
 * التقارير والتحليلات M08 — نظرة عامة، مسار التحويل، المصادر، الفرص،
 * الطلبات والقبول، الزيارات، المقاعد، الحملات.
 * قواعد المرجع: أرقام الحملات لا تُعرض إلا بنموذج إسناد؛ «غير منسوب»
 * يُقرأ كما هو ولا يُوزَّع تلقائياً على الحملات (M07 S03 / M08 S03)؛
 * الأحداث خارج نطاق المستخدم لا تُخلط بالتجميع الحقيقي.
 */
class ReportService
{
    /** تبويبات التقارير الثمانية بالترتيب المرجعي. */
    public static function tabs(): array
    {
        return ['overview', 'funnel', 'sources', 'opportunities', 'applications', 'visits', 'capacity', 'campaigns'];
    }

    /* ------------------------------------------------------------------ */
    /* نظرة عامة */
    /* ------------------------------------------------------------------ */

    public function overview(ReportFilter $filter): array
    {
        $terminal = OpportunityService::terminalStages();
        $leadsQuery = fn () => $this->leadsQuery($filter);

        $leads = $leadsQuery()->count();

        $pipeline = $leadsQuery()->whereNotIn('status', $terminal)->count();

        // المراحل التي تعني «تقدّم للطلب» صريحة لا مقطوعة بموضع:
        // كان array_slice(..., 3) يعتمد على ترتيب المصفوفة، فأي
        // إعادة ترتيب أو إدراج مرحلة يغيّر الرقم بصمت.
        $applied = $leadsQuery()
            ->whereIn('status', ['applied', 'decision', 'enrolled', 'rejected'])
            ->count();

        $enrolled = $leadsQuery()->where('status', 'enrolled')->count();
        $attributed = $leadsQuery()->whereNotNull('campaign_id')->count();
        $unattributed = $leads - $attributed;

        // الحملات كيان على مستوى المؤسسة لا فرع: لا branch_id لها،
        // فلا يدخلها تقييد النطاق. عدّاد «الحملات النشطة» مؤسسي
        // بالتصميم، أما ما يُنسب منها إلى فروع فيقتصر عليه.
        $activeCampaigns = AdsCampaign::where('organization_id', $filter->organizationId)
            ->where('status', 'active')
            ->count();

        $visits = fn () => $this->visitsQuery($filter);

        $visitsScheduled = $visits()
            ->where('status', 'scheduled')
            ->where('scheduled_at', '>=', now())
            ->count();

        $visitsCompleted = $visits()->where('status', 'completed')->count();

        return [
            'leads' => $leads,
            'pipeline' => $pipeline,
            'applied' => $applied,
            'enrolled' => $enrolled,
            'visits_scheduled' => $visitsScheduled,
            'visits_completed' => $visitsCompleted,
            'attributed' => $attributed,
            'unattributed' => $unattributed,
            'active_campaigns' => $activeCampaigns,
            'stages' => $this->stageCounts($filter),
            'sources' => $this->sourceGroups($filter),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* مسار التحويل */
    /* ------------------------------------------------------------------ */

    public function funnel(ReportFilter $filter): array
    {
        $counts = $this->stageCounts($filter);
        $max = max(array_values($counts) ?: [1]);

        $rows = OpportunityService::stagesOrdered()->map(function ($key) use ($counts, $max) {
            $cfg = OpportunityService::stages()[$key] ?? [];

            return [
                'key' => $key,
                'label' => OpportunityService::stageLabel($key),
                'color' => $cfg['color'] ?? 'gray',
                'count' => $counts[$key] ?? 0,
                'pct' => (int) round((($counts[$key] ?? 0) / $max) * 100),
                'terminal' => (bool) ($cfg['terminal'] ?? false),
            ];
        })->values();

        return [
            'rows' => $rows->all(),
            'max' => $max,
        ];
    }

    /* ------------------------------------------------------------------ */
    /* المصادر */
    /* ------------------------------------------------------------------ */

    public function sources(ReportFilter $filter): array
    {
        // لا branch_id في inquiries: النطاق يُفرض عبر الفرع الذي
        // تنتمي إليه الفرصة. التقييد بـ organization_id وحده كان
        // يترك عدّاد قنوات يعرض مراسلات فروع خارج نطاق المستخدم.
        $inquiries = Inquiry::where('organization_id', $filter->organizationId);

        if ($filter->branchIds !== null) {
            $inquiries = $filter->branchIds
                ? $inquiries->whereHas('opportunity', fn (Builder $q) => $q->whereIn('branch_id', $filter->branchIds))
                : $inquiries->whereRaw('1 = 0');
        }

        // inquiries بلا branch_id ولا academic_year_id ولا تاريخ
        // محتوى خاص بها، فتأخذ نطاق الفروع فقط عبر فرصتها.
        return [
            'leads_by_source' => $this->sourceGroups($filter),
            'inquiries_by_channel' => $inquiries
                ->selectRaw('channel, COUNT(*) as total')
                ->groupBy('channel')
                ->orderByDesc('total')
                ->get()
                ->map(fn ($row) => [
                    'key' => $row->channel,
                    'label' => __('messages.leads.channels.'.$row->channel),
                    'count' => (int) $row->total,
                ])
                ->values()
                ->all(),
            'attributed' => $this->leadsQuery($filter)->whereNotNull('campaign_id')->count(),
            'unattributed' => $this->leadsQuery($filter)->whereNull('campaign_id')->count(),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* الفرص */
    /* ------------------------------------------------------------------ */

    public function opportunities(ReportFilter $filter): array
    {
        // التجميع في القاعدة لا في الذاكرة.
        //
        // صفٌّ واحد لكل (مرحلة، صفّ، فرع) بدل صفٍّ لكل فرصة: 8 مراحل
        // × 6 صفوف = 48 سطراً بدل صفٍّ لكل صف. على مؤسسة فيها خمسون
        // ألف فرصة، 48 استعلاماً مجمّعاً بدل خمسين ألف صف تُحمَّل
        // وتُثنى في الذاكرة.
        //
        // و`grades` و`by_branch` استعلامان منفصلان: التميّز للقيم
        // التميّز للقيم، والتجميع للصفوف به. دمجهما في مرور واحد
        // على البيانات، وهو أسوأ من استعلامين واضحين.
        $grades = $this->leadsQuery($filter)
            ->whereNotNull('grade')
            ->distinct()
            ->orderBy('grade')
            ->pluck('grade')
            ->map(fn ($g) => (string) $g)
            ->all();

        $byStage = $this->leadsQuery($filter)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $byBranch = $this->leadsQuery($filter)
            ->selectRaw('branch_id, COUNT(*) as total')
            ->groupBy('branch_id')
            ->pluck('total', 'branch_id');

        $cells = $this->leadsQuery($filter)
            ->selectRaw('status, grade, COUNT(*) as total')
            ->whereNotNull('grade')
            ->groupBy('status', 'grade')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->status.'|'.$row->grade => (int) $row->total]);

        $matrix = [];
        foreach (OpportunityService::stagesOrdered() as $stageKey) {
            $cfg = OpportunityService::stages()[$stageKey] ?? [];
            $perGrade = [];
            foreach ($grades as $grade) {
                $perGrade[$grade] = $cells[$stageKey.'|'.$grade] ?? 0;
            }
            $matrix[] = [
                'key' => $stageKey,
                'label' => OpportunityService::stageLabel($stageKey),
                'color' => $cfg['color'] ?? 'gray',
                'count' => (int) ($byStage[$stageKey] ?? 0),
                'grades' => $perGrade,
            ];
        }

        return [
            'matrix' => $matrix,
            'grades' => $grades,
            // خريطة تسميات لا تجميع: يقتصر naming lookup على فروع
            // النطاق، وإلا ظهر اسم فرع لا يملكه المستخدم في by_branch.
            'branches' => $this->branchMap($filter),
            'by_branch' => $byBranch->all(),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* الطلبات والقبول */
    /* ------------------------------------------------------------------ */

    public function applications(ReportFilter $filter): array
    {
        // كل عدّاد استعلام مجمّع. الصفوف الأربعة أعمدة كانت تُحمَّل
        // كلها ثم تُعدّ بالمجموع في الذاكرة: التكلفة صف × قيمة
        // مطلوبة، وهي أسوأ ما في تقرير يُقرأ من لوحة المخ.
        $byStatus = $this->applicationsQuery($filter)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $byDecision = $this->applicationsQuery($filter)
            ->selectRaw('decision_type, COUNT(*) as total')
            ->whereNotNull('decision_type')
            ->groupBy('decision_type')
            ->pluck('total', 'decision_type');

        // العام الحالي بعلامته لا بعمود تاريخ: الشيفرة السابقة كانت
        // ترتّب بـ start_date، وهو عمود غير موجود أصلاً (العمود
        // starts_at، وغالباً فارغ في البذور). MySQL يرمي «عمود غير
        // معروف» وSQLite يقرأ الاسم كسلسلة نصّية فيُرجع أول صف —
        // وكلاهما يعطي رقماً خاطئاً بصمت أو بانفجار.
        $currentYear = AcademicYear::where('organization_id', $filter->organizationId)
            ->orderByDesc('is_current')
            ->orderByDesc('sort')
            ->value('id');

        $statuses = [];
        foreach (ApplicationService::statuses() as $key => $cfg) {
            $statuses[] = [
                'key' => $key,
                'label' => ApplicationService::statusLabel($key),
                'color' => $cfg['color'] ?? 'gray',
                'count' => (int) ($byStatus[$key] ?? 0),
            ];
        }

        $decisions = [];
        foreach (config('schoolfinder.application.decision_types', []) as $type) {
            $decisions[$type] = (int) ($byDecision[$type] ?? 0);
        }

        $currentYearCount = $currentYear
            ? $this->applicationsQuery($filter)->where('academic_year_id', $currentYear)->count()
            : 0;

        $totals = $this->applicationsQuery($filter)
            ->selectRaw(
                'COUNT(*) as total,'
                .' SUM(CASE WHEN status != \'draft\' THEN 1 ELSE 0 END) as submitted,'
                .' SUM(CASE WHEN registration_number IS NOT NULL THEN 1 ELSE 0 END) as registered'
            )
            ->first();

        return [
            'statuses' => $statuses,
            'total' => (int) $totals->total,
            'submitted' => (int) $totals->submitted,
            'current_year' => $currentYearCount,
            'registered' => (int) $totals->registered,
            'decisions' => $decisions,
            'decision_total' => array_sum($decisions),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* الزيارات */
    /* ------------------------------------------------------------------ */

    public function visits(ReportFilter $filter): array
    {
        $byStatus = $this->visitsQuery($filter)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $statuses = [];
        foreach (VisitService::statuses() as $key => $cfg) {
            $statuses[] = [
                'key' => $key,
                'label' => VisitService::statusLabel($key),
                'color' => $cfg['color'] ?? 'gray',
                'count' => (int) ($byStatus[$key] ?? 0),
            ];
        }

        // `upcoming` صفٌّ واحد من `scheduled`، و`attended`/`no_show`
        // صفّان من `completed`: مجمّع واحد بدل رسم الصفوف مرتين.
        $visitTotals = $this->visitsQuery($filter)
            ->selectRaw(
                'COUNT(*) as total,'
                .' SUM(CASE WHEN status = \'scheduled\' AND scheduled_at >= ? THEN 1 ELSE 0 END) as upcoming',
                [now()]
            )
            ->first();

        $completed = $this->visitsQuery($filter)
            ->where('status', 'completed')
            ->selectRaw(
                'COUNT(*) as total,'
                .' SUM(CASE WHEN result = \'attended\' THEN 1 ELSE 0 END) as attended,'
                .' SUM(CASE WHEN result = \'no_show\' THEN 1 ELSE 0 END) as no_show,'
                .' AVG(CASE WHEN duration_minutes IS NOT NULL THEN duration_minutes END) as avg_minutes'
            )
            ->first();

        return [
            'statuses' => $statuses,
            'total' => (int) $visitTotals->total,
            'upcoming' => (int) $visitTotals->upcoming,
            'attended' => (int) $completed->attended,
            'no_show' => (int) $completed->no_show,
            'avg_minutes' => $completed->avg_minutes === null
                ? null
                : (int) round((float) $completed->avg_minutes),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* المقاعد والسعة */
    /* ------------------------------------------------------------------ */

    public function capacity(ReportFilter $filter): array
    {
        // السِعة نفسها صغيرة (صفّ لكل فرع×صفّ)، لكن المسجَّلين
        // والحجوزات كانا يُجلبان كاملَين ليُجمّعا في الذاكرة على
        // `branch|grade`. المجاميع الثلاثة الآن في القاعدة: سطر لكل
        // (فرع، صفّ) بدل سطر لكل طلب مسجَّل.
        $capacities = $this->capacitiesQuery($filter)
            ->selectRaw('branch_id, grade, SUM(approved) as approved')
            ->groupBy('branch_id', 'grade')
            ->get();

        $enrolled = $this->applicationsQuery($filter)
            ->where('status', 'enrolled')
            ->selectRaw('branch_id, grade, COUNT(*) as total')
            ->groupBy('branch_id', 'grade')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->branch_id.'|'.$row->grade => (int) $row->total]);

        // نفس تعريف SeatService::activeHoldsFor: قرار «قبول» لم
        // يُسجَّل بعد وحجزه لم ينتهِ. غياب الشرطين كان يعدّ أي طلب
        // بحجز مستقبلي (حتى المسحوب أو المرفوض) حجزاً، فيناقض
        // التقريرُ سجلَّ المقاعد في M05 رغم أنهما المعادلة نفسها.
        $holds = $this->applicationsQuery($filter)
            ->where('status', 'decision')
            ->where('decision_type', 'accept')
            ->where('seat_hold_until', '>', now())
            ->selectRaw('branch_id, grade, COUNT(*) as total')
            ->groupBy('branch_id', 'grade')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->branch_id.'|'.$row->grade => (int) $row->total]);

        $branches = $this->branchMap($filter);

        $rows = $capacities
            ->groupBy('grade')
            ->map(function ($group) use ($enrolled, $holds, $branches) {
                $gradeRows = [];
                $approved = 0;

                foreach ($group as $capacity) {
                    $key = (string) $capacity->branch_id.'|'.$capacity->grade;
                    $enr = (int) ($enrolled[$key] ?? 0);
                    $hold = (int) ($holds[$key] ?? 0);
                    $seatApproved = (int) $capacity->approved;
                    $approved += $seatApproved;

                    $gradeRows[] = [
                        'branch_id' => (int) $capacity->branch_id,
                        'branch' => $branches[$capacity->branch_id]->name ?? '#'.$capacity->branch_id,
                        'approved' => $seatApproved,
                        'enrolled' => $enr,
                        'holds' => $hold,
                        'available' => $seatApproved - $enr - $hold,
                    ];
                }

                return [
                    'grade' => $group->first()->grade,
                    'approved' => $approved,
                    'rows' => $gradeRows,
                ];
            })
            ->values();

        return [
            'rows' => $rows,
            'total_approved' => $capacities->sum('approved'),
            'total_available' => $capacities->sum('approved') - $enrolled->sum() - $holds->sum(),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* فريق القبول (M08 — لوحة الويب) */
    /* ------------------------------------------------------------------ */

    /**
     * أداء فريق القبول: وحدة القياس هي الفرصة من أولها إلى آخرها (قاعدة مسار التحويل)،
     * مقسومة على المسؤول المسند. الزيارات المكتملة عمود مستقل ولا تُدخَل في نسبة التحويل.
     * غير المسندين صف ظاهر، لا يُوزعون على الأعضاء.
     */
    public function team(ReportFilter $filter): array
    {
        $byAssignee = $this->leadsQuery($filter)
            ->selectRaw(
                'assigned_to, COUNT(*) as leads,'
                .' SUM(CASE WHEN status IN (\'applied\', \'decision\', \'enrolled\') THEN 1 ELSE 0 END) as applied,'
                .' SUM(CASE WHEN status = \'enrolled\' THEN 1 ELSE 0 END) as enrolled'
            )
            ->groupBy('assigned_to')
            ->get()
            ->keyBy(fn ($row) => (string) ($row->assigned_to ?? ''));

        $visits = $this->visitsQuery($filter)
            ->where('status', 'completed')
            ->selectRaw('responsible_id, COUNT(*) as total')
            ->groupBy('responsible_id')
            ->pluck('total', 'responsible_id');

        $userIds = $byAssignee->keys()->filter()->map(fn ($id) => (int) $id)
            ->merge($visits->keys()->filter()->map(fn ($id) => (int) $id))
            ->unique()
            ->values();

        $users = User::where('organization_id', $filter->organizationId)
            ->whereIn('id', $userIds)
            ->orderBy('name')
            ->get(['id', 'name']);

        $row = function (?object $tally, int $visitsDone): array {
            $leads = (int) ($tally->leads ?? 0);
            $applied = (int) ($tally->applied ?? 0);

            return [
                'leads' => $leads,
                'applied' => $applied,
                'enrolled' => (int) ($tally->enrolled ?? 0),
                'visits_completed' => $visitsDone,
                'conversion' => $leads === 0 ? null : (int) round(($applied / $leads) * 100),
            ];
        };

        $rows = $users->map(fn (User $user) => ['name' => $user->name] + $row(
            $byAssignee->get((string) $user->id),
            (int) ($visits[$user->id] ?? 0),
        ))->values()->all();

        return [
            'rows' => $rows,
            'unassigned' => $row($byAssignee->get(''), 0),
            'total' => (int) $byAssignee->sum('leads'),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* الحملات والإسناد */
    /* ------------------------------------------------------------------ */

    public function campaigns(ReportFilter $filter): array
    {
        // الحملة كيان على مستوى المؤسسة لا فرع (لا branch_id لها)
        // فكل حملات المؤسسة تظهر. لكن العدّادات الثلاثة مشتقّة من
        // الفرص، وهي مقيدة بنطاق الفروع: «الفرص المنسوبة» لمستخدم
        // نطاقه فرع واحد يجب أن تعدّ فرصه هو لا فرص المؤسسة كلها،
        // وإلا صار مقياس التحويل يقول شيئاً لا يصف حملته.
        $unattributed = $this->leadsQuery($filter)->whereNull('campaign_id')->count();

        $campaigns = AdsCampaign::where('organization_id', $filter->organizationId)->orderBy('id')->get();

        // مجاميع الفرص مجمّعة في استعلام واحد لكل الحملة بدل ثلاثة
        // استعلامات لكل حملة. N+1 في تقرير يُقرأ من لوحة المخ هو
        // 3 × عدد الحملات استعلاماً؛ وكامپانيات كثيرة تعني مئات
        // الاستعلامات لجملة واحدة. والمقياس محسوب على مجموعات
        // campaign_id لا على علاقة تُنفَّذ صفاً صفاً.
        $tallies = $this->leadsQuery($filter)
            ->whereNotNull('campaign_id')
            ->selectRaw(
                'campaign_id, COUNT(*) as leads,'
                .' SUM(CASE WHEN status IN (\'applied\', \'decision\', \'enrolled\') THEN 1 ELSE 0 END) as applied,'
                .' SUM(CASE WHEN status = \'enrolled\' THEN 1 ELSE 0 END) as enrolled'
            )
            ->groupBy('campaign_id')
            ->get()
            ->keyBy('campaign_id');

        $rows = $campaigns->map(function ($campaign) use ($tallies) {
            $tally = $tallies->get($campaign->id);
            $leads = (int) ($tally->leads ?? 0);
            $applied = (int) ($tally->applied ?? 0);
            $enrolled = (int) ($tally->enrolled ?? 0);

            return [
                'id' => $campaign->id,
                'name' => $campaign->name,
                'status' => $campaign->status,
                'status_label' => CampaignService::statusLabel($campaign->status),
                'status_color' => $campaign->status_color,
                'objective_label' => CampaignService::objectiveLabel($campaign->objective),
                'objective_color' => $campaign->objective_color,
                'leads' => $leads,
                'applied' => $applied,
                'enrolled' => $enrolled,
                'goal' => (int) ($campaign->goal_leads ?? 0),
                'conversion' => $leads === 0 ? null : (int) round(($applied / $leads) * 100),
                'fill' => $campaign->goal_leads ? (int) round(($leads / $campaign->goal_leads) * 100) : 0,
            ];
        })->values();

        return [
            'rows' => $rows->all(),
            'total' => $campaigns->count(),
            'unattributed' => $unattributed,
            'unattributed_label' => CampaignService::unattributedLabel(),
        ];
    }

    /**
     * نتائج الحملات داخل M02 (PDF ص 7): من جاء من كل حملة وأين وصل — شاشة تشغيل لا تحليل.
     *
     * وحدات العد كما في المرجع: العملاء = فرص فريدة منسوبة (campaign_id)؛ الزيارات محجوزة ≠ تمت؛
     * الطلبات مسودة ≠ مرسلة؛ النتائج مقبول ≠ مسجل. الإسناد هو الحقل القائم وحده — النموذج والنافذة
     * [ ] معلّقان ولا يُخترعان هنا. المسودة لا تظهر لأنها لم تُعرض. كل عدّاد مجمّع باستعلام واحد
     * لكل جدول (لا N+1)، ومقيَّد بنطاق الفروع عبر فرصة السجل.
     *
     * @return array<string, mixed>
     */
    public function campaignResults(ReportFilter $filter): array
    {
        $campaigns = AdsCampaign::where('organization_id', $filter->organizationId)
            ->where('status', '!=', 'draft')
            ->orderByDesc('id')
            ->get();

        $ids = $campaigns->pluck('id')->all();
        $leads = fn () => $this->leadsQuery($filter)->whereIn('opportunities.campaign_id', $ids ?: [0]);

        $leadTally = $leads()
            ->selectRaw('campaign_id, COUNT(*) as leads')
            ->selectRaw("SUM(CASE WHEN crm_stage IN ('qualified', 'visit_booked', 'ready', 'converted') THEN 1 ELSE 0 END) as qualified")
            ->groupBy('campaign_id')
            ->get()->keyBy('campaign_id');

        $visitTally = Visit::query()
            ->join('opportunities', 'opportunities.id', '=', 'visits.opportunity_id')
            ->whereIn('opportunities.id', $leads()->select('opportunities.id'))
            ->selectRaw('opportunities.campaign_id as campaign_id')
            ->selectRaw("SUM(CASE WHEN visits.status != 'cancelled' THEN 1 ELSE 0 END) as booked")
            ->selectRaw("SUM(CASE WHEN visits.status = 'completed' AND visits.result = 'attended' THEN 1 ELSE 0 END) as done")
            ->groupBy('opportunities.campaign_id')
            ->get()->keyBy('campaign_id');

        $applicationTally = Application::query()
            ->join('opportunities', 'opportunities.id', '=', 'applications.opportunity_id')
            ->whereIn('opportunities.id', $leads()->select('opportunities.id'))
            ->selectRaw('opportunities.campaign_id as campaign_id')
            ->selectRaw("SUM(CASE WHEN applications.status = 'draft' THEN 1 ELSE 0 END) as drafts")
            ->selectRaw("SUM(CASE WHEN applications.status != 'draft' THEN 1 ELSE 0 END) as submitted")
            ->selectRaw("SUM(CASE WHEN applications.decision_type = 'accept' THEN 1 ELSE 0 END) as accepted")
            ->selectRaw("SUM(CASE WHEN applications.status = 'enrolled' THEN 1 ELSE 0 END) as enrolled")
            ->groupBy('opportunities.campaign_id')
            ->get()->keyBy('campaign_id');

        $overdueTally = \App\Models\OpportunityTask::query()
            ->join('opportunities', 'opportunities.id', '=', 'opportunity_tasks.opportunity_id')
            ->whereIn('opportunities.id', $leads()->select('opportunities.id'))
            ->whereIn('opportunity_tasks.status', TaskService::activeStatuses())
            ->where('opportunity_tasks.due_at', '<', now())
            ->selectRaw('opportunities.campaign_id as campaign_id, COUNT(*) as overdue')
            ->groupBy('opportunities.campaign_id')
            ->get()->keyBy('campaign_id');

        $int = fn ($row, string $key) => (int) ($row->{$key} ?? 0);

        $rows = $campaigns->map(function (AdsCampaign $c) use ($leadTally, $visitTally, $applicationTally, $overdueTally, $int) {
            $l = $leadTally->get($c->id);
            $v = $visitTally->get($c->id);
            $a = $applicationTally->get($c->id);
            $leads = $int($l, 'leads');
            $enrolled = $int($a, 'enrolled');

            return [
                'id' => $c->id,
                'name' => $c->name,
                'status' => $c->status,
                'status_label' => CampaignService::statusLabel($c->status),
                'status_color' => $c->status_color,
                'package' => $c->package,
                'outcome' => $c->outcome,
                'leads' => $leads,
                'qualified' => $int($l, 'qualified'),
                'visits_booked' => $int($v, 'booked'),
                'visits_done' => $int($v, 'done'),
                'drafts' => $int($a, 'drafts'),
                'submitted' => $int($a, 'submitted'),
                'accepted' => $int($a, 'accepted'),
                'enrolled' => $enrolled,
                // معدل التسجيل = مسجل ÷ فرص؛ بلا فرص لا معدل (لا 0٪ مخترع).
                'enrollment_rate' => $leads === 0 ? null : (int) round(($enrolled / $leads) * 100),
                'overdue' => $int($overdueTally->get($c->id), 'overdue'),
            ];
        })->values();

        $sum = fn (string $key) => (int) $rows->sum($key);

        return [
            'rows' => $rows->all(),
            'totals' => [
                'campaigns' => $rows->count(),
                'leads' => $sum('leads'),
                'qualified' => $sum('qualified'),
                'visits_booked' => $sum('visits_booked'),
                'visits_done' => $sum('visits_done'),
                'drafts' => $sum('drafts'),
                'submitted' => $sum('submitted'),
                'accepted' => $sum('accepted'),
                'enrolled' => $sum('enrolled'),
                'overdue' => $sum('overdue'),
            ],
            'quality' => [
                'unassigned_campaign_leads' => $leads()->whereNull('opportunities.assigned_to')->count(),
                'overdue' => $sum('overdue'),
                'open_tasks' => \App\Models\OpportunityTask::query()
                    ->whereIn('opportunity_id', $this->leadsQuery($filter)->select('opportunities.id'))
                    ->whereIn('status', TaskService::activeStatuses())->count(),
            ],
            'unattributed' => $this->leadsQuery($filter)->whereNull('campaign_id')->count(),
            'unattributed_label' => CampaignService::unattributedLabel(),
            'attribution' => [
                'model_codified' => (bool) config('schoolfinder.attribution.model_codified', false),
                'window_days' => config('schoolfinder.attribution.window_days'),
                'definition_version' => config('schoolfinder.attribution.definition_version'),
            ],
            'computed_at' => now(),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* أدوات مساعدة */
    /* ------------------------------------------------------------------ */

    /**
     * بُنى الاستعلامات لكل جدول — نقطة واحدة تُعرّف أين يقيس المدى.
     *
     * أسماء المنهجيات تنتهي بـ Query عمداً: الاسم المجرّد محجوز
     * للتبويب نفسه (`visits`/`applications`)، وتقارب الاسمين يجعل
     * الاستدعاء يمرّ على واحد منهما صامتاً.
     *
     * عمود التاريخ ليس واحداً للجميع: الزيارات تُقاس على
     * scheduled_at (موعدها لا تاريخ إدخالها) والحملات على start_at.
     * قياس الجميع على created_at يعطي أرقاماً مختلفة لنفس التبويب
     * حسب الجدول الذي بُني منه — وهذا بالضبط نوع التناقض الذي
     * أزمالتُ به D4.
     *
     * @return Builder<Opportunity>
     */
    private function leadsQuery(ReportFilter $filter): Builder
    {
        return $filter->applyTo(
            Opportunity::where('organization_id', $filter->organizationId),
            'branch_id',
            'created_at',
            hasAcademicYear: true,
            hasCampaign: true,
        );
    }

    /** @return Builder<Visit> */
    private function visitsQuery(ReportFilter $filter): Builder
    {
        // visits بلا academic_year_id: سنة الطلب تُقاس على الطلب
        // نفسه لا على الزيارة، وإلا صارت السنة بلا معنى هنا.
        return $filter->applyTo(
            Visit::where('organization_id', $filter->organizationId),
            'branch_id',
            'scheduled_at',
            hasAcademicYear: false,
        );
    }

    /** @return Builder<Application> */
    private function applicationsQuery(ReportFilter $filter): Builder
    {
        return $filter->applyTo(
            Application::where('organization_id', $filter->organizationId),
            'branch_id',
            'created_at',
            hasAcademicYear: true,
        );
    }

    /** @return Builder<Capacity> */
    private function capacitiesQuery(ReportFilter $filter): Builder
    {
        // capacities بلا تاريخ محتوى: السعة تُسجَّل لسنة دراسية لا
        // ليوم، فيقاس المدى على created_at إن طُلب أصلاً.
        return $filter->applyTo(
            Capacity::where('organization_id', $filter->organizationId),
            'branch_id',
            'created_at',
            hasAcademicYear: true,
        );
    }

    /**
     * فروع المستخدم بأسمائها — خريطة تسميات لكل التقارير.
     *
     * @return \Illuminate\Support\Collection<int, Branch>
     */
    private function branchMap(ReportFilter $filter)
    {
        return $filter->applyTo(
            Branch::where('organization_id', $filter->organizationId),
            'id',
            null,
            hasAcademicYear: false,
        )
            ->get(['id', 'name'])
            ->keyBy('id');
    }

    /** @return array<string, int> */
    private function stageCounts(ReportFilter $filter): array
    {
        return $this->leadsQuery($filter)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function sourceGroups(ReportFilter $filter): array
    {
        return $this->leadsQuery($filter)
            ->selectRaw('source, COUNT(*) as total')
            ->groupBy('source')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'key' => $row->source,
                'label' => __('messages.leads.channels.'.$row->source),
                'count' => (int) $row->total,
            ])
            ->values()
            ->all();
    }
}
