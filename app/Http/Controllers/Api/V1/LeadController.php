<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ErrorCode;
use App\Http\Api\ApiEnvelope;
use App\Http\Resources\ApplicationBriefResource;
use App\Http\Resources\InquiryResource;
use App\Http\Resources\OpportunityBriefResource;
use App\Http\Resources\OpportunityResource;
use App\Http\Resources\Refs;
use App\Http\Resources\TaskResource;
use App\Http\Resources\VisitResource;
use App\Models\AcademicYear;
use App\Models\AdsCampaign;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Inquiry;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\Visit;
use App\Services\LeadListService;
use App\Services\OpportunityService;
use App\Services\TaskService;
use App\Services\SubscriptionLimitWarning;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * M02 — الفرص (leads).
 *
 * يحاكي تبويبات الويب الستة (all/active/week/followups/enrolled/
 * inquiries/stages) لأن الواجهة تُبنى على تطبيق قائم، وإعادة
 * تصميم التنقّل ليست مهمّة هذه المرحلة.
 */
class LeadController extends ApiController
{
    public function __construct(
    private readonly OpportunityService $opportunities,
    private readonly SubscriptionLimitWarning $limits,
) {}

    /**
     * GET /leads
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tab' => ['nullable', 'in:all,active,week,followups,enrolled,inquiries,stages'],
            'search' => ['nullable', 'string', 'max:120'],
            'branch_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'max:20'],
            'academic_year_id' => ['nullable', 'integer'],
            'campaign_id' => ['nullable', 'integer'],
            'assigned_to' => ['nullable', 'integer'],
            'grade' => ['nullable', 'string', 'max:40'],
            // تخصّ تبويب الاستفسارات فقط؛ بقية التبويبات تتجاهلها. Exist
            // channels checked in inquiriesTab against the config so the
            // rejection uses the same envelope as every other bad filter.
            'channel' => ['nullable', 'string', 'max:40'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            // Phase 2 (مضاف): العروض المحفوظة (PDF ص 3) ومرشحات CRM — قيمة خارج المفردات ترفض (422) لا تُهمل.
            'view' => ['nullable', Rule::in(LeadListService::VIEWS)],
            'crm_stage' => ['nullable', Rule::in(OpportunityService::crmStageKeys())],
            'outcome' => ['nullable', Rule::in((array) config('schoolfinder.opportunity.outcomes', []))],
            'complete' => ['nullable', 'boolean'],
            'inquiry_view' => ['nullable', Rule::in(LeadListService::INQUIRY_VIEWS)],
        ]);

        $tab = (string) ($data['tab'] ?? 'all');
        $base = $this->scopedQuery($request, Opportunity::class);

        // العدّادات تُحسب على النطاق الكامل لا بعد تطبيق الفلاتر،
        // وإلا صارت أرقام التبويب معرّضة للفلتر نفسه الذي يعرضه،
        // فيهبط كل عدّاد بمجرد كتابة حرف في البحث.
        $counts = $this->counts($base);

        if ($tab === 'inquiries') {
            return $this->inquiriesTab($request, $base, $data, $counts);
        }

        if ($tab === 'stages') {
            return $this->stagesTab($request, $base, $data, $counts);
        }

        $view = (string) ($data['view'] ?? 'all');
        $filtered = $this->applyCrmFilters($this->applyTab($this->applyFilters(clone $base, $data, $request), $tab), $data);

        $leads = $this->applySort(
            $request,
            LeadListService::applyView(clone $filtered, $view),
            ['created_at', 'last_activity_at', 'next_follow_up_at', 'status', 'first_name', 'crm_stage'],
            'last_activity_at',
        )
            ->with(['branch', 'academicYear', 'assignee'])
            ->withCount('inquiries')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return ApiEnvelope::paginated(
            $leads,
            OpportunityResource::collection($leads),
            [
                'tab' => $tab,
                'counts' => $counts,
                // Phase 2: عدّادات العروض المحفوظة داخل المرشحات نفسها (المرشحات تضيّق داخل العرض).
                'view' => $view,
                'view_counts' => LeadListService::viewCounts($filtered),
                'distribution' => LeadListService::distribution($filtered),
            ],
        );
    }

    /**
     * POST /leads
     */
    /**
     * POST /leads/bulk
     *
     * إجراء جماعي من شريط التحديد (M02 S01): إسناد لمسؤول أو تحديد موعد متابعة.
     * ما خارج نطاق فروع المستخدم يُتجاهل بصمت ولا يُكشف وجوده؛ تُعاد المعرّفات المتأثرة.
     */
    public function bulk(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M02');
        $user = $request->user();

        $data = $request->validate([
            'action' => ['required', Rule::in(['assign', 'followup'])],
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
            'assigned_to' => [
                Rule::requiredIf(fn () => $request->input('action') === 'assign'), 'nullable', 'integer',
                Rule::exists('users', 'id')->where('organization_id', $this->organizationId($request)),
            ],
            'follow_up_at' => [Rule::requiredIf(fn () => $request->input('action') === 'followup'), 'nullable', 'date'],
        ]);

        $leads = $this->scopedQuery($request, Opportunity::class)->whereIn('id', $data['ids'])->get();

        foreach ($leads as $lead) {
            $this->opportunities->update($user, $lead, $data['action'] === 'assign'
                ? ['assigned_to' => (int) $data['assigned_to']]
                : ['next_follow_up_at' => $data['follow_up_at']]);
        }

        return ApiEnvelope::item([
            'action' => $data['action'],
            'affected' => $leads->count(),
            'ids' => $leads->pluck('id')->map(fn ($id) => (int) $id)->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M02');

        $branchIds = $this->scopedBranchIds($request);

        $data = $request->validate([
            'branch_id' => ['required', 'integer', Rule::in($branchIds)],
            // C-2 (Phase 2): العام والصف اختياريان — الفرصة قد تكون ناقصة؛ «جاهز» وأول حفظ للطلب يشترطانهما.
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

        if (($data['academic_year_id'] ?? null) !== null) {
            $this->assertAcademicYear($request, (int) $data['academic_year_id']);
        }

        $lead = $this->opportunities->create($request->user(), $data);

        return ApiEnvelope::created(
            OpportunityResource::make($lead->load(['branch', 'academicYear'])),
            meta: $this->limits->metaFor($request->user(), 'leads'),
        );
    }

    /**
     * GET /leads/{id}
     *
     * الملف كله في نداء واحد: الواجهة تفتح ستة تبويبات من
     * السجل نفسه، وتقسيمها على سبعة نداءات يجعل التحميل متباطئاً
     * بلا فائدة.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $lead = $this->findLead($request, $id);

        $lead->load([
            'branch',
            'academicYear',
            'assignee',
            'creator',
            'inquiries.sender',
            'inquiries.assignee',
            'applications.branch',
            'applications.academicYear',
            'visits.responsible',
            'visits.branch',
            'campaign',
            'tasks.assignee',
            'internalNotes.author',
        ]);

        $data = OpportunityResource::make($lead)->resolve($request);

        $data['inquiries'] = InquiryResource::collection($lead->inquiries)->resolve($request);
        $data['applications'] = ApplicationBriefResource::collection($lead->applications)->resolve($request);
        $data['visits'] = VisitResource::collection($lead->visits)->resolve($request);
        $data['activity'] = $this->activity($lead);
        $data['allowed_transitions'] = $this->allowedTransitions($lead);

        // Phase 2 (مضاف): المهام والملاحظات الداخلية ومراحل CRM الممكنة وأسباب منع الإجراءات —
        // الأسباب كود آلي (لا نصّ يُطابق) من القواعد نفسها التي يطبقها الخادم.
        $user = $request->user();
        $data['tasks'] = TaskResource::collection($lead->tasks)->resolve($request);
        $data['notes'] = $lead->internalNotes->map(fn ($n) => [
            'id' => (int) $n->id,
            'body' => $n->body,
            'author' => Refs::user($n->author),
            'created_at' => $n->created_at?->toIso8601String(),
        ])->all();
        $data['allowed_crm_stages'] = $this->opportunities->allowedCrmStages($lead);
        $ready = $this->opportunities->readyBlocker($lead);
        $data['action_blockers'] = [
            'mark_ready' => $ready ? ['code' => $ready['code'], 'fields' => $ready['fields']] : null,
            'close' => $lead->isClosed() ? ['code' => ErrorCode::OPPORTUNITY_CLOSED]
                : ($lead->tasks->contains(fn ($t) => TaskService::isActiveStatus($t->status)) ? ['code' => ErrorCode::OPPORTUNITY_HAS_OPEN_TASKS] : null),
            'reopen' => $lead->isClosed() ? null : ['code' => ErrorCode::OPPORTUNITY_NOT_CLOSED],
            'create_task' => ($code = app(TaskService::class)->creationBlocker($lead)) ? ['code' => $code] : null,
            'start_application' => LeadListService::startApplicationBlocker($lead, true) === null ? null : ['reason' => LeadListService::startApplicationBlocker($lead, true)],
            'assign_me' => ($why = LeadListService::assignToMeBlocker($lead, $user, true)) ? ['reason' => $why] : null,
        ];
        $data['next_action'] = OpportunityService::nextAction($lead);

        return ApiEnvelope::item($data);
    }

    /**
     * PATCH /leads/{id}
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $lead = $this->findLead($request, $id);
        $this->assertLevel($request, 'M02');

        // null الصريح يعني «إلغاء الإسناد». السلسلة الفارغة من
        // نموذج الويب ليست معنى، وتخزَّن كـ "" في عمود numérique.
        if ($request->exists('assigned_to') && (string) $request->input('assigned_to') === '') {
            $request->merge(['assigned_to' => null]);
        }

        $data = $request->validate([
            'first_name' => ['sometimes', 'required', 'string', 'max:60'],
            'last_name' => ['sometimes', 'nullable', 'string', 'max:60'],
            'english_name' => ['sometimes', 'nullable', 'string', 'max:80'],
            'birth_date' => ['sometimes', 'nullable', 'date'],
            'phone' => ['sometimes', 'required', 'string', 'max:20'],
            'email' => ['sometimes', 'nullable', 'email', 'max:120'],
            'guardian_name' => ['sometimes', 'nullable', 'string', 'max:80'],
            'guardian_relation' => ['sometimes', 'nullable', 'string', 'max:40'],
            // m01m02 — ملف العميل ص 7 (اختياريان؛ لا مفردة معتمدة).
            'preferred_language' => ['sometimes', 'nullable', 'string', 'max:40'],
            'interests' => ['sometimes', 'nullable', 'string', 'max:300'],
            'notes' => ['sometimes', 'nullable', 'string'],
            'assigned_to' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where('organization_id', $this->organizationId($request)),
            ],
            'next_follow_up_at' => ['sometimes', 'nullable', 'date'],
            // C-2: استكمال فرصة ناقصة.
            'grade' => ['sometimes', 'nullable', 'string', 'max:40'],
            'academic_year_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        if (($data['academic_year_id'] ?? null) !== null) {
            $this->assertAcademicYear($request, (int) $data['academic_year_id']);
        }

        $this->opportunities->update($request->user(), $lead, $data);

        return ApiEnvelope::item(
            OpportunityResource::make($lead->fresh()->load(['branch', 'academicYear', 'assignee'])),
        );
    }

    /**
     * POST /leads/{id}/status
     */
    public function status(Request $request, int $id): JsonResponse
    {
        $lead = $this->findLead($request, $id);
        $this->assertLevel($request, 'M02');

        $data = $request->validate([
            'status' => ['required', Rule::in(OpportunityService::validStages())],
        ]);

        $this->opportunities->transition($request->user(), $lead, (string) $data['status']);

        $fresh = $lead->fresh()->load(['branch', 'assignee']);

        return ApiEnvelope::item(
            OpportunityResource::make($fresh),
            ['allowed_transitions' => $this->allowedTransitions($fresh)],
        );
    }

    /**
     * GET /leads/{id}/inquiries
     */
    public function inquiries(Request $request, int $id): JsonResponse
    {
        $lead = $this->findLead($request, $id);

        $inquiries = $lead->inquiries()
            ->with('sender')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return ApiEnvelope::paginated($inquiries, InquiryResource::collection($inquiries));
    }

    /**
     * POST /leads/{id}/inquiries
     */
    public function storeInquiry(Request $request, int $id): JsonResponse
    {
        $lead = $this->findLead($request, $id);
        $this->assertLevel($request, 'M02');

        $data = $request->validate([
            'channel' => ['required', Rule::in(config('schoolfinder.opportunity.channels'))],
            'direction' => ['required', Rule::in(['in', 'out'])],
            'content' => ['required', 'string', 'min:1', 'max:2000'],
            'status' => ['nullable', Rule::in(config('schoolfinder.opportunity.inquiry_statuses'))],
            // C-3 (مضاف): موضوع استفسار جديد، أو ربط الرسالة بمحادثة على الفرصة نفسها.
            'topic' => ['nullable', 'string', 'max:160'],
            'parent_id' => ['nullable', 'integer'],
        ]);

        $inquiry = $this->opportunities->addInquiry($request->user(), $lead, $data);

        return ApiEnvelope::created(InquiryResource::make($inquiry->load('sender')));
    }

    /**
     * GET /leads/filters
     *
     * مرجع قوائم الاختيار: الفروع ضمن النطاق، السنوات، الفريق،
     * والحملات. يمنع العميل من بناء قائمته من نقطة بيانات خام.
     */
    public function filters(Request $request): JsonResponse
    {
        $orgId = $this->organizationId($request);
        $branchIds = $this->scopedBranchIds($request);

        return ApiEnvelope::item([
            'branches' => Refs::scope(
                Branch::whereIn('id', $branchIds ?: [0])->orderBy('sort')->get(),
                AcademicYear::where('organization_id', $orgId)->orderByDesc('sort')->get(),
            ),
            'stages' => collect(OpportunityService::stages())
                ->map(fn ($meta, $key) => [
                    'key' => $key,
                    'label' => OpportunityService::stageLabel((string) $key),
                    'color' => OpportunityService::stageColor((string) $key),
                    'order' => $meta['order'] ?? null,
                    'is_terminal' => (bool) ($meta['terminal'] ?? false),
                ])->values()->all(),

            'sources' => config('schoolfinder.opportunity.channels'),
            'inquiry_statuses' => config('schoolfinder.opportunity.inquiry_statuses'),
            'inquiry_channels' => config('schoolfinder.opportunity.channels'),

            'grades' => Opportunity::where('organization_id', $orgId)
                ->distinct()->orderBy('grade')->pluck('grade')->filter()->all(),

            'assignees' => User::where('organization_id', $orgId)
                ->where('is_active', true)->orderBy('name')->get(['id', 'name', 'is_active']),

            'campaigns' => AdsCampaign::where('organization_id', $orgId)
                ->orderByDesc('id')->limit(50)->get(['id', 'name', 'status']),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* التبويبات الخاصة */
    /* ------------------------------------------------------------------ */

    /**
     * تبويب الاستفسارات: قائمة استفسارات لا قائمة فرص.
     *
     * هو المسار الوحيد الذي لا يمر على applyFilters، لأن مرشّحات
     * الفرص (فرع/صف/حالة مرحلة) لا معنى لها على استفسار.
     */
    private function inquiriesTab(Request $request, Builder $base, array $data, array $counts): JsonResponse
    {
        $search = trim((string) ($data['search'] ?? ''));

        $channels = config('schoolfinder.opportunity.channels', []);
        $statuses = config('schoolfinder.opportunity.inquiry_statuses', []);

        // القناة والتاريخ: لا يجتازان صامتاً. قيمة خارج مرجع الخادم تُنتج
        // `invalid_reference` بدل قائمة تبدو مفلترة وهي ليست كذلك — وهو
        // بالضبط ما كان يحدث مع `status` قبل هذا.
        $channel = ($data['channel'] ?? null) !== null && $data['channel'] !== ''
            ? (string) $data['channel']
            : null;

        if ($channel !== null && ! in_array($channel, $channels, true)) {
            $this->failFilter('channel', ErrorCode::INVALID_REFERENCE);
        }

        // `status` كان يُتجاهل صامتاً هنا: الواجهة تُعلن «الفلتر مفعّل» وتعرض
        // بيانات غير مفلترة. صار يتحقق مثل القناة تماماً. حالة العميل في
        // applyFilters تبقّى كما هي لأسبابها (النطاق) — وهذا التبويب ليس كذلك.
        $status = ($data['status'] ?? null) !== null && $data['status'] !== ''
            ? (string) $data['status']
            : null;

        if ($status !== null && ! in_array($status, $statuses, true)) {
            $this->failFilter('status', ErrorCode::INVALID_REFERENCE);
        }

        // whereDate لا where: المقارنة على التاريخ وحده، وإلا أسقط حدُّ
        // `date_to` كل ما ورد في آخر يوم بعد منتصف الليل.
        $from = ($data['date_from'] ?? null) !== null && $data['date_from'] !== ''
            ? (string) $data['date_from']
            : null;
        $to = ($data['date_to'] ?? null) !== null && $data['date_to'] !== ''
            ? (string) $data['date_to']
            : null;

        // نطاق مقلوب لا يطابق شيئاً، والرد الفارغ يقرأ «لا توجد استفسارات»
        // لا «النطاق الذي طلبته غير موجود». يُرفض صريحاً.
        if ($from !== null && $to !== null && $from > $to) {
            $this->failFilter('date_to', ErrorCode::OUT_OF_RANGE);
        }

        $inquiryView = $data['inquiry_view'] ?? null;

        $query = Inquiry::query()
            ->whereIn('opportunity_id', (clone $base)->select('id'))
            ->with(['sender', 'opportunity.branch', 'opportunity.assignee', 'assignee', 'messages'])
            // Phase 2 (C-3): inquiry_view يحصر القائمة في المحادثات (الجذر الوارد) بحالة معالجتها أو انتظارها.
            ->when($inquiryView !== null, fn (Builder $q) => LeadListService::applyInquiryView($q->whereNull('inquiries.parent_id')->where('inquiries.direction', 'in'), $inquiryView))
            ->when($search !== '', fn (Builder $q) => $q->where('content', 'like', '%'.$search.'%'))
            ->when(
                $status !== null,
                fn (Builder $q) => $q->where('status', $status),
            )
            ->when($channel !== null, fn (Builder $q) => $q->where('channel', $channel))
            ->when($from !== null, fn (Builder $q) => $q->whereDate('sent_at', '>=', $from))
            ->when($to !== null, fn (Builder $q) => $q->whereDate('sent_at', '<=', $to));

        // `sent_at` وحدها ذات معنى هنا: أعمدة `opportunities` (آخر نشاط،
        // الاسم) غير موجودة في هذا الجدول. الترتيب يمرّ عبر نفس `applySort`
        // فلا يُكرَّر اتجاه افتراضي مختلف في مكان ثانٍ.
        $sorted = $this->applySort($request, $query, ['sent_at'], 'sent_at');
        $direction = strtolower((string) ($request->query('sort_dir') ?: 'desc'));

        // tiebreaker على id: بدونه تتكرر الصفحات ظهوراً أو تختفي عند تساوي
        // الوقت، وهذا يُعرض كترقيم معطوب.
        $inquiries = $sorted
            ->orderBy('id', $direction === 'asc' ? 'asc' : 'desc')
            ->paginate($this->perPage($request));

        $threads = Inquiry::query()->threads()->whereIn('opportunity_id', (clone $base)->select('id'));

        return ApiEnvelope::paginated(
            $inquiries,
            InquiryResource::collection($inquiries),
            [
                'tab' => 'inquiries',
                'counts' => $counts,
                'inquiry_view' => $inquiryView,
                'inquiry_counters' => LeadListService::inquiryCounters($threads),
            ],
        );
    }

    /**
     * لوحة كانبان: المراحل مع أول 6 عناصر لكل مرحلة.
     *
     * العدد الإجمالي لكل مرحلة في meta، فلا يحتاج العميل جلب
     * صفحة كاملة من كل مرحلة لمجرد عدّها.
     */
    private function stagesTab(Request $request, Builder $base, array $data, array $counts): JsonResponse
    {
        $filtered = $this->applyFilters(clone $base, $data, $request);

        $columns = [];

        foreach (OpportunityService::stagesOrdered() as $key) {
            $columns[] = [
                'stage' => $key,
                'label' => OpportunityService::stageLabel((string) $key),
                'color' => OpportunityService::stageColor((string) $key),
                'count' => (int) ($counts['by_stage'][$key] ?? 0),
                'items' => (clone $filtered)
                    ->with('branch')
                    ->where('status', $key)
                    ->orderByDesc('last_activity_at')
                    ->limit(6)
                    ->get()
                    ->map(fn (Opportunity $o) => OpportunityBriefResource::make($o)->resolve($request))
                    ->all(),
            ];
        }

        return ApiEnvelope::item(['columns' => $columns], [
            'tab' => 'stages',
            'counts' => $counts,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* الاستعلام */
    /* ------------------------------------------------------------------ */

    /** ترشيح حسب التبويب المختار (لا الفلاتر اليدوية). */
    private function applyTab(Builder $query, string $tab): Builder
    {
        $terminal = OpportunityService::terminalStages();

        return match ($tab) {
            'active' => $query->whereNotIn('status', $terminal),
            'week' => $query->where('created_at', '>=', now()->subWeek()),
            'followups' => $query
                ->whereNotIn('status', $terminal)
                ->where(fn (Builder $q) => $q
                    ->where('next_follow_up_at', '<=', now())
                    ->orWhereNull('next_follow_up_at')),
            'enrolled' => $query->where('status', 'enrolled'),
            default => $query,
        };
    }

    private function applyFilters(Builder $query, array $data, Request $request): Builder
    {
        $search = trim((string) ($data['search'] ?? ''));

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search) {
                $q->where('first_name', 'like', '%'.$search.'%')
                    ->orWhere('last_name', 'like', '%'.$search.'%')
                    ->orWhere('phone', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');
            });
        }

        // قيمة خارج النطاق تُهمَل لا تُرفض: الفلتر لا يسرّب وجود
        // فروع لا يملك المستخدم رؤيتها، ولا يُسقط استعلامه كله
        // بسبب قيمة غير صالحة.
        $branchIds = $this->scopedBranchIds($request);

        if (($data['branch_id'] ?? null) !== null && in_array((int) $data['branch_id'], $branchIds, true)) {
            $query->where('branch_id', (int) $data['branch_id']);
        }

        if (($data['status'] ?? null) !== null && in_array($data['status'], OpportunityService::validStages(), true)) {
            $query->where('status', $data['status']);
        }

        if (($data['academic_year_id'] ?? null) !== null) {
            $query->where('academic_year_id', (int) $data['academic_year_id']);
        }

        if (($data['campaign_id'] ?? null) !== null) {
            $query->where('campaign_id', (int) $data['campaign_id']);
        }

        if (($data['assigned_to'] ?? null) !== null) {
            $query->where('assigned_to', (int) $data['assigned_to']);
        }

        if (($data['grade'] ?? null) !== null && $data['grade'] !== '') {
            $query->where('grade', $data['grade']);
        }

        return $query;
    }

    /** Phase 2: مرشحات مرحلة CRM والنتيجة والاكتمال (مضافة؛ تحققت قيمها في validate). */
    private function applyCrmFilters(Builder $query, array $data): Builder
    {
        return $query
            ->when(($data['crm_stage'] ?? null) !== null, fn (Builder $q) => $q->where('crm_stage', $data['crm_stage']))
            ->when(($data['outcome'] ?? null) !== null, fn (Builder $q) => $q->where('outcome', $data['outcome']))
            ->when(array_key_exists('complete', $data) && $data['complete'] !== null, fn (Builder $q) => filter_var($data['complete'], FILTER_VALIDATE_BOOLEAN)
                ? $q->whereNotNull('grade')->where('grade', '!=', '')->whereNotNull('first_name')->where('first_name', '!=', '')
                : $q->where(fn (Builder $qq) => $qq->whereNull('grade')->orWhere('grade', '')->orWhereNull('first_name')->orWhere('first_name', '')));
    }

    /**
     * عدّادات التبويبات.
     *
     * @return array<string, mixed>
     */
    private function counts(Builder $base): array
    {
        $terminal = OpportunityService::terminalStages();

        $byStage = (clone $base)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        return [
            'all' => (clone $base)->count(),
            'active' => (clone $base)->whereNotIn('status', $terminal)->count(),
            'week' => (clone $base)->where('created_at', '>=', now()->subWeek())->count(),
            'followups' => (clone $base)
                ->whereNotIn('status', $terminal)
                ->where(fn (Builder $q) => $q
                    ->where('next_follow_up_at', '<=', now())
                    ->orWhereNull('next_follow_up_at'))
                ->count(),
            'enrolled' => (clone $base)->where('status', 'enrolled')->count(),
            'inquiries' => Inquiry::query()
                ->whereIn('opportunity_id', (clone $base)->select('id'))
                ->count(),
            'by_stage' => array_map('intval', $byStage),
        ];
    }

    /**
     * سجل نشاط مدمج (تدقيق + استفسارات) كما يعرضه تبويب النشاط.
     *
     * @return array<int, array<string, mixed>>
     */
    private function activity(Opportunity $lead): array
    {
        $inquiryIds = $lead->inquiries()->pluck('id')->all();
        $visitIds = $lead->visits()->pluck('id')->all();
        $taskIds = $lead->tasks()->pluck('id')->all();

        $logs = AuditLog::query()
            ->where('organization_id', $lead->organization_id)
            ->where(function (Builder $q) use ($lead, $inquiryIds, $visitIds, $taskIds) {
                $q->where(fn (Builder $qq) => $qq
                    ->where('entity_type', $lead->getMorphClass())
                    ->where('entity_id', (string) $lead->id));

                if ($inquiryIds !== []) {
                    $q->orWhere(fn (Builder $qq) => $qq
                        ->where('entity_type', (new Inquiry)->getMorphClass())
                        ->whereIn('entity_id', array_map('strval', $inquiryIds)));
                }

                if ($visitIds !== []) {
                    $q->orWhere(fn (Builder $qq) => $qq
                        ->where('entity_type', (new Visit)->getMorphClass())
                        ->whereIn('entity_id', array_map('strval', $visitIds)));
                }

                // Phase 2: أحداث المهام (task.*) من سجل التدقيق نفسه.
                if ($taskIds !== []) {
                    $q->orWhere(fn (Builder $qq) => $qq
                        ->where('entity_type', (new \App\Models\OpportunityTask)->getMorphClass())
                        ->whereIn('entity_id', array_map('strval', $taskIds)));
                }
            })
            ->with('user')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $events = [];

        foreach ($logs as $log) {
            $events[] = [
                'kind' => 'audit',
                'action' => $log->action,
                'actor' => Refs::user($log->user),
                'at' => $log->created_at?->toIso8601String(),
                'old_values' => $log->old_values,
                'new_values' => $log->new_values,
                // تطبيق الهاتف (مضاف): تسمية مقروءة للحدث والتغيير بالتسميات المعرّبة نفسها في سجل التدقيق.
                'label' => \App\Services\Team\AuditTrailService::actionLabel((string) $log->action),
                'change' => $this->activityChange($log),
            ];
        }

        foreach ($lead->inquiries as $inquiry) {
            $events[] = [
                'kind' => 'inquiry',
                'action' => 'inquiry.created',
                'actor' => Refs::user($inquiry->sender),
                'at' => ($inquiry->sent_at ?? $inquiry->created_at)?->toIso8601String(),
                'channel' => $inquiry->channel,
                'direction' => $inquiry->direction,
                'preview' => mb_substr((string) $inquiry->content, 0, 90),
            ];
        }

        // الأحدث أولاً: الحقل at نص ISO ثابت العرض، فيكفي الترتيب
        // المعجمي على ISO-8601 بلا تحليل.
        usort($events, fn (array $a, array $b) => strcmp((string) $b['at'], (string) $a['at']));

        return $events;
    }

    /** «قديم ← جديد» للمرحلة بالتسميات، وإلا ملخص سجل التدقيق العام. */
    private function activityChange(AuditLog $log): ?string
    {
        $old = (array) ($log->old_values ?? []);
        $new = (array) ($log->new_values ?? []);

        if (array_key_exists('crm_stage', $new)) {
            $from = isset($old['crm_stage']) ? OpportunityService::crmStageLabel((string) $old['crm_stage']) : '—';

            return $from.' ← '.OpportunityService::crmStageLabel((string) $new['crm_stage']);
        }

        if (array_key_exists('status', $new) && $log->entity_type === (new Opportunity)->getMorphClass()) {
            $from = isset($old['status']) ? OpportunityService::stageLabel((string) $old['status']) : '—';

            return $from.' ← '.OpportunityService::stageLabel((string) $new['status']);
        }

        $summary = \App\Services\Team\AuditTrailService::changeSummary($log);

        return $summary === '—' ? null : $summary;
    }

    /**
     * @return array<int, string>
     */
    private function allowedTransitions(Opportunity $lead): array
    {
        return array_values(array_filter(
            OpportunityService::validStages(),
            fn (string $to) => $this->opportunities->canTransition($lead, $to),
        ));
    }

    /* ------------------------------------------------------------------ */

    /**
     * جلب فرصة ضمن النطاق أو رمي 404/403 المناسب.
     *
     * المسار-id لا route-model binding: الربط النمطي يبحث بالسجل
     * ثم نترك فحص النطاق لمنفصل، وهنا ندمج الاثنتين حتى لاexists
     * استعلام بلا تقييد.
     */
    private function findLead(Request $request, int $id): Opportunity
    {
        $lead = Opportunity::find($id);

        $this->authorizeRecord($request, $lead, 'M02', 'lead');

        return $lead;
    }
}
