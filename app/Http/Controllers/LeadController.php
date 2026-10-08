<?php

namespace App\Http\Controllers;

use App\Http\Requests\Filters\LeadIndexRequest;
use App\Models\AcademicYear;
use App\Models\AdsCampaign;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Inquiry;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\Visit;
use App\Services\ApplicationService;
use App\Services\OpportunityService;
use App\Services\LeadListService;
use App\Services\PermissionScopeService;
use App\Services\TaskService;
use App\Services\VisitService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class LeadController extends Controller
{
    public function __construct(private OpportunityService $opportunities) {}

    /* ------------------------------------------------------------------ */
    /* نطاق السجل */
    /* ------------------------------------------------------------------ */

    private function canAccessRecord(Request $request, Opportunity $opportunity): bool
    {
        $user = $request->user();

        if (PermissionScopeService::coversAllBranches($user, $user->organization_id)) {
            return true;
        }

        return in_array((int) $opportunity->branch_id, array_map('intval', PermissionScopeService::branchScope($user, $user->organization_id) ?? []), true);
    }

    private function denyRecord(): Response
    {
        return response()->view('errors.permission', [
            'module' => 'M02',
            'requiredPermission' => 'm02.record',
            'record' => true,
            'outOfScope' => true,
        ], 403);
    }

    /** كتابة M02 تتطلب m02.record — الشاشة وحدها للعرض (Phase 2؛ S-5 لموديول M02). */
    private function denyWrite(Request $request): ?Response
    {
        if (PermissionScopeService::can($request->user(), 'M02', 'record')) {
            return null;
        }

        return response()->view('errors.permission', ['module' => 'M02', 'requiredPermission' => 'm02.record'], 403);
    }

    private function scopeBranches(Request $request): array
    {
        $user = $request->user();

        return PermissionScopeService::coversAllBranches($user, $user->organization_id)
            ? Branch::where('organization_id', $user->organization_id)->pluck('id')->all()
            // نطاق الفروع قد يُخزَّن نصوصاً ("3")؛ يُوحَّد أعداداً حتى تصح المقارنة الصارمة.
            : array_values(array_map('intval', PermissionScopeService::branchScope($user, $user->organization_id) ?? []));
    }

    /* ------------------------------------------------------------------ */
    /* القائمة */
    /* ------------------------------------------------------------------ */

    public function index(LeadIndexRequest $request): View|Response
    {
        $user = $request->user();
        $orgId = $user->organization_id;
        $branchIds = $this->scopeBranches($request);
        $now = now();

        // شريط الموديول كما في PDF ص 2–7: نظرة عامة · العملاء المحتملون · الاستفسارات · المتابعة والمهام · المصادر والحملات.
        // «لوحة المراحل» (stages) تبقى متاحة برابطها ولم تعد في الشريط؛ و«tasks» القديم يقود إلى «followups».
        $tab = (string) $request->query('tab', 'all');
        $tab = $tab === 'tasks' ? 'followups' : $tab;
        $tab = in_array($tab, ['overview', 'all', 'inquiries', 'followups', 'campaigns', 'stages'], true) ? $tab : 'all';
        $search = trim((string) $request->query('search', ''));
        $canRecord = PermissionScopeService::can($user, 'M02', 'record');
        $canApply = PermissionScopeService::can($user, 'M04', 'record');
        $weekStart = TaskService::weekStartsOn($user->organization);

        // مرشحات القائمة (PDF ص 3): الحالة · المسؤول · المصدر · الحملة · الفرع · المرحلة · العام · المتابعة المستحقة · مرحلة CRM · اكتمال البيانات.
        $f = [
            'status' => $request->query('status'),
            'assignee' => $request->query('assignee'),       // معرّف عضو أو «none» = غير مُسند
            'source' => $request->query('source'),
            'campaign' => $request->query('campaign'),       // معرّف حملة أو «none» = غير منسوب
            'branch' => $request->query('branch'),
            'grade' => $request->query('grade'),
            'year' => $request->query('year'),
            'due' => $request->boolean('due'),
            'crm_stage' => $request->query('crm_stage'),
            'outcome' => $request->query('outcome'),
            'complete' => $request->query('complete'),
            'entered' => $request->query('entered'),
        ];

        $base = LeadListService::base($orgId, $branchIds);

        $openTasks = TaskService::scoped($orgId, $branchIds)->whereIn('opportunity_tasks.status', TaskService::activeStatuses());
        $inquiryThreads = LeadListService::inquiryThreads($orgId, $branchIds);

        // عدّادات شريط التبويبات: الاستفسارات المفتوحة والمهام المفتوحة (PDF: «عدّاد شريط الشاشات هو المفتوحة»).
        $counts = [
            'all' => (clone $base)->count(),
            'inquiries' => LeadListService::applyInquiryView(clone $inquiryThreads, 'open')->count(),
            'followups' => (clone $openTasks)->count(),
        ];

        $view = LeadListService::normalizeView($request->query('view'));
        $cols = $request->query('cols') === 'all' ? 'all' : 'default';
        $hasFilters = $search !== '' || collect($f)->filter(fn ($v) => $v !== null && $v !== '' && $v !== false)->isNotEmpty();

        $filtered = fn (Builder $q) => $q
            ->when($search !== '', fn ($q) => $q->where(fn ($qq) => $qq->where('first_name', 'like', '%'.$search.'%')
                ->orWhere('last_name', 'like', '%'.$search.'%')
                ->orWhere('guardian_name', 'like', '%'.$search.'%')
                ->orWhere('phone', 'like', '%'.$search.'%')
            ))
            ->when($f['branch'] && in_array((int) $f['branch'], $branchIds, true), fn ($q) => $q->where('branch_id', $f['branch']))
            ->when($f['status'] && in_array($f['status'], OpportunityService::validStages(), true), fn ($q) => $q->where('status', $f['status']))
            ->when($f['year'], fn ($q) => $q->where('academic_year_id', $f['year']))
            ->when($f['assignee'] === 'none', fn ($q) => $q->whereNull('assigned_to'))
            ->when($f['assignee'] && $f['assignee'] !== 'none', fn ($q) => $q->where('assigned_to', (int) $f['assignee']))
            ->when($f['source'] && in_array($f['source'], config('schoolfinder.opportunity.channels', []), true), fn ($q) => $q->where('source', $f['source']))
            ->when($f['campaign'] === 'none', fn ($q) => $q->whereNull('campaign_id'))
            ->when($f['campaign'] && $f['campaign'] !== 'none', fn ($q) => $q->where('campaign_id', (int) $f['campaign']))
            ->when($f['grade'], fn ($q) => $q->where('grade', $f['grade']))
            ->when($f['crm_stage'], fn ($q) => $q->where('crm_stage', $f['crm_stage']))
            ->when($f['outcome'], fn ($q) => $q->where('outcome', $f['outcome']))
            ->when($f['complete'] === 'yes', fn ($q) => $q->whereNotNull('grade')->where('grade', '!=', '')->whereNotNull('first_name')->where('first_name', '!=', ''))
            ->when($f['complete'] === 'no', fn ($q) => $q->where(fn ($qq) => $qq->whereNull('grade')->orWhere('grade', '')->orWhereNull('first_name')->orWhere('first_name', '')))
            ->when($f['due'], fn ($q) => LeadListService::applyView($q, 'needs_follow_up', $now))
            ->when(\App\Support\M01M02\Periods::since($f['entered']), fn ($q, $since) => $q->where('opportunities.created_at', '>=', $since));

        $data = [
            'tab' => $tab,
            'counts' => $counts,
            'search' => $search,
            'filters' => $f,
            'hasFilters' => $hasFilters,
            'canRecord' => $canRecord,
            'canApply' => $canApply,
            'canExport' => PermissionScopeService::can($user, 'M02', 'export'),
            'team' => User::where('organization_id', $orgId)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'branches' => $branchIds ? Branch::whereIn('id', $branchIds)->orderBy('sort')->get() : collect(),
            'years' => AcademicYear::where('organization_id', $orgId)->orderByDesc('sort')->get(),
            'statuses' => OpportunityService::pipelineStatuses(),
            'campaignOptions' => AdsCampaign::where('organization_id', $orgId)->orderByDesc('id')->get(['id', 'name']),
            'gradeOptions' => (clone $base)->whereNotNull('grade')->distinct()->orderBy('grade')->pluck('grade'),
            // fx-leads (ص 4): سطر البرنامج/المرحلة تحت الصف — من برامج المؤسسة (M06) التي تذكر الصف نصًّا، لا تخمين.
            'gradePrograms' => $tab === 'all' ? \App\Support\M01M02\LeadFile::gradePrograms($orgId) : [],
            'filterBranch' => $f['branch'],
            'filterStatus' => $f['status'],
            'filterYear' => $f['year'],
        ];

        if ($tab === 'overview') {
            // ص 2: أربعة مؤشرات تفتح عروضها المحفوظة، و«يحتاج انتباهك» بنود بأسمائها وأفعالها.
            $data['kpis'] = LeadListService::overviewKpis($orgId, $branchIds, $now);
            $data['attention'] = LeadListService::attention($orgId, $branchIds, 5, $now);
            $data['canVisits'] = PermissionScopeService::can($user, 'M03', 'record');
            // m01m02: «بدء طلب تقديم» في الرأس يختار فرصة جاهزة بلا طلب (القاعدة نفسها: LeadListService::startApplicationBlocker).
            $data['startCandidates'] = $canApply
                ? LeadListService::applyView(clone $base, 'ready', $now)->whereDoesntHave('applications')
                    ->with('branch')->orderByDesc('last_activity_at')->limit(100)->get()
                : collect();
        }

        if ($tab === 'all') {
            $viewCounts = [];
            foreach (LeadListService::VIEWS as $v) {
                $viewCounts[$v] = LeadListService::applyView($filtered(clone $base), $v, $now)->count();
            }

            $leads = LeadListService::applyView($filtered(clone $base), $view, $now)
                ->with([
                    'branch', 'academicYear', 'assignee', 'campaign:id,name',
                    'visits' => fn ($q) => $q->where('status', 'scheduled')->where('scheduled_at', '>', $now),
                    'applications:id,opportunity_id,status,decision_type,created_at',
                    'tasks' => fn ($q) => $q->whereIn('status', TaskService::activeStatuses()),
                ])
                ->withCount('inquiries')
                ->orderByDesc('last_activity_at')
                ->orderByDesc('id')
                ->paginate(8)
                ->withQueryString();

            $preview = null;
            if ($request->filled('preview')) {
                $preview = (clone $base)
                    ->with(['branch', 'academicYear', 'assignee', 'campaign:id,name',
                        'visits' => fn ($q) => $q->where('status', 'scheduled')->where('scheduled_at', '>', $now),
                        'applications:id,opportunity_id,status,decision_type,created_at',
                        'tasks' => fn ($q) => $q->whereIn('status', TaskService::activeStatuses())])
                    ->find((int) $request->query('preview'));
            }

            $data += [
                'view' => $view,
                'cols' => $cols,
                'viewCounts' => $viewCounts,
                'distribution' => LeadListService::distribution($filtered(clone $base)),
                'leads' => $leads,
                'duplicates' => OpportunityService::potentialDuplicates($leads->getCollection(), $orgId, $branchIds),
                'preview' => $preview,
                'previewEvents' => $preview ? array_slice($this->activityEvents($preview), 0, 3) : [],
            ];
        }

        if ($tab === 'inquiries') {
            // ص 5: الحالة (إجراء) والانتظار (مشتق) محوران؛ حالة التسليم محور ثالث يبقى ظاهراً.
            $iview = in_array($request->query('view'), LeadListService::INQUIRY_VIEWS, true) ? $request->query('view') : 'open';
            $threads = (clone $inquiryThreads)
                ->when($search !== '', fn ($q) => $q->where(fn ($qq) => $qq->where('inquiries.content', 'like', '%'.$search.'%')->orWhere('inquiries.topic', 'like', '%'.$search.'%')))
                ->when($f['status'], fn ($q) => $q->where('inquiries.status', $f['status']))
                ->when($f['assignee'] === 'none', fn ($q) => $q->whereNull('inquiries.assigned_to'))
                ->when($f['assignee'] && $f['assignee'] !== 'none', fn ($q) => $q->where('inquiries.assigned_to', (int) $f['assignee']))
                ->when($f['branch'], fn ($q) => $q->whereHas('opportunity', fn ($o) => $o->where('branch_id', (int) $f['branch'])))
                ->when($request->query('channel'), fn ($q, $c) => $q->where('inquiries.channel', $c))
                ->when(\App\Support\M01M02\Periods::since($request->query('received')), fn ($q, $since) => $q->where(fn ($qq) => $qq->where('inquiries.sent_at', '>=', $since)
                    ->orWhere(fn ($q3) => $q3->whereNull('inquiries.sent_at')->where('inquiries.created_at', '>=', $since))));

            $rows = LeadListService::applyInquiryView(clone $threads, $iview)
                ->with(['opportunity.branch', 'assignee', 'messages'])
                ->orderByDesc('inquiries.sent_at')
                ->orderByDesc('inquiries.id')
                ->paginate(10)
                ->withQueryString();

            $selected = null;
            if ($request->filled('inquiry')) {
                $selected = (clone $inquiryThreads)->with(['opportunity.branch', 'assignee', 'messages.sender'])->find((int) $request->query('inquiry'));
            }
            $selected ??= $rows->first();

            $data += [
                // m01m02: «استفسار جديد» يُسجَّل على فرصة مفتوحة في النطاق عبر المسار القائم leads.inquiries.store.
                'inquiryLeads' => $canRecord
                    ? (clone $base)->where('outcome', 'open')->orderByDesc('last_activity_at')->limit(200)->get(['id', 'first_name', 'last_name', 'guardian_name', 'branch_id', 'created_at'])
                    : collect(),
                'iview' => $iview,
                'inquiryRows' => $rows,
                'inquiryCounters' => LeadListService::inquiryCounters(clone $threads),
                'selectedInquiry' => $selected,
            ];
        }

        if ($tab === 'followups') {
            // ص 6: المهام الحقيقية — الدلاء قيم مشتقة لحقل الاستحقاق.
            $tview = in_array($request->query('view'), ['open', 'overdue', 'today', 'this_week', 'later', 'done', 'cancelled', 'all'], true)
                ? $request->query('view') : 'open';
            $scoped = TaskService::scoped($orgId, $branchIds)
                ->when($f['assignee'] && $f['assignee'] !== 'none', fn ($q) => $q->where('opportunity_tasks.assigned_to', (int) $f['assignee']))
                ->when($f['branch'], fn ($q) => $q->whereHas('opportunity', fn ($o) => $o->where('branch_id', (int) $f['branch'])))
                ->when($search !== '', fn ($q) => $q->where('opportunity_tasks.title', 'like', '%'.$search.'%'));

            $data += [
                'tview' => $tview,
                'taskCounters' => LeadListService::taskCounters(clone $scoped, $now, $weekStart),
                'taskRules' => LeadListService::taskRuleCounters($orgId, $branchIds),
                'tasks' => LeadListService::taskListQuery(LeadListService::applyTaskView(clone $scoped, $tview, $now, $weekStart))
                    ->paginate(10)->withQueryString(),
                'weekStart' => $weekStart,
                'taskLeads' => $canRecord
                    ? (clone $base)->where('outcome', 'open')->whereNotNull('assigned_to')->orderBy('first_name')->limit(200)->get(['id', 'first_name', 'last_name', 'guardian_name', 'branch_id'])
                    : collect(),
            ];
        }

        if ($tab === 'campaigns') {
            // ص 7: نتائج الحملات من ReportService (لا منطق حملات مكرر هنا)، ضمن نطاق الفروع.
            // m01m02 (ص 70): الفرع والعام والفترة والحملة والباقة والنتيجة المطلوبة وحالة التشغيل تُطبَّق فعلًا.
            $data['campaignResults'] = \App\Support\M01M02\CampaignResultsFilter::apply(app(\App\Services\ReportService::class), $request, $orgId, $branchIds);
            $data['campaignFilterOptions'] = AdsCampaign::where('organization_id', $orgId)->where('status', '!=', 'draft')->orderByDesc('id')->get(['id', 'name', 'package', 'outcome', 'status']);
        }

        if ($tab === 'stages') {
            $data['board'] = OpportunityService::stagesOrdered()
                ->map(function ($key) use ($base, $search) {
                    $items = (clone $base)
                        ->with(['branch'])
                        ->where('status', $key)
                        ->when($search !== '', fn ($q) => $q->where(fn ($qq) => $qq->where('first_name', 'like', '%'.$search.'%')
                            ->orWhere('last_name', 'like', '%'.$search.'%')
                            ->orWhere('phone', 'like', '%'.$search.'%')
                        ))
                        ->orderByDesc('last_activity_at')
                        ->limit(6)
                        ->get();

                    return [
                        'stage' => $key,
                        'key' => $key,
                        'label' => OpportunityService::stageLabel($key),
                        'stage_color' => OpportunityService::stages()[$key]['color'] ?? 'gray',
                        'count' => (clone $base)->where('status', $key)->count(),
                        'items' => $items,
                    ];
                });
        }

        return view('leads.index', $data);
    }

    /* ------------------------------------------------------------------ */
    /* إجراءات جماعية على المحدد: إسناد · إنشاء متابعة                      */
    /* ------------------------------------------------------------------ */

    public function bulk(Request $request): RedirectResponse|Response
    {
        if ($deny = $this->denyWrite($request)) {
            return $deny;
        }

        $user = $request->user();
        $branchIds = $this->scopeBranches($request);

        $data = $request->validate([
            'action' => ['required', Rule::in(['assign', 'followup'])],
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
            'assigned_to' => [
                Rule::requiredIf(fn () => $request->input('action') === 'assign'), 'nullable', 'integer',
                Rule::exists('users', 'id')->where('organization_id', $user->organization_id),
            ],
            'follow_up_at' => [Rule::requiredIf(fn () => $request->input('action') === 'followup'), 'nullable', 'date'],
        ], [], ['assigned_to' => __('messages.leads.bulk.assignee'), 'follow_up_at' => __('messages.leads.bulk.follow_up_date')]);

        // ما خارج نطاق فروع المستخدم يُتجاهل بصمت ولا يُكشف وجوده (المستوى 3: الروابط).
        $leads = Opportunity::where('organization_id', $user->organization_id)
            ->whereIn('branch_id', $branchIds)
            ->whereIn('id', $data['ids'])
            ->get();

        foreach ($leads as $lead) {
            // الإسناد الجماعي يمر بقاعدة الإسناد نفسها (C-1/C-4) عبر update().
            $this->opportunities->update($user, $lead, $data['action'] === 'assign'
                ? ['assigned_to' => (int) $data['assigned_to']]
                : ['next_follow_up_at' => $data['follow_up_at']]);
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.leads.bulk.done_'.$data['action'], ['count' => $leads->count()])]);
    }

    /* ------------------------------------------------------------------ */
    /* تصدير CSV — إذن مستقل عن العرض (m02.export)، وكل تصدير يُقيد في التدقيق */
    /* ------------------------------------------------------------------ */

    public function export(Request $request): Response
    {
        $user = $request->user();

        if (! PermissionScopeService::can($user, 'M02', 'export')) {
            return response()->view('errors.permission', ['module' => 'M02', 'requiredPermission' => 'm02.export'], 403);
        }

        // m01m02: تصدير شاشات الاستفسارات والمهام ونتائج الحملات بالمسار نفسه (?kind=).
        if (in_array($request->query('kind'), \App\Http\Controllers\M01M02\LeadExportController::KINDS, true)) {
            return app(\App\Http\Controllers\M01M02\LeadExportController::class)($request, (string) $request->query('kind'));
        }

        $ids = array_filter(array_map('intval', (array) $request->query('ids', [])));

        $leads = Opportunity::where('organization_id', $user->organization_id)
            ->whereIn('branch_id', $this->scopeBranches($request))
            ->when($ids !== [], fn ($q) => $q->whereIn('id', $ids))
            ->with(['branch', 'academicYear', 'assignee', 'campaign:id,name'])
            ->orderByDesc('last_activity_at')
            ->get();

        app(\App\Services\AuditLogService::class)->log(
            'leads.exported', 'M02', null, null, null,
            ['count' => $leads->count(), 'selected' => $ids !== []],
            $user->id, $user->organization_id,
        );

        $columns = ['reference', 'guardian', 'relation', 'child', 'grade', 'branch', 'year', 'phone', 'email', 'stage', 'source', 'campaign', 'assignee', 'next_follow_up'];

        return response()->streamDownload(function () use ($leads, $columns) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM حتى يفتحه Excel بالعربية صحيحاً
            fputcsv($out, array_map(fn ($c) => __('messages.leads.export_cols.'.$c), $columns));
            foreach ($leads as $l) {
                fputcsv($out, [
                    $l->reference, $l->guardian_name, $l->guardian_relation, $l->full_name, $l->grade,
                    $l->branch?->name, $l->academicYear?->name, $l->phone, $l->email, $l->stage_label,
                    __('messages.leads.channels.'.$l->source), $l->campaign?->name, $l->assignee?->name,
                    $l->next_follow_up_at?->format('Y-m-d'),
                ]);
            }
            fclose($out);
        }, 'leads-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /* ------------------------------------------------------------------ */
    /* تبويب «التقديم» في ملف العميل — النموذج الموحد (11 حقلاً)            */
    /* ------------------------------------------------------------------ */

    /**
     * حفظ المسودة أو «مراجعة وإرسال» من داخل ملف العميل.
     * قواعد ملف التسليم: لا يُنشأ رقم طلب ولا يُحفظ حقل قبل اختيار العام (يرفضه الخادم أيضاً)؛
     * «مطلوب قبل الإرسال» يُفرض عند الإرسال فقط؛ ولا يُنقل المستخدم خارج ملف العميل.
     */
    public function saveApplication(Request $request, Opportunity $opportunity, ApplicationService $applications): RedirectResponse|Response
    {
        $user = $request->user();

        if ($opportunity->organization_id !== $user->organization_id || ! $this->canAccessRecord($request, $opportunity)) {
            return $this->denyRecord();
        }

        $submit = $request->input('intent') === 'submit';
        $beforeSend = $submit ? 'required' : 'nullable';

        $data = $request->validate([
            'application_id' => ['nullable', 'integer'],
            'branch_id' => ['required', 'integer', Rule::in($this->scopeBranches($request))],
            'grade' => ['required', 'string', 'max:40'],
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')->where('organization_id', $user->organization_id)],
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => [$beforeSend, 'nullable', 'string', 'max:60'],
            'birth_date' => [$beforeSend, 'nullable', 'date', 'before:today'],
            'english_name' => ['nullable', 'string', 'max:80'],
            'guardian_name' => ['required', 'string', 'max:80'],
            'guardian_relation' => [$beforeSend, 'nullable', Rule::in(config('schoolfinder.opportunity.relations', []))],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:120'],
        ], [], __('messages.applications.form.attributes'));

        $fields = collect($data)->except(['application_id'])->all();

        $application = filled($data['application_id'] ?? null)
            ? Application::where('organization_id', $user->organization_id)
                ->where('opportunity_id', $opportunity->id)
                ->where('status', 'draft')
                ->find($data['application_id'])
            : null;

        try {
            if ($application) {
                $application = $applications->update($user, $application, collect($fields)->except(['academic_year_id'])->all());
            } else {
                $application = $applications->createDraft($user, ['opportunity_id' => $opportunity->id, ...$fields]);
            }

            if ($submit) {
                $application = $applications->transition($user, $application, 'submitted');
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        return redirect()
            ->route('leads.show', ['opportunity' => $opportunity, 'tab' => 'application'])
            ->with('sf_toast', ['type' => 'success', 'message' => __('messages.applications.form.'.($submit ? 'submitted' : 'saved'), ['ref' => $application->reference])]);
    }

    /* ------------------------------------------------------------------ */
    /* إنشاء */
    /* ------------------------------------------------------------------ */

    public function store(Request $request): RedirectResponse|Response
    {
        if ($deny = $this->denyWrite($request)) {
            return $deny;
        }

        $user = $request->user();
        $branchIds = $this->scopeBranches($request);

        // C-2: الفرصة قد تكون ناقصة (بلا عام أو صف) — الوسم «جاهز» وأول حفظ للطلب هما ما يشترطانهما.
        $data = $request->validate([
            'branch_id' => ['required', 'integer', Rule::in($branchIds)],
            'academic_year_id' => ['nullable', 'integer'],
            'grade' => ['nullable', 'string', 'max:40'],
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['nullable', 'string', 'max:60'],
            'english_name' => ['nullable', 'string', 'max:80'],
            'birth_date' => ['nullable', 'date'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:120'],
            'guardian_name' => ['nullable', 'string', 'max:80'],
            'guardian_relation' => ['nullable', 'string', 'max:40'],
            'source' => ['required', Rule::in(config('schoolfinder.opportunity.channels'))],
            'notes' => ['nullable', 'string'],
        ]);

        if (filled($data['academic_year_id'] ?? null) && ! AcademicYear::where('organization_id', $user->organization_id)->whereKey($data['academic_year_id'])->exists()) {
            return back()->withErrors(['academic_year_id' => __('validation.exists', ['attribute' => __('messages.leads.field_year')])]);
        }

        $opportunity = $this->opportunities->create($user, $data);

        return redirect()
            ->route('leads.show', $opportunity)
            ->with('sf_toast', ['type' => 'success', 'message' => __('messages.leads.count').' «'.$opportunity->full_name.'»']);
    }

    /* ------------------------------------------------------------------ */
    /* ملف العميل (6 تبويبات بالضبط) */
    /* ------------------------------------------------------------------ */

    public function show(Request $request, Opportunity $opportunity): View|Response
    {
        if ($opportunity->organization_id !== $request->user()->organization_id || ! $this->canAccessRecord($request, $opportunity)) {
            return $this->denyRecord();
        }

        $tab = in_array($request->query('tab', 'overview'), ['overview', 'activity', 'inquiries', 'visits', 'tasks', 'application'], true)
            ? $request->query('tab', 'overview')
            : 'overview';

        $opportunity->load([
            'branch',
            'academicYear',
            'assignee',
            'creator',
            'closer',
            'inquiries.sender',
            'inquiries.assignee',
            'applications',
            'visits.responsible',
            'tasks.assignee',
            'internalNotes.author',
        ]);

        $opportunity->load(['campaign:id,name', 'applications.academicYear']);
        $events = $this->activityEvents($opportunity);
        // m01m02 (ص 8): مرشحات النشاط فعلية — النوع · الفترة · المنفّذ.
        $activityFilters = [
            'type' => in_array($request->query('type'), \App\Support\M01M02\LeadFile::ACTIVITY_TYPES, true) ? $request->query('type') : null,
            'period' => array_key_exists((string) $request->query('period'), \App\Support\M01M02\Periods::PERIODS) ? $request->query('period') : null,
            'actor' => $request->filled('actor') ? (int) $request->query('actor') : null,
        ];
        $activityActors = collect($events)->filter(fn ($e) => ! empty($e['by_id']))->mapWithKeys(fn ($e) => [(int) $e['by_id'] => $e['by']])->all();
        $shownEvents = \App\Support\M01M02\LeadFile::filterEvents($events, $activityFilters);
        $orgId = $request->user()->organization_id;
        $branchIds = $this->scopeBranches($request);

        // مسودة الطلب المفتوحة (إن وُجدت) تُكمل في تبويب «التقديم» نفسه، وما سواها يُعرض روابط إلى M04.
        $draft = $opportunity->applications->where('status', 'draft')->sortByDesc('id')->first();

        $user = $request->user();
        $canRecord = PermissionScopeService::can($user, 'M02', 'record');
        $canApply = PermissionScopeService::can($user, 'M04', 'record');

        // C-3: المحادثات (الجذر الوارد) بأبنائها؛ والرسائل القديمة غير المرتبطة بمحادثة تبقى ظاهرة كما هي.
        $threads = $opportunity->inquiries->filter(fn ($i) => $i->isThread())
            ->each(fn ($root) => $root->setRelation('messages', $opportunity->inquiries
                ->where('parent_id', $root->id)->sortBy(fn ($m) => [($m->sent_at ?? $m->created_at)?->timestamp ?? 0, $m->id])->values()))
            ->sortByDesc(fn ($r) => ($r->sent_at ?? $r->created_at)?->timestamp ?? 0)
            ->values();
        $loose = $opportunity->inquiries->filter(fn ($i) => $i->parent_id === null && ! $i->isThread())->values();

        return view('leads.show', [
            'lead' => $opportunity,
            'tab' => $tab,
            'canRecord' => $canRecord,
            'canApply' => $canApply,
            'threads' => $threads,
            'looseMessages' => $loose,
            'activeTasks' => $opportunity->tasks->filter(fn ($t) => TaskService::isActiveStatus($t->status))->values(),
            'weekStart' => TaskService::weekStartsOn($user->organization),
            'allowedStages' => $this->opportunities->allowedCrmStages($opportunity),
            'readyWhy' => LeadListService::markReadyBlocker($opportunity, $canRecord),
            'applyWhy' => LeadListService::startApplicationBlocker($opportunity, $canApply),
            'closeWhy' => LeadListService::closeBlocker($opportunity, $canRecord),
            'taskWhy' => $canRecord ? (($code = app(TaskService::class)->creationBlocker($opportunity)) ? __('api.errors.'.$code) : null) : __('m02.inquiry.reasons.no_permission'),
            'completeness' => OpportunityService::completeness($opportunity),
            'events' => $shownEvents,
            'allEventsCount' => count($events),
            'activityFilters' => $activityFilters,
            'activityActors' => $activityActors,
            'calls' => $opportunity->calls()->with('author:id,name')->get(),
            'assignedAt' => \App\Support\M01M02\LeadFile::assignedAt($opportunity),
            'callWhy' => $canRecord ? (($code = \App\Services\CallService::blocker($opportunity)) ? __('api.errors.'.$code) : null) : __('m02.inquiry.reasons.no_permission'),
            'nextAction' => OpportunityService::nextAction($opportunity),
            'outcome' => OpportunityService::outcome($opportunity),
            'upcomingVisit' => $opportunity->visits->where('status', 'scheduled')
                ->filter(fn ($v) => $v->scheduled_at?->isFuture())->sortBy('scheduled_at')->first(),
            'draft' => $draft,
            'otherApplications' => $opportunity->applications->where('status', '!=', 'draft')->sortByDesc('id')->values(),
            'formBranches' => $branchIds ? Branch::whereIn('id', $branchIds)->orderBy('sort')->get(['id', 'name']) : collect(),
            'gradeOptions' => Opportunity::where('organization_id', $orgId)->whereNotNull('grade')->distinct()->orderBy('grade')->pluck('grade')
                ->push($opportunity->grade)->filter()->unique()->values(),
            'relations' => config('schoolfinder.opportunity.relations', []),
            'proxyPolicy' => app(\App\Services\SettingService::class)->adoptedValue($request->user()->organization, 'guardianship_proxy_allowed'),
            'channels' => config('schoolfinder.opportunity.channels'),
            'inquiryStatuses' => config('schoolfinder.opportunity.inquiry_statuses'),
            'statuses' => OpportunityService::pipelineStatuses(),
            'assignees' => User::where('organization_id', $request->user()->organization_id)->where('is_active', true)->orderBy('name')->get(),
            'years' => AcademicYear::where('organization_id', $request->user()->organization_id)->orderByDesc('sort')->get(),
            'team' => User::where('organization_id', $request->user()->organization_id)->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    private function activityEvents(Opportunity $opportunity): array
    {
        $inquiryIds = $opportunity->inquiries()->pluck('id')->all();
        $visitIds = $opportunity->visits()->pluck('id')->all();
        $taskIds = $opportunity->tasks()->pluck('id')->all();

        $logs = AuditLog::query()
            ->where(function ($q) use ($opportunity, $inquiryIds, $visitIds, $taskIds) {
                $q->where(fn ($qq) => $qq->where('entity_type', $opportunity->getMorphClass())->where('entity_id', (string) $opportunity->id));
                if ($inquiryIds) {
                    $q->orWhere(fn ($qq) => $qq->where('entity_type', (new Inquiry)->getMorphClass())->whereIn('entity_id', array_map('strval', $inquiryIds)));
                }
                if ($visitIds) {
                    $q->orWhere(fn ($qq) => $qq->where('entity_type', (new Visit)->getMorphClass())->whereIn('entity_id', array_map('strval', $visitIds)));
                }
                if ($taskIds) {
                    $q->orWhere(fn ($qq) => $qq->where('entity_type', (new \App\Models\OpportunityTask)->getMorphClass())->whereIn('entity_id', array_map('strval', $taskIds)));
                }
            })
            // النطاق: سجل المؤسسة نفسها فقط — لا يُعرض حدث مؤسسة أخرى ولو تشابهت المعرّفات.
            ->where(fn ($q) => $q->where('organization_id', $opportunity->organization_id)->orWhereNull('organization_id'))
            ->with('user:id,name')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $events = [];

        // fx3-leads (ص 8): أحداث الزيارة بعنوان التصميم «حجز زيارة مدرسية — غدًا 10:30». سطر التدقيق هو المرجع
        // حين يوجد؛ وما لا سطر له (بيانات مستوردة/تجريبية) يُقرأ من أعمدة دورة حياة الموعد نفسها — لا يُخترع شيء.
        $visits = $opportunity->visits->keyBy('id');
        $visitType = fn (?Visit $v) => __('messages.visits.types.'.($v?->type ?: 'school_visit'));
        $visitCovered = [];

        foreach ($logs as $log) {
            // m01m02: المكالمات والملاحظات تُقرأ من جدوليهما (بنصّها ومدتها) — لا تُكرَّر من سطر التدقيق.
            // و«أُنشئت الفرصة» يحلّ محلّه سطر «دخول الفرصة» الثابت في آخر المجموعة (أدناه).
            if (in_array($log->action, ['opportunity.call_logged', 'opportunity.note_added', 'opportunity.created'], true)) {
                continue;
            }
            $type = 'system';
            $icon = 'refresh';
            $title = $log->action;

            if ($log->action === 'opportunity.created') {
                $title = 'أُنشئت الفرصة';
                $icon = 'user-plus';
            } elseif ($log->action === 'opportunity.status') {
                $title = __('messages.leads.status_changed_to').' «'.
                    OpportunityService::stageLabel($log->new_values['new'] ?? $log->old_values['new'] ?? '').'»';
                $icon = 'kanban';
            } elseif ($log->action === 'inquiry.created') {
                $directionKey = ($log->new_values['direction'] ?? 'in') === 'out' ? 'direction_out' : 'direction_in';
                $title = __('messages.leads.inquiry_created').' — '.
                    __('messages.leads.channels.'.($log->new_values['channel'] ?? 'other')).' ('.
                    __('messages.leads.'.$directionKey).')';
                $icon = ($log->new_values['direction'] ?? 'in') === 'out' ? 'send' : 'inbox';
            } elseif ($log->action === 'opportunity.updated') {
                $title = 'تعديل بيانات الفرصة';
                $icon = 'edit';
            } elseif (str_starts_with($log->action, 'visit.')) {
                $visit = $visits->get((int) $log->entity_id);
                $kind = match ($log->action) {
                    'visit.scheduled' => 'booked',
                    'visit.confirmed' => 'confirmed',
                    'visit.completed' => 'outcome',
                    'visit.cancelled' => 'cancelled',
                    default => null,
                };
                if ($kind !== null) {
                    $visitCovered[(int) $log->entity_id][$kind] = true;
                }
                $at = $log->new_values['scheduled_at'] ?? null;
                $when = \App\Support\M01M02\LeadFile::when($at ? \Illuminate\Support\Carbon::parse($at) : $visit?->scheduled_at);
                $result = $log->new_values['result'] ?? $log->old_values['result'] ?? null;
                [$title, $icon] = match ($log->action) {
                    'visit.scheduled' => [__('fx_leads.activity.visit_booked', ['type' => $visitType($visit), 'when' => $when]), 'calendar'],
                    'visit.confirmed' => [__('fx_leads.activity.visit_confirmed', ['type' => $visitType($visit), 'when' => $when]), 'check'],
                    'visit.rescheduled' => [__('fx_leads.activity.visit_rescheduled', ['type' => $visitType($visit), 'when' => $when]), 'calendar'],
                    'visit.completed' => [__('fx_leads.activity.visit_'.($result === 'no_show' ? 'no_show' : 'attended'), ['type' => $visitType($visit)]), $result === 'no_show' ? 'x' : 'check'],
                    'visit.cancelled' => [__('fx_leads.activity.visit_cancelled', ['type' => $visitType($visit)]), 'x'],
                    'visit.outcome_recorded' => [__('fx_leads.activity.visit_outcome', ['type' => $visitType($visit)]), 'note'],
                    default => [__('fx_leads.activity.visit_updated', ['type' => $visitType($visit)]), 'edit'],
                };
            } elseif (($m02 = $this->m02EventTitle($log)) !== null) {
                // Phase 2: أحداث CRM والمهام ومعالجة الاستفسارات — من سجل التدقيق نفسه، لا أحداث مصطنعة.
                [$title, $icon] = $m02;
            }

            $type = match (true) {
                str_starts_with($log->action, 'inquiry.') => 'inquiry',
                str_starts_with($log->action, 'visit.') => 'visit',
                str_starts_with($log->action, 'task.') => 'task',
                in_array($log->action, ['opportunity.stage_changed', 'opportunity.status', 'opportunity.closed', 'opportunity.reopened', 'application.created'], true) => 'stage',
                default => 'system',
            };

            $events[] = [
                'title' => $title,
                'by' => $log->user_id ? $log->user?->name : null,
                'by_id' => $log->user_id,
                'at' => $log->created_at,
                'icon' => $icon,
                'type' => $type,
                'link' => $type === 'visit' ? 'visits' : null,
            ];
        }

        // fx3-leads: ما لا سطر تدقيق له من دورة حياة الزيارة يُقرأ من أعمدتها (الحجز · التأكيد · النتيجة · الإلغاء).
        foreach ($visits as $visit) {
            $covered = $visitCovered[$visit->id] ?? [];
            $type = $visitType($visit);
            $rows = [];
            if (empty($covered['booked']) && $visit->created_at) {
                $rows[] = [__('fx_leads.activity.visit_booked', ['type' => $type, 'when' => \App\Support\M01M02\LeadFile::when($visit->scheduled_at)]), 'calendar', $visit->created_at, null];
            }
            if (empty($covered['confirmed']) && $visit->confirmed_at) {
                $rows[] = [__('fx_leads.activity.visit_confirmed', ['type' => $type, 'when' => \App\Support\M01M02\LeadFile::when($visit->scheduled_at)]), 'check', $visit->confirmed_at, null];
            }
            if (empty($covered['outcome']) && $visit->status === 'completed') {
                $key = $visit->result === 'no_show' ? 'no_show' : ($visit->result === 'attended' ? 'attended' : 'done');
                $rows[] = [__('fx_leads.activity.visit_'.$key, ['type' => $type]), $key === 'no_show' ? 'x' : 'check',
                    $visit->outcome_recorded_at ?? $visit->scheduled_at, $visit->outcome_recorded_by];
            }
            if (empty($covered['cancelled']) && $visit->status === 'cancelled') {
                $rows[] = [__('fx_leads.activity.visit_cancelled', ['type' => $type]).($visit->cancel_reason ? ' — '.$visit->cancel_reason : ''), 'x',
                    $visit->cancelled_at ?? $visit->updated_at, $visit->cancelled_by];
            }
            foreach ($rows as [$title, $icon, $at, $byId]) {
                if ($at === null || $at->isFuture()) {
                    continue; // حدث لم يقع بعد ليس نشاطًا.
                }
                $events[] = [
                    'title' => $title,
                    'by' => $byId ? User::find($byId)?->name : null,
                    'by_id' => $byId,
                    'at' => $at,
                    'icon' => $icon,
                    'type' => 'visit',
                    'link' => 'visits',
                ];
            }
        }

        // m01m02: المكالمات المسجَّلة (لوحة التصميم ص 8: «مكالمة صادرة · تم الرد — … · 4 دقائق»).
        foreach ($opportunity->calls()->with('author:id,name')->get() as $call) {
            $events[] = [
                'title' => $call->headline.($call->summary ? ' — '.$call->summary : ''),
                'by' => $call->author?->name,
                'by_id' => $call->created_by,
                'at' => $call->called_at,
                'icon' => 'phone',
                'type' => 'call',
                'meta' => $call->duration_minutes ? trans_choice('m01m02.calls.minutes', $call->duration_minutes, ['count' => $call->duration_minutes]) : null,
            ];
        }

        // m01m02: الملاحظات الداخلية بنصّها ووسم «داخلية».
        foreach ($opportunity->internalNotes()->with('author:id,name')->get() as $note) {
            $events[] = [
                'title' => __('m02.activity.note_added').': '.mb_substr($note->body, 0, 90),
                'by' => $note->author?->name,
                'by_id' => $note->created_by,
                'at' => $note->created_at,
                'icon' => 'note',
                'type' => 'note',
                'internal' => true,
            ];
        }

        // الاستفسارات نفسها أحداث تُعرض في النشاط (M02 S06 T2)
        foreach ($opportunity->inquiries as $inquiry) {
            $events[] = [
                'title' => __("messages.leads.direction_{$inquiry->direction}").' — '.$inquiry->channel_label,
                'by' => $inquiry->sender?->name,
                'by_id' => $inquiry->sent_by ?? null,
                'at' => $inquiry->sent_at ?? $inquiry->created_at,
                'icon' => $inquiry->direction === 'out' ? 'send' : 'inbox',
                'preview' => mb_substr($inquiry->content, 0, 90),
                'type' => 'inquiry',
                'link' => 'inquiries',
            ];
        }

        // fx3-leads (ص 8): «دخول الفرصة» سطرٌ في الخط الزمني — آخر سطر في مجموعة يومه — لا نصّ تذييل.
        if ($opportunity->created_at) {
            $events[] = [
                'title' => __('fx_leads.activity.entry', ['source' => __('messages.leads.channels.'.$opportunity->source)])
                    .($opportunity->campaign?->name ? ' · '.$opportunity->campaign->name : ''),
                'sub' => __('fx_leads.activity.entry_sub'),
                'by' => null,
                'by_id' => null,
                'at' => $opportunity->created_at,
                'icon' => 'document',
                'type' => 'stage',
                'entry' => true,
            ];
        }

        // الأحدث أولًا داخل كل يوم؛ وسطر الدخول آخر يومه دائمًا.
        usort($events, fn ($a, $b) => [$b['at']->format('Y-m-d'), empty($b['entry']), $b['at']->timestamp]
            <=> [$a['at']->format('Y-m-d'), empty($a['entry']), $a['at']->timestamp]);

        return $events;
    }

    /**
     * عنوان حدث M02 (Phase 2) من سجل التدقيق — null لما ليس منها.
     *
     * @return array{0: string, 1: string}|null
     */
    private function m02EventTitle(AuditLog $log): ?array
    {
        $new = (array) ($log->new_values ?? []);
        $old = (array) ($log->old_values ?? []);
        $stage = fn (?string $k) => $k ? OpportunityService::crmStageLabel($k) : '—';
        static $names = [];
        $user = function ($id) use (&$names) {
            if (! $id) {
                return __('messages.leads.list.unassigned');
            }

            return $names[$id] ??= (User::find($id)?->name ?? '—');
        };

        return match ($log->action) {
            'opportunity.stage_changed' => [__('m02.activity.stage_changed', ['from' => $stage($old['crm_stage'] ?? null), 'to' => $stage($new['crm_stage'] ?? null)]), 'kanban'],
            'opportunity.closed' => [__('m02.activity.closed', ['reason' => ($new['close_reason'] ?? '') === OpportunityService::LEGACY_CLOSE_REASON ? __('m02.outcome.legacy_reason') : ($new['close_reason'] ?? '—')]), 'x'],
            'opportunity.reopened' => [__('m02.activity.reopened'), 'refresh'],
            'opportunity.assigned' => [__('m02.activity.assigned', ['name' => $user($new['assigned_to'] ?? null)]), 'user-plus'],
            'opportunity.note_added' => [__('m02.activity.note_added'), 'note'],
            'inquiry.assigned' => [__('m02.activity.inquiry_assigned', ['name' => $user($new['assigned_to'] ?? null)]), 'user-plus'],
            'inquiry.started' => [__('m02.activity.inquiry_started'), 'inbox'],
            'inquiry.replied' => [__('m02.activity.inquiry_replied').(($new['counts_as_reply'] ?? true) ? '' : ' — '.__('m02.inquiry.delivery_failed')), 'send'],
            'inquiry.processing' => [__('m02.activity.inquiry_replied_status'), 'check'],
            'inquiry.closed' => [__('m02.activity.inquiry_closed'), 'check'],
            'inquiry.reopened' => [__('m02.activity.inquiry_reopened'), 'refresh'],
            'task.created' => [__('m02.activity.task_created', ['title' => $new['title'] ?? '—']), 'list-check'],
            'task.started' => [__('m02.activity.task_started'), 'list-check'],
            'task.completed' => [__('m02.activity.task_completed', ['result' => $new['result'] ?? '—']), 'check'],
            'task.postponed' => [__('m02.activity.task_postponed', ['reason' => $new['reason'] ?? '—']), 'clock'],
            'task.cancelled' => [__('m02.activity.task_cancelled', ['reason' => $new['reason'] ?? '—']), 'x'],
            'task.reassigned' => [__('m02.activity.task_reassigned', ['name' => $user($new['assigned_to'] ?? null)]), 'user-plus'],
            'application.created' => [__('m02.activity.application_created'), 'document'],
            default => null,
        };
    }

    /* ------------------------------------------------------------------ */
    /* تحديث البيانات + الحالة */
    /* ------------------------------------------------------------------ */

    public function update(Request $request, Opportunity $opportunity): RedirectResponse|Response
    {
        if ($opportunity->organization_id !== $request->user()->organization_id || ! $this->canAccessRecord($request, $opportunity)) {
            return $this->denyRecord();
        }

        if ($deny = $this->denyWrite($request)) {
            return $deny;
        }

        if (($request->input('assigned_to') ?? '') === '') {
            $request->merge(['assigned_to' => null]);
        }

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['nullable', 'string', 'max:60'],
            'english_name' => ['nullable', 'string', 'max:80'],
            'birth_date' => ['nullable', 'date'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:120'],
            'guardian_name' => ['nullable', 'string', 'max:80'],
            'guardian_relation' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string'],
            'assigned_to' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where('organization_id', $request->user()->organization_id),
            ],
            // C-2: استكمال فرصة ناقصة — العام والصف اختياريان ويُرسلان فقط إن عُدّلا.
            'grade' => ['sometimes', 'nullable', 'string', 'max:40'],
            'academic_year_id' => ['sometimes', 'nullable', 'integer', Rule::exists('academic_years', 'id')->where('organization_id', $request->user()->organization_id)],
        ]);

        try {
            $this->opportunities->update($request->user(), $opportunity, $data);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors($e->errors(), 'm02')->withInput();
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.leads.status_updated')]);
    }

    public function status(Request $request, Opportunity $opportunity): RedirectResponse|Response
    {
        if ($opportunity->organization_id !== $request->user()->organization_id || ! $this->canAccessRecord($request, $opportunity)) {
            return $this->denyRecord();
        }

        if ($deny = $this->denyWrite($request)) {
            return $deny;
        }

        $validator = Validator::make($request->all(), [
            'status' => ['required', Rule::in(OpportunityService::validStages())],
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->with('sf_toast', ['type' => 'error', 'message' => __('messages.leads.status_updated').' ✗']);
        }

        $this->opportunities->transition($request->user(), $opportunity, $validator->validated()['status']);

        return back()->with('sf_toast', [
            'type' => 'success',
            'message' => __('messages.leads.status_changed_to').' «'.OpportunityService::stageLabel($validator->validated()['status']).'»',
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* الاستفسارات */
    /* ------------------------------------------------------------------ */

    public function storeInquiry(Request $request, Opportunity $opportunity): RedirectResponse|Response
    {
        if ($opportunity->organization_id !== $request->user()->organization_id || ! $this->canAccessRecord($request, $opportunity)) {
            return $this->denyRecord();
        }

        if ($deny = $this->denyWrite($request)) {
            return $deny;
        }

        $validator = Validator::make($request->all(), [
            'channel' => ['required', Rule::in(config('schoolfinder.opportunity.channels'))],
            'direction' => ['required', Rule::in(['in', 'out'])],
            'content' => ['required', 'string', 'min:1', 'max:2000'],
            'status' => ['nullable', Rule::in(config('schoolfinder.opportunity.inquiry_statuses'))],
            // C-3: موضوع الاستفسار الجديد، أو ربط الرسالة بمحادثة قائمة على الفرصة نفسها (تتحقق منه الخدمة).
            'topic' => ['nullable', 'string', 'max:160'],
            'parent_id' => ['nullable', 'integer'],
        ]);

        if ($validator->fails()) {
            return back()
                ->withErrors([...$validator->errors()->toArray(), 'inquiry_form' => collect($validator->errors()->all())->implode(' • ')])
                ->withInput();
        }

        try {
            $this->opportunities->addInquiry($request->user(), $opportunity, $validator->validated());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors($e->errors(), 'm02')->withInput();
        }

        return redirect()->route('leads.show', ['opportunity' => $opportunity, 'tab' => 'inquiries'])
            ->with('sf_toast', ['type' => 'success', 'message' => __('messages.leads.inquiry_created')]);
    }
}
