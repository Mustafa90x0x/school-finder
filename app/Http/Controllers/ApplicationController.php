<?php

namespace App\Http\Controllers;

use App\Http\Requests\Filters\ApplicationIndexRequest;
use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Interview;
use App\Models\Opportunity;
use App\Models\User;
use App\Services\ApplicationService;
use App\Services\M04\AdmissionQueueService;
use App\Services\M04\AdmissionState;
use App\Services\PermissionScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ApplicationController extends Controller
{
    public function __construct(private ApplicationService $applications) {}

    /* ------------------------------------------------------------------ */
    /* نطاق السجل */
    /* ------------------------------------------------------------------ */

    private function canAccessRecord(Request $request, Application $application): bool
    {
        $user = $request->user();

        if (PermissionScopeService::coversAllBranches($user, $user->organization_id)) {
            return true;
        }

        return in_array($application->branch_id, PermissionScopeService::branchScope($user, $user->organization_id), true);
    }

    private function denyRecord(): Response
    {
        return response()->view('errors.permission', [
            'module' => 'M04',
            'requiredPermission' => 'm04.record',
            'record' => true,
            'outOfScope' => true,
        ], 403);
    }

    private function scopeBranches(Request $request): array
    {
        $user = $request->user();

        return PermissionScopeService::coversAllBranches($user, $user->organization_id)
            ? Branch::where('organization_id', $user->organization_id)->pluck('id')->all()
            : PermissionScopeService::branchScope($user, $user->organization_id);
    }

    /* ------------------------------------------------------------------ */
    /* القائمة */
    /* ------------------------------------------------------------------ */

    /**
     * مرشحات «الحالة» في القائمة (تصميم M04 S01): حالات الطلب الفعلية،
     * وحالات مشتقة: يحتاج استكمالًا · تنتظر تقييمًا أو مقابلة · تنتظر قرارًا · مقبولة.
     * الحالة المشتقة لا تُخزَّن؛ تُحسب من المستندات والقرار لحظة العرض.
     */
    public const LIST_STATUSES = ['draft', 'submitted', 'docs_review', 'needs_completion', 'awaiting_eval', 'awaiting_decision', 'accepted', 'enrolled', 'waitlist', 'rejected', 'withdrawn'];

    /** تظهر في شريط الحالات؛ البقية تحت «عروض أخرى». */
    public const PRIMARY_STATUSES = ['draft', 'submitted', 'docs_review', 'needs_completion', 'awaiting_eval', 'awaiting_decision', 'accepted'];

    public static function applyListStatus($q, string $status)
    {
        $missingDocs = fn ($qq) => $qq->whereHas('documents', fn ($d) => $d->where('required', true)->whereIn('status', ['missing', 'rejected']));

        return match ($status) {
            'needs_completion' => $missingDocs($q->whereIn('status', ['submitted', 'docs_review'])),
            'awaiting_eval' => $q->whereIn('status', ['evaluation', 'interview']),
            'awaiting_decision' => $q->where('status', 'decision')->whereNull('decision_type'),
            'accepted' => $q->where('decision_type', 'accept'),
            'waitlist' => $q->where('decision_type', 'waitlist'),
            'rejected' => $q->where('decision_type', 'reject'),
            default => $q->where('status', $status),
        };
    }

    public function index(ApplicationIndexRequest $request): View|Response
    {
        $user = $request->user();
        $orgId = $user->organization_id;
        $branchIds = $this->scopeBranches($request);

        $tab = (string) $request->query('tab', 'all');
        $activeTab = in_array($tab, ['documents', 'interviews', 'decisions', 'enrolled'], true) ? $tab : 'all';
        $search = trim((string) $request->query('search', ''));
        $filters = [
            'status' => $request->query('status'),
            'stage' => $request->query('stage'),
            'branch' => $request->query('branch'),
            'grade' => $request->query('grade'),
            'year' => $request->query('year'),
            'assignee' => $request->query('assignee'),
            'source' => $request->query('source'),
            'type' => $request->query('type'),
            'kind' => $request->query('kind'),
            'assessor' => $request->query('assessor'),
        ];

        $base = Application::query()
            ->where('organization_id', $orgId)
            ->where(function ($q) use ($branchIds) {
                return $branchIds ? $q->whereIn('branch_id', $branchIds) : $q->whereRaw('1 = 0');
            });

        /*
         * تبويبات الموديول الخمسة (لوحة التصميم ص 6، 20–23): كل الطلبات · مراجعة المستندات ·
         * التقييم والمقابلات · القرارات · التسجيل. العدّاد على كل طابور = ما ينتظر إجراءً فيه.
         */
        $counts = ['all' => (clone $base)->count()] + AdmissionQueueService::tabCounts($user);

        $shared = [
            'tab' => $tab,
            'activeTab' => $activeTab,
            'counts' => $counts,
            'filters' => $filters,
            'branches' => $branchIds ? Branch::whereIn('id', $branchIds)->orderBy('sort')->get() : collect(),
            'years' => AcademicYear::where('organization_id', $orgId)->orderByDesc('sort')->get(),
            'grades' => (clone $base)->whereNotNull('grade')->distinct()->orderBy('grade')->pluck('grade'),
            'team' => User::where('organization_id', $orgId)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'canExport' => PermissionScopeService::can($user, 'M04', 'export'),
            'canWrite' => PermissionScopeService::can($user, 'M04', 'record'),
            'canPreview' => PermissionScopeService::can($user, 'M04', 'document'),
            'search' => $search,
        ];

        if ($activeTab !== 'all') {
            return $this->queue($request, $activeTab, $shared);
        }

        // شريط العروض يُحسب داخل بقية المرشحات (عدا العرض نفسه).
        $scoped = (clone $base)
            ->when($search !== '', fn ($q) => $q->where(fn ($qq) => $qq->where('first_name', 'like', '%'.$search.'%')
                ->orWhere('last_name', 'like', '%'.$search.'%')
                ->orWhere('phone', 'like', '%'.$search.'%')
                ->orWhere('guardian_name', 'like', '%'.$search.'%')
            ))
            ->when($filters['branch'] && in_array((int) $filters['branch'], $branchIds, true), fn ($q) => $q->where('branch_id', $filters['branch']))
            ->when($filters['grade'], fn ($q) => $q->where('grade', $filters['grade']))
            ->when($filters['year'], fn ($q) => $q->where('academic_year_id', $filters['year']))
            ->when($filters['assignee'] === 'none', fn ($q) => $q->whereNull('assigned_to'))
            ->when($filters['assignee'] && $filters['assignee'] !== 'none', fn ($q) => $q->where('assigned_to', $filters['assignee']))
            ->when($filters['source'], fn ($q) => $q->whereHas('opportunity', fn ($o) => $o->where('source', $filters['source'])));

        $stageCounts = ['all' => (clone $scoped)->count()];
        foreach (AdmissionState::STAGES as $key) {
            $stageCounts[$key] = AdmissionState::applyStage(clone $scoped, $key)->count();
        }

        // ?status= القديم (روابط الرئيسية والـ API) باقٍ بجانب ?stage= الجديد.
        $status = in_array($filters['status'], self::LIST_STATUSES, true) ? $filters['status'] : null;
        $stage = in_array($filters['stage'], AdmissionState::STAGES, true) ? $filters['stage'] : null;
        $hasFilters = $search !== '' || $filters['branch'] || $filters['grade'] || $filters['year'] || $filters['assignee'] || $filters['source'];

        $applications = (clone $scoped)
            ->when($status, fn ($q) => self::applyListStatus($q, $status))
            ->when($stage, fn ($q) => AdmissionState::applyStage($q, $stage))
            ->with(['branch', 'academicYear', 'opportunity.campaign:id,name', 'assignee', 'documents', 'interviews', 'exceptionRecords', 'organization'])
            ->orderByDesc('last_activity_at')
            ->orderByDesc('id')
            ->paginate((int) config('m04.per_page', 6))
            ->withQueryString();

        return view('applications.index', $shared + [
            'stageCounts' => $stageCounts,
            'statusCounts' => $stageCounts,
            'applications' => $applications,
            'filters' => $filters + ['status' => $status, 'stage' => $stage],
            'hasFilters' => (bool) $hasFilters,
        ]);
    }

    /** طوابير M04 (ص 20–23): نفس رأس الموديول، وصفوف/عروض من AdmissionQueueService. */
    private function queue(ApplicationIndexRequest $request, string $tab, array $shared): View
    {
        $user = $request->user();
        $f = $shared['filters'];
        $per = (int) config('m04.per_page', 6);
        $page = max(1, (int) $request->query('page', 1));
        $view = (string) $request->query('view', '');

        $data = match ($tab) {
            'documents' => AdmissionQueueService::documents($user, $f, $view ?: 'review', $per),
            'interviews' => AdmissionQueueService::assessments($user, $f, $view ?: 'all', $per, $page),
            'decisions' => AdmissionQueueService::decisions($user, $f, $view ?: 'ready', $per),
            'enrolled' => AdmissionQueueService::enrollment($user, $f, $view ?: 'all', $per, $page),
        };

        $data['viewCounts'] = $data['counts'];
        unset($data['counts']);

        $hasFilters = (bool) ($f['branch'] || $f['grade'] || $f['assignee'] || $f['type'] || $f['kind'] || $f['assessor'] || $f['year']);

        return view('applications.queues.'.$tab, $shared + $data + [
            'hasFilters' => $hasFilters,
            'organization' => $user->organization,
        ]);
    }

    /** تصدير القائمة الحالية CSV (الصلاحية m04.export) بالمرشحات نفسها. */
    public function export(ApplicationIndexRequest $request): Response
    {
        $user = $request->user();

        if (! PermissionScopeService::can($user, 'M04', 'export')) {
            return response()->view('errors.permission', ['module' => 'M04', 'requiredPermission' => 'm04.export'], 403);
        }

        $status = in_array($request->query('status'), self::LIST_STATUSES, true) ? $request->query('status') : null;

        $stage = in_array($request->query('stage'), AdmissionState::STAGES, true) ? $request->query('stage') : null;
        $single = $request->query('application');
        $tab = (string) $request->query('tab', '');

        $rows = Application::where('organization_id', $user->organization_id)
            ->whereIn('branch_id', $this->scopeBranches($request))
            ->when($status, fn ($q) => self::applyListStatus($q, $status))
            // M04 (ص 6، 20–23): شريحة المعالجة، وتصدير صف واحد، وتصدير طابور.
            ->when($stage, fn ($q) => AdmissionState::applyStage($q, $stage))
            ->when($single, fn ($q) => $q->whereKey((int) $single))
            ->when($tab === 'documents', fn ($q) => $q->whereNotIn('status', ['draft', 'withdrawn'])->whereHas('documents', fn ($d) => $d->where('status', 'submitted')))
            ->when($tab === 'interviews', fn ($q) => $q->whereIn('status', ['evaluation', 'interview']))
            ->when($tab === 'decisions', fn ($q) => $q->where('status', 'decision'))
            ->when($tab === 'enrolled', fn ($q) => $q->where('decision_type', 'accept'))
            ->with(['branch', 'academicYear', 'opportunity.campaign:id,name', 'assignee', 'documents', 'interviews'])
            ->orderByDesc('last_activity_at')
            ->get();

        app(\App\Services\AuditLogService::class)->log(
            'applications.exported', 'M04', null, null, null,
            ['count' => $rows->count(), 'status' => $status, 'stage' => $stage, 'tab' => $tab ?: null, 'application' => $single ? (int) $single : null],
            $user->id, $user->organization_id,
        );

        $cols = ['reference', 'student', 'guardian', 'source', 'grade', 'branch', 'year', 'processing', 'next', 'decision', 'enrollment', 'missing', 'assignee'];

        return response()->streamDownload(function () use ($rows, $cols) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn ($c) => __('messages.applications.list.col_'.$c), $cols));
            foreach ($rows as $a) {
                $st = ApplicationService::listState($a);
                fputcsv($out, [
                    $a->reference, $a->full_name, $a->guardian_name, $this->sourceLabel($a), $a->grade, $a->branch?->name, $a->academicYear?->name,
                    $st['processing']['label'], $st['next'] ?? '', $st['decision']['label'] ?? '', $st['enrollment']['label'] ?? '', $st['missing']['label'] ?? '', $a->assignee?->name,
                ]);
            }
            fclose($out);
        }, 'applications-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** مصدر الطلب: «إعلان · اسم الحملة» إن نُسبت الفرصة، وإلا قناة أول تواصل. */
    public static function sourceLabel(Application $a): string
    {
        $o = $a->opportunity;
        if ($o === null) {
            return '—';
        }
        if ($o->campaign) {
            return __('messages.applications.list.source_ad', ['name' => $o->campaign->name]);
        }

        return __('messages.leads.channels.'.$o->source);
    }

    /* ------------------------------------------------------------------ */
    /* إنشاء مسودة (من تبويب التقديم في ملف العميل) */
    /* ------------------------------------------------------------------ */

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $branchIds = $this->scopeBranches($request);

        $data = $request->validate([
            'opportunity_id' => ['required', 'integer'],
            'academic_year_id' => ['required', 'integer'],
        ]);

        $opportunity = Opportunity::where('organization_id', $user->organization_id)->find($data['opportunity_id']);
        if (! $opportunity || ! in_array($opportunity->branch_id, $branchIds, true)) {
            return back()->withErrors(['opportunity_id' => __('validation.exists', ['attribute' => 'opportunity'])]);
        }

        if (! AcademicYear::where('organization_id', $user->organization_id)->whereKey($data['academic_year_id'])->exists()) {
            return back()->withErrors(['academic_year_id' => __('validation.exists', ['attribute' => __('messages.applications.field_year')])]);
        }

        $application = $this->applications->createDraft($user, $data);

        // بدء الطلب لا ينقل المستخدم خارج ملف العميل (ملف التسليم ص 9): يبقى في تبويب «التقديم»،
        // ويظهر رقم الطلب هناك مع رابط اختياري لفتحه في M04.
        return redirect()
            ->route('leads.show', ['opportunity' => $opportunity, 'tab' => 'application'])
            ->with('sf_toast', ['type' => 'success', 'message' => __('messages.applications.creation_success').' #'.$application->id]);
    }

    /* ------------------------------------------------------------------ */
    /* طلب تقديم جديد من داخل M04 (زر «طلب جديد» في «كل الطلبات») */
    /* ------------------------------------------------------------------ */

    /**
     * صفحة «طلب تقديم جديد»: النموذج الأساسي من المنصة (11 حقلًا) + الحقول التي أضافتها المؤسسة
     * (سياسة القبول · M11 S04) + البحث عن تكرار قبل الإنشاء. ?opportunity= يفتح النموذج من ملف عميل قائم.
     */
    public function create(Request $request): View|Response
    {
        $user = $request->user();
        $orgId = $user->organization_id;
        $branchIds = $this->scopeBranches($request);

        $opportunity = null;
        if (filled($request->query('opportunity'))) {
            $opportunity = Opportunity::where('organization_id', $orgId)->find((int) $request->query('opportunity'));
            if ($opportunity && ! in_array($opportunity->branch_id, $branchIds, true)) {
                return $this->denyRecord();
            }
        }

        // البحث عن تكرار: ولي أمر (الاسم/الهاتف/البريد) أو طفل (الاسم).
        $lookup = in_array($request->query('lookup'), ['guardian', 'child'], true) ? $request->query('lookup') : null;
        $lookupQ = trim((string) $request->query('q', ''));
        $matches = collect();
        if ($lookup && $lookupQ !== '' && $branchIds) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $lookupQ).'%';
            $matches = Opportunity::where('organization_id', $orgId)
                ->whereIn('branch_id', $branchIds)
                ->where(function ($q) use ($lookup, $like) {
                    if ($lookup === 'guardian') {
                        $q->where('guardian_name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like);
                    } else {
                        $q->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('english_name', 'like', $like);
                    }
                })
                ->with(['branch:id,name', 'academicYear:id,name'])
                ->orderByDesc('last_activity_at')
                ->limit(8)
                ->get();
        }

        return view('applications.create', [
            'canWrite' => PermissionScopeService::can($user, 'M04', 'record'),
            'opportunity' => $opportunity,
            'branches' => $branchIds ? Branch::whereIn('id', $branchIds)->orderBy('sort')->get(['id', 'name']) : collect(),
            'years' => AcademicYear::where('organization_id', $orgId)->orderByDesc('sort')->get(['id', 'name']),
            'gradeOptions' => Opportunity::where('organization_id', $orgId)->whereNotNull('grade')->distinct()->orderBy('grade')->pluck('grade')
                ->merge(Application::where('organization_id', $orgId)->whereNotNull('grade')->distinct()->pluck('grade'))
                ->push($opportunity?->grade)->filter()->unique()->sort()->values(),
            'relations' => config('schoolfinder.opportunity.relations', []),
            'extraFields' => \App\Models\AdmissionFormField::where('organization_id', $orgId)
                ->where(fn ($q) => $q->whereNull('branch_id')->orWhereIn('branch_id', $branchIds ?: [0]))
                ->with('branch:id,name')->orderBy('sort')->orderBy('id')->get(),
            'lookup' => $lookup,
            'lookupQ' => $lookupQ,
            'matches' => $matches,
        ]);
    }

    /** حفظ أول مسودة من صفحة «طلب تقديم جديد» ثم فتح ملف الطلب. */
    public function storeNew(Request $request, \App\Services\OpportunityService $opportunities): RedirectResponse|Response
    {
        $user = $request->user();
        $orgId = $user->organization_id;
        $branchIds = $this->scopeBranches($request);

        if (! PermissionScopeService::can($user, 'M04', 'record')) {
            return response()->view('errors.permission', ['module' => 'M04', 'requiredPermission' => 'm04.record'], 403);
        }

        $data = $request->validate([
            'opportunity_id' => ['nullable', 'integer'],
            'branch_id' => ['required', 'integer', Rule::in($branchIds)],
            'grade' => ['required', 'string', 'max:40'],
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')->where('organization_id', $orgId)],
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['nullable', 'string', 'max:60'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'english_name' => ['nullable', 'string', 'max:80'],
            'guardian_name' => ['required', 'string', 'max:80'],
            'guardian_relation' => ['nullable', Rule::in(config('schoolfinder.opportunity.relations', []))],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:120'],
            'extra' => ['nullable', 'array'],
            'extra.*' => ['nullable', 'string', 'max:2000'],
        ], [], __('messages.applications.form.attributes'));

        $fields = collect($data)->except(['opportunity_id', 'extra'])->all();

        // 1) ملف العميل: المختار من البحث، أو المطابق بالهاتف والاسم، وإلا يُنشأ ملف جديد مرتبط.
        $opportunity = null;
        if (filled($data['opportunity_id'] ?? null)) {
            $opportunity = Opportunity::where('organization_id', $orgId)->whereIn('branch_id', $branchIds)->find($data['opportunity_id']);
            if (! $opportunity) {
                return back()->withErrors(['opportunity_id' => __('validation.exists', ['attribute' => __('m04.create.client_file')])])->withInput();
            }
        } else {
            $opportunity = Opportunity::where('organization_id', $orgId)
                ->whereIn('branch_id', $branchIds)
                ->where('phone', $data['phone'])
                ->where('first_name', $data['first_name'])
                ->first();
        }

        if (! $opportunity) {
            $opportunity = $opportunities->create($user, [...$fields, 'source' => 'other']);
        }

        // 2) قيم الحقول المضافة من المؤسسة تُحفظ في ملاحظات الطلب (لا يوجد جدول قيم مخصص بعد).
        $extraFields = \App\Models\AdmissionFormField::where('organization_id', $orgId)->whereIn('id', array_keys($data['extra'] ?? []))->get()->keyBy('id');
        $notes = collect($data['extra'] ?? [])
            ->filter(fn ($v, $id) => filled($v) && $extraFields->has($id))
            ->map(fn ($v, $id) => $extraFields[$id]->name.': '.$v)
            ->implode("\n");

        try {
            $application = $this->applications->createDraft($user, ['opportunity_id' => $opportunity->id, ...$fields]);
            if ($notes !== '') {
                $application = $this->applications->update($user, $application, ['notes' => $notes]);
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        return redirect()
            ->route('applications.show', $application)
            ->with('sf_toast', ['type' => 'success', 'message' => __('messages.applications.form.saved', ['ref' => $application->reference])]);
    }

    /* ------------------------------------------------------------------ */
    /* ملف الطلب (5 تبويبات) */
    /* ------------------------------------------------------------------ */

    public function show(Request $request, Application $application): View|Response
    {
        if ($application->organization_id !== $request->user()->organization_id || ! $this->canAccessRecord($request, $application)) {
            return $this->denyRecord();
        }

        // تبويبات السجل الخمسة (M04 S03): ملخص وبيانات · المستندات · التقييم والمقابلة · القرار والتسجيل · النشاط.
        // «interviews» القديم صار جزءاً من «evaluation» — يُقبل للروابط المحفوظة.
        $tab = (string) $request->query('tab', 'overview');
        $tab = $tab === 'interviews' ? 'evaluation' : $tab;
        $tab = in_array($tab, ['overview', 'documents', 'evaluation', 'decision', 'activity'], true) ? $tab : 'overview';

        $application->load([
            'branch',
            'academicYear',
            'organization',
            'opportunity.branch',
            'opportunity.inquiries',
            'opportunity.campaign:id,name',
            'assignee',
            'decisionMaker',
            'documents.versions.uploader',
            'interviews.interviewer',
            'interviews.outcomeRecorder',
            'interviews.outcomeApprover',
            'decisions.decider',
            'completionRequests.document',
            'exceptionRecords.recorder',
        ]);

        $events = $this->activityEvents($application);
        $user = $request->user();

        return view('applications.show', [
            // M04 (لوحة التصميم ص 16–19): صلاحيات الأزرار ومصادر البطاقات.
            'canWrite' => PermissionScopeService::can($user, 'M04', 'record'),
            'canPreview' => PermissionScopeService::can($user, 'M04', 'document'),
            'canSeats' => PermissionScopeService::canViewModule($user, 'M05'),
            'acceptBlocked' => $this->applications->acceptBlockedByMissingInterview($application),
            'timeline' => \App\Services\M04\ApplicationTimeline::build($application),
            'team' => User::where('organization_id', $user->organization_id)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'application' => $application,
            'tab' => $tab,
            'events' => $events,
            'statuses' => ApplicationService::pipelineStatuses(),
            'decisionTypes' => config('schoolfinder.application.decision_types'),
            'years' => AcademicYear::where('organization_id', $request->user()->organization_id)->orderByDesc('sort')->get(),
            'assignees' => User::where('organization_id', $request->user()->organization_id)->where('is_active', true)->orderBy('name')->get(),
            'interviewers' => User::where('organization_id', $request->user()->organization_id)->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    /** أحداث M04 الجديدة في نشاط الطلب: الإجراء => [مفتاح النص، الأيقونة]. */
    private const M04_EVENTS = [
        'application.decision_revised' => ['decision_revised', 'check'],
        'application.document_rejected' => ['document_rejected', 'document-text'],
        'application.completion_requested' => ['completion_requested', 'document-text'],
        'application.assigned' => ['assigned', 'user-circle'],
        'application.exception' => ['exception', 'refresh'],
        'assessment.result' => ['assessment_result', 'check'],
        'assessment.attendance' => ['assessment_attendance', 'calendar'],
        'assessment.rescheduled' => ['assessment_rescheduled', 'calendar'],
        'assessment.approved' => ['assessment_approved', 'check'],
        'assessment.assigned' => ['assessment_assigned', 'user-circle'],
        'seat.hold_created' => ['hold_created', 'grid'],
        'seat.hold_extended' => ['hold_extended', 'grid'],
        'seat.hold_released' => ['hold_released', 'grid'],
        'seat.registered' => ['registered', 'check-badge'],
    ];

    private function activityEvents(Application $application): array
    {
        $logs = AuditLog::query()
            ->where(fn ($q) => $q->where(fn ($qq) => $qq->where('entity_type', $application->getMorphClass())->where('entity_id', (string) $application->id))
                ->orWhere(fn ($qq) => $qq->where('entity_type', (new ApplicationDocument)->getMorphClass())
                    ->whereIn('entity_id', $application->documents()->pluck('id')->map(fn ($id) => (string) $id)))
                ->orWhere(fn ($qq) => $qq->where('entity_type', (new Interview)->getMorphClass())
                    ->whereIn('entity_id', $application->interviews()->pluck('id')->map(fn ($id) => (string) $id)))
            )
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        $events = [];

        foreach ($logs as $log) {
            $type = 'system';
            $icon = 'refresh';
            $title = $log->action;

            if ($log->action === 'application.created') {
                $title = __('messages.applications.created_event');
                $icon = 'document';
            } elseif ($log->action === 'application.status') {
                $title = __('messages.applications.status_changed_to').' «'.
                    ApplicationService::statusLabel($log->new_values['new'] ?? $log->old_values['new'] ?? '').'»';
                $icon = 'kanban';
            } elseif ($log->action === 'application.decision') {
                $key = $log->new_values['decision_type'] ?? '';
                $title = __('messages.applications.decision_recorded').' — '.ApplicationService::decisionLabel($key);
                $icon = 'check';
            } elseif ($log->action === 'application.document') {
                $title = __('messages.applications.document_event');
                $icon = 'document-text';
            } elseif ($log->action === 'interview.scheduled') {
                $title = __('messages.applications.interview_scheduled_event');
                $icon = 'calendar';
            } elseif ($log->action === 'application.updated') {
                $title = __('messages.applications.updated_event');
                $icon = 'edit';
            } elseif (array_key_exists($log->action, self::M04_EVENTS)) {
                // M04 (لوحة التصميم ص 17–19): أحداث المراجعة والتقييم والقرار والحجز.
                [$key, $icon] = self::M04_EVENTS[$log->action];
                $title = __('m04.activity.'.$key);
            }

            $events[] = [
                'title' => $title,
                'by' => $log->user_id ? $log->user?->name : null,
                'at' => $log->created_at,
                'icon' => $icon,
            ];
        }

        usort($events, fn ($a, $b) => $b['at']->timestamp <=> $a['at']->timestamp);

        return $events;
    }

    /* ------------------------------------------------------------------ */
    /* تحديث البيانات + الحالة */
    /* ------------------------------------------------------------------ */

    public function update(Request $request, Application $application): RedirectResponse
    {
        if ($application->organization_id !== $request->user()->organization_id || ! $this->canAccessRecord($request, $application)) {
            return $this->denyRecord();
        }

        if (($request->input('assigned_to') ?? '') === '') {
            $request->merge(['assigned_to' => null]);
        }

        $data = $request->validate([
            'grade' => ['nullable', 'string', 'max:40'],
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
        ]);

        $this->applications->update($request->user(), $application, $data);

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.applications.status_updated')]);
    }

    public function status(Request $request, Application $application): RedirectResponse
    {
        if ($application->organization_id !== $request->user()->organization_id || ! $this->canAccessRecord($request, $application)) {
            return $this->denyRecord();
        }

        $validator = Validator::make($request->all(), [
            'status' => ['required', Rule::in(ApplicationService::validStatuses())],
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->with('sf_toast', ['type' => 'error', 'message' => __('messages.applications.status_updated').' ✗']);
        }

        $this->applications->transition($request->user(), $application, $validator->validated()['status']);

        return back()->with('sf_toast', [
            'type' => 'success',
            'message' => __('messages.applications.status_changed_to').' «'.ApplicationService::statusLabel($validator->validated()['status']).'»',
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* القرار */
    /* ------------------------------------------------------------------ */

    public function decision(Request $request, Application $application): RedirectResponse
    {
        if ($application->organization_id !== $request->user()->organization_id || ! $this->canAccessRecord($request, $application)) {
            return $this->denyRecord();
        }

        $validator = Validator::make($request->all(), [
            'decision_type' => ['required', Rule::in(config('schoolfinder.application.decision_types'))],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'decision_form' => collect($validator->errors()->all())->implode(' • ')]);
        }

        $this->applications->recordDecision($request->user(), $application, $validator->validated());

        return redirect()->route('applications.show', ['application' => $application, 'tab' => 'decision'])
            ->with('sf_toast', ['type' => 'success', 'message' => __('messages.applications.decision_recorded')]);
    }

    /* ------------------------------------------------------------------ */
    /* المقابلات */
    /* ------------------------------------------------------------------ */

    public function storeInterview(Request $request, Application $application): RedirectResponse
    {
        if ($application->organization_id !== $request->user()->organization_id || ! $this->canAccessRecord($request, $application)) {
            return $this->denyRecord();
        }

        $validator = Validator::make($request->all(), [
            'scheduled_at' => ['required', 'date', 'after:now'],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:480'],
            'location' => ['nullable', 'string', 'max:120'],
            'interviewer_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where('organization_id', $request->user()->organization_id),
            ],
            'notes' => ['nullable', 'string'],
        ]);

        if ($validator->fails()) {
            return back()
                ->withErrors([...$validator->errors()->toArray(), 'interview_form' => collect($validator->errors()->all())->implode(' • ')])
                ->withInput();
        }

        $this->applications->scheduleInterview($request->user(), $application, $validator->validated());

        return redirect()->route('applications.show', ['application' => $application, 'tab' => 'evaluation'])
            ->with('sf_toast', ['type' => 'success', 'message' => __('messages.applications.interview_scheduled')]);
    }

    /* ------------------------------------------------------------------ */
    /* المستندات */
    /* ------------------------------------------------------------------ */

    public function setDocument(Request $request, Application $application, ApplicationDocument $document): RedirectResponse
    {
        if ($application->organization_id !== $request->user()->organization_id || ! $this->canAccessRecord($request, $application)) {
            return $this->denyRecord();
        }

        if ($document->application_id !== $application->id) {
            abort(404);
        }

        $validator = Validator::make($request->all(), [
            'status' => ['required', Rule::in(['missing', 'submitted', 'approved'])],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'document_form' => collect($validator->errors()->all())->implode(' • ')]);
        }

        $this->applications->setDocumentStatus($request->user(), $application, $document, $validator->validated()['status']);

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.applications.document_updated')]);
    }
}
