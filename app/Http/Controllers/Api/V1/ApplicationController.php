<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Exceptions\ErrorCode;
use App\Http\Api\ApiEnvelope;
use App\Http\Resources\ApplicationDocumentResource;
use App\Http\Resources\ApplicationResource;
use App\Http\Resources\InterviewResource;
use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Opportunity;
use App\Models\User;
use App\Http\Controllers\ApplicationController as WebApplicationController;
use App\Services\ApplicationService;
use App\Services\DocumentFileService;
use App\Services\PermissionScopeService;
use App\Services\SubscriptionLimitWarning;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * M04 — الطلبات (التقديم والقبول).
 *
 * القرار وحجز المقعد والتسجيل ليست كيانات مستقلة في المخطط: هي
 * أعمدة على applications. لذلك تُعرَض كـ sub-resources داخل مورد
 * الطلب (decision/hold/enrollment) لا كمسارات مستقلة، ويبقى سجل
 * التدقيق تاريخها الوحيد.
 *
 * ملاحظة على الصلاحيات: توثيق الخدمة ينصّ على أن «القرار يُسجَّل من
 * صلاحية قبول مستقلة لا تُشتق من المستندات ولا من التقييم»، لكن لا
 * يوجد مفتاح صلاحية من هذا النوع في الكتالوج (المستويات screen/
 * record/link/export/document فقط). لذلك يُفرض هنا m04.record كما
 * يفرض الويب، ويبقى استقلال صلاحية القبول غير منفَّذ — مذكور
 * صراحةً لأن غياب الفرض الصامت أخطر من غيابه.
 */
class ApplicationController extends ApiController
{
    private const TABS = ['all', 'active', 'documents', 'interviews', 'decisions', 'enrolled'];

    public function __construct(
        private readonly ApplicationService $applications,
        private readonly DocumentFileService $files,
        private readonly SubscriptionLimitWarning $limits,
    ) {}

    /**
     * GET /applications
     */
    public function index(Request $request): JsonResponse
    {
        $tab = $this->filterIn($request, 'tab', self::TABS) ?? 'all';
        $branchId = $this->filterId($request, 'branch_id', $this->scopedBranchIds($request));
        $yearId = $this->filterId(
            $request,
            'academic_year_id',
            AcademicYear::where('organization_id', $this->organizationId($request))->pluck('id')->all(),
        );
        // الحالة: حالة الطلب الفعلية أو حالة مشتقة من شريط حالات M04 S01
        // (يحتاج استكمالًا · تنتظر تقييمًا أو مقابلة · تنتظر قرارًا · مقبولة…).
        $status = $this->filterIn($request, 'status', array_values(array_unique([
            ...ApplicationService::validStatuses(), ...WebApplicationController::LIST_STATUSES,
        ])));

        $base = $this->scopedQuery($request, Application::class);
        $counts = $this->counts($base);

        $filtered = $this->applyFilters($base, $request, $branchId, $yearId, $status);
        $tabbed = $this->applyTab(clone $filtered, $tab);

        $paginator = $this->paginateQuery(
            $request,
            $this->applySort($request, $tabbed, ['last_activity_at', 'created_at', 'status'], 'last_activity_at')
                ->with(['branch', 'academicYear', 'assignee', 'opportunity.campaign:id,name', 'documents', 'interviews'])
                // المطلوب غير المعتمد فقط: العدّاد معناه للعميل
                // «مستندات ناقصة» لا «عدد المستندات».
                ->withCount([
                    'documents' => fn (Builder $q) => $q
                        ->where('required', true)->where('status', '!=', 'approved'),
                ]),
        );

        return ApiEnvelope::paginated(
            $paginator,
            ApplicationResource::collection($paginator),
            ['tab' => $tab, 'counts' => $counts],
        );
    }

    /**
     * POST /applications
     *
     * مسودة فقط. لا رقم طلب ولا حفظ حقل قبل اختيار العام الدراسي،
     * والحقوق تُجلب من ملف العميل (الفرصة) لا من الطلب.
     */
    public function store(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M04');

        $data = $request->validate([
            'opportunity_id' => ['required', 'integer'],
            'academic_year_id' => ['required', 'integer'],
        ]);

        $opportunity = Opportunity::find((int) $data['opportunity_id']);
        $this->authorizeRecord($request, $opportunity, 'M02', 'opportunity');

        $this->assertAcademicYear($request, (int) $data['academic_year_id']);

        $application = $this->applications->createDraft($request->user(), $data);

        return ApiEnvelope::created(
            ApplicationResource::make($application->load(['branch', 'academicYear', 'assignee', 'documents'])),
            meta: $this->limits->metaFor($request->user(), 'applications'),
        );
    }

    /**
     * GET /applications/{id}
     *
     * الملف كله في نداء واحد: التبويبات الأربعة تفتح من السجل
     * نفسه، وتقسيمها على خمسة نداءات يجعل التحميل متباطئاً بلا
     * فائدة — نفس قرار M02.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $application = $this->findApplication($request, $id);

        $application->load([
            'branch',
            'academicYear',
            'assignee',
            'opportunity.branch',
            'documents',
            'interviews.interviewer',
            'decisionMaker',
        ]);

        $data = ApplicationResource::make($application)->resolve($request);

        $data['documents'] = ApplicationDocumentResource::collection($application->documents)
            ->resolve($request);

        $data['interviews'] = InterviewResource::collection(
            $application->interviews->sortByDesc('scheduled_at')->values(),
        )->resolve($request);

        $data['document_policy'] = $this->documentPolicy($application);
        $data['allowed_transitions'] = $this->allowedTransitions($application);
        $data['allowed_decisions'] = $this->allowedDecisions($request, $application);
        $data['can_register'] = $this->canRegister($request, $application);

        return ApiEnvelope::item($data);
    }

    /**
     * PATCH /applications/{id}
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $application = $this->findApplication($request, $id);
        $this->assertLevel($request, 'M04');

        if ($request->exists('assigned_to') && (string) $request->input('assigned_to') === '') {
            $request->merge(['assigned_to' => null]);
        }

        $data = $request->validate([
            'grade' => ['sometimes', 'nullable', 'string', 'max:40'],
            'first_name' => ['sometimes', 'required', 'string', 'max:60'],
            'last_name' => ['sometimes', 'nullable', 'string', 'max:60'],
            'english_name' => ['sometimes', 'nullable', 'string', 'max:80'],
            'birth_date' => ['sometimes', 'nullable', 'date'],
            'phone' => ['sometimes', 'required', 'string', 'max:20'],
            'email' => ['sometimes', 'nullable', 'email', 'max:120'],
            'guardian_name' => ['sometimes', 'nullable', 'string', 'max:80'],
            'guardian_relation' => ['sometimes', 'nullable', 'string', 'max:40'],
            'notes' => ['sometimes', 'nullable', 'string'],
            'assigned_to' => ['sometimes', 'nullable', 'integer', $this->orgUserRule($request)],
        ]);

        $application = $this->applications->update($request->user(), $application, $data);

        return ApiEnvelope::item(
            ApplicationResource::make($application->load(['branch', 'academicYear', 'assignee'])),
            ['allowed_transitions' => $this->allowedTransitions($application)],
        );
    }

    /**
     * PATCH /applications/{id}/status
     *
     * الانتقال للحالة «قرار» يترك خانة القرار فارغة: القرار فعل
     * منفصل لا يُشتق من بلوغ هذه الحالة — وإلا لأصبح كل طلب
     * مقبولاً بمجرد وصوله إليها.
     */
    public function status(Request $request, int $id): JsonResponse
    {
        $application = $this->findApplication($request, $id);
        $this->assertLevel($request, 'M04');

        $to = $this->filterIn($request, 'status', ApplicationService::validStatuses(), 'status')
            ?? $this->requireField($request, 'status');

        $application = $this->applications->transition($request->user(), $application, $to);

        return ApiEnvelope::item(
            ApplicationResource::make($application->load(['branch', 'assignee'])),
            [
                'allowed_transitions' => $this->allowedTransitions($application),
                'awaiting_decision' => $application->status === 'decision' && $application->decision_type === null,
            ],
        );
    }

    /**
     * POST /applications/{id}/decision
     *
     * القرار لا يُشتق من اكتمال المستندات ولا من التقييم. القبول
     * يحجز مقعداً مؤقتاً حتى تاريخ الصلاحية.
     */
    public function decision(Request $request, int $id): JsonResponse
    {
        $application = $this->findApplication($request, $id);
        $this->assertLevel($request, 'M04');

        $data = $request->validate([
            'decision_type' => ['required', Rule::in(config('schoolfinder.application.decision_types', []))],
        ]);

        $application = $this->applications->recordDecision($request->user(), $application, $data);

        return ApiEnvelope::item(
            ApplicationResource::make($application->load(['branch', 'decisionMaker'])),
        );
    }

    /**
     * GET /applications/{id}/decision
     *
     * القرار مورد فرعي (عمود، لا كيان). مسار قراءة مستقل يمنع
     * العميل من تكرار منطق استخراج decision/hold من جسم الطلب.
     */
    public function showDecision(Request $request, int $id): JsonResponse
    {
        $application = $this->findApplication($request, $id);

        $resource = ApplicationResource::make($application);

        return ApiEnvelope::item([
            'decision' => $resource->resolve($request)['decision'],
            'hold' => $resource->resolve($request)['hold'],
            'allowed_decisions' => $this->allowedDecisions($request, $application),
        ]);
    }

    /**
     * POST /applications/{id}/interviews
     *
     * جدولة مقابلة ترفع الطلب إلى «مقابلة» إن كان قبلها — وهي
     * خطوة اختيارية في المسار، فيسبقها التقديم.
     */
    public function storeInterview(Request $request, int $id): JsonResponse
    {
        $application = $this->findApplication($request, $id);
        $this->assertLevel($request, 'M04');

        $data = $request->validate([
            'scheduled_at' => ['required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:480'],
            'location' => ['nullable', 'string', 'max:120'],
            'interviewer_id' => ['nullable', 'integer', $this->orgUserRule($request)],
            'notes' => ['nullable', 'string'],
        ]);

        $interview = $this->applications->scheduleInterview($request->user(), $application, $data);

        return ApiEnvelope::created(
            InterviewResource::make($interview->load('interviewer')),
        );
    }

    /**
     * PATCH /applications/{id}/documents/{document}
     *
     * تبديل حالة صف في قائمة التحقق. لا يوجد رفع ملفات:
     * application_documents صفوف تحقّق بلا أعمدة مسار/حجم.
     */
    public function updateDocument(Request $request, int $id, int $document): JsonResponse
    {
        $application = $this->findApplication($request, $id);
        $this->assertLevel($request, 'M04');

        // المستند يُبحث عبر معرّفه وتطبيقه معرّفي معاً: البحث
        // بـ application_id يمنع تبديل مستند طلب آخر عبر مسار
        // طلب داخل النطاق.
        $doc = ApplicationDocument::query()
            ->where('application_id', $application->id)
            ->whereKey($document)
            ->first();

        if ($doc === null) {
            throw ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => 'document', 'module' => 'M04']);
        }

        $status = $this->filterIn($request, 'status', ['missing', 'submitted', 'approved'])
            ?? $this->requireField($request, 'status');

        $doc = $this->applications->setDocumentStatus($request->user(), $application, $doc, $status);

        return ApiEnvelope::item(
            ApplicationDocumentResource::make($doc),
            ['documents_pending_count' => $this->pendingDocuments($application)],
        );
    }

    /**
     * مستند طلب واحد ضمن طلب — GET.
     *
     * لا مسار بالمعرّف وحده: المستند لا يُقرأ خارج طلبه، ومسار
     * عامّ بالمعرّف يجعل العزل شرطاً في كل قراءة.
     */
    public function showDocument(Request $request, int $id, int $document): JsonResponse
    {
        [$application, $doc] = $this->findDocument($request, $id, $document);

        $this->assertLevel($request, 'M04', 'screen');

        return ApiEnvelope::item(
            ApplicationDocumentResource::make($doc),
            ['documents_pending_count' => $this->pendingDocuments($application)],
        );
    }

    /**
     * POST /applications/{id}/documents/{document}/file
     *
     * الرفع يتجاوز حالة `status` عمداً: الرفع يضبطها إلى
     * `submitted` بنفسه. ترك العميل يرسل الحالة معه يجعل مسارين
     * لكتبابة واحدة.
     */
    public function storeDocumentFile(Request $request, int $id, int $document): JsonResponse
    {
        $this->assertLevel($request, 'M04', 'document');

        [$application, $doc] = $this->findDocument($request, $id, $document);

        // الحجم والوجود عبر متحقق الطلب: قاعدة `max` تفهم الملفات
        // بالكيلوبايت، و`UploadedFile::validate()` غير موجودة على
        // نسخة الملف الاختبارية فيبقى الفحص بلا أثر هناك.
        $data = $request->validate([
            'file' => [
                'required',
                'file',
                'max:'.(int) config('schoolfinder.documents.max_kb', 10240),
            ],
        ], [
            'file.max' => 'حجم الملف يتجاوز الحد المسموح.',
            'file.required' => 'الملف مطلوب.',
        ]);

        $doc = $this->files->store($request->user(), $doc, $data['file']);

        return ApiEnvelope::created(
            ApplicationDocumentResource::make($doc),
            route('api.v1.applications.documents.update', [
                'id' => $application->id,
                'document' => $doc->id,
            ]),
            ['documents_pending_count' => $this->pendingDocuments($application)],
        );
    }

    /**
     * GET /applications/{id}/documents/{document}/file
     *
     * رابط موقّع يُطلب عند الحاجة لا محمول في الحمولة: المنتهي
     * في ذاكرة العميل يفشل عند الضغط، والطلب يُجدِّده.
     */
    public function documentFileUrl(Request $request, int $id, int $document): JsonResponse
    {
        $this->assertLevel($request, 'M04', 'document');

        [, $doc] = $this->findDocument($request, $id, $document);

        return ApiEnvelope::item([
            'url' => $this->files->signedUrl($request->user(), $doc),
            'expires_in' => (int) config('schoolfinder.documents.signed_url_minutes', 10) * 60,
            'original_name' => $doc->original_name,
            'mime_type' => $doc->mime_type,
        ]);
    }

    /**
     * DELETE /applications/{id}/documents/{document}/file
     *
     * يحذف الملف لا الصفّ. الصفّ حالة مراجعة بحد ذاته، وحذفه
     * يمحو سجل التدقيق معه.
     */
    public function destroyDocumentFile(Request $request, int $id, int $document): JsonResponse
    {
        $this->assertLevel($request, 'M04', 'document');

        [$application, $doc] = $this->findDocument($request, $id, $document);

        $this->files->destroy($request->user(), $doc);

        return ApiEnvelope::item(
            ApplicationDocumentResource::make($doc->refresh()),
            ['documents_pending_count' => $this->pendingDocuments($application)],
        );
    }

    /**
     * المستند ضمن طلبه، أو 404.
     *
     * @return array{0: Application, 1: ApplicationDocument}
     */
    private function findDocument(Request $request, int $id, int $document): array
    {
        $application = $this->findApplication($request, $id);

        $doc = ApplicationDocument::query()
            ->where('application_id', $application->id)
            ->whereKey($document)
            ->first();

        if ($doc === null) {
            throw ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => 'document', 'module' => 'M04']);
        }

        return [$application, $doc];
    }

    /**
     * GET /applications/filters
     */
    public function filters(Request $request): JsonResponse
    {
        $orgId = $this->organizationId($request);
        $branchIds = $this->scopedBranchIds($request);

        return ApiEnvelope::item([
            'reference' => $this->scopeReference($request),
            'tabs' => collect(self::TABS)->map(fn (string $key) => [
                'key' => $key,
                'label' => __('messages.applications.tabs.'.$key),
            ])->values()->all(),
            'statuses' => ApplicationService::pipelineStatuses(),
            // شريط حالات القائمة (M04 S01) بأعداده الحالية في نطاق المستخدم.
            'list_statuses' => collect(WebApplicationController::LIST_STATUSES)->map(fn (string $key) => [
                'key' => $key,
                'label' => __('messages.applications.list.s_'.$key),
                'primary' => in_array($key, WebApplicationController::PRIMARY_STATUSES, true),
                'count' => WebApplicationController::applyListStatus($this->scopedQuery($request, Application::class), $key)->count(),
            ])->values()->all(),
            'decision_types' => collect(config('schoolfinder.application.decision_types', []))
                ->map(fn (string $key) => [
                    'key' => $key,
                    'label' => ApplicationService::decisionLabel($key),
                ])->values()->all(),
            'document_statuses' => ['missing', 'submitted', 'approved'],
            'grades' => Application::where('organization_id', $orgId)
                ->distinct()->orderBy('grade')->pluck('grade')->filter()->all(),
            'assignees' => User::where('organization_id', $orgId)
                ->where('is_active', true)->orderBy('name')->get(['id', 'name', 'is_active']),
        ]);
    }

    /* ------------------------------------------------------------------ */

    /** @return array<string, int> */
    private function counts(Builder $base): array
    {
        $active = fn (Builder $q) => $q->whereNotIn('status', ApplicationService::terminalStatuses());

        return [
            'all' => (clone $base)->count(),
            'active' => (clone $base)->where($active)->count(),
            'documents' => (clone $base)->whereIn('status', ['docs_review', 'evaluation'])->count(),
            'interviews' => (clone $base)->where('status', 'interview')->count(),
            'decisions' => (clone $base)->where('status', 'decision')->count(),
            'enrolled' => (clone $base)->where('status', 'enrolled')->count(),
            'pending_docs' => ApplicationDocument::query()
                ->whereIn('application_id', (clone $base)->select('id'))
                ->where('required', true)
                ->where('status', '!=', 'approved')
                ->count(),
        ];
    }

    private function applyTab(Builder $query, string $tab): Builder
    {
        return match ($tab) {
            'active' => $query->whereNotIn('status', ApplicationService::terminalStatuses()),
            'documents' => $query->whereIn('status', ['docs_review', 'evaluation']),
            'interviews' => $query->where('status', 'interview'),
            'decisions' => $query->where('status', 'decision'),
            'enrolled' => $query->where('status', 'enrolled'),
            default => $query,
        };
    }

    private function applyFilters(
        Builder $query,
        Request $request,
        ?int $branchId,
        ?int $yearId,
        ?string $status,
    ): Builder {
        $query = $this->applySearch($request, $query, ['first_name', 'last_name', 'phone', 'guardian_name']);

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        if ($yearId !== null) {
            $query->where('academic_year_id', $yearId);
        }

        if ($status !== null) {
            $query = WebApplicationController::applyListStatus($query, $status);
        }

        return $query;
    }

    /**
     * سياسة المستندات: ما هو مطلوب وما ينقص الآن.
     *
     * تُرجَع في show لأن العميل يحتاج «٣ ناقصة» في القائمة و«أيها»
     * في الملف، والمصدر واحد (required && status != approved).
     */
    private function documentPolicy(Application $application): array
    {
        $documents = $application->documents;

        $required = $documents->where('required', true);
        $approved = $required->where('status', 'approved');

        return [
            'total' => $documents->count(),
            'required_total' => $required->count(),
            'approved_required' => $approved->count(),
            'pending' => $this->pendingDocuments($application),
            'is_complete' => $this->pendingDocuments($application) === 0,
            'source' => 'application.admission_policy',
        ];
    }

    private function pendingDocuments(Application $application): int
    {
        return $application->documents
            ->filter(fn (ApplicationDocument $d) => $d->required && $d->status !== 'approved')
            ->count();
    }

    /**
     * الانتقالات المسموحة الآن — يرسلها الخادم بدل أن يثبتّتها
     * العميل، فيبقى تطبيق من كُتب قبل تغيير القواعد صامداً.
     *
     * @return array<int, string>
     */
    private function allowedTransitions(Application $application): array
    {
        return array_values(array_filter(
            ApplicationService::validStatuses(),
            fn (string $to) => $this->applications->canTransition($application, $to),
        ));
    }

    /**
     * @return array<int, string>
     */
    /**
     * أنواع القرار المعروضة لهذا الطلب.
     *
     * القائمة إرشاد للعميل لا تنفيذ: التحقق النهائي يبقى في
     * ApplicationService::recordDecision(). لكنها يجب أن تقول ما
     * سيحدث فعلاً — أن تعرض «accept» ثم تردّ 422 لأن مقابلة لم تكتمل
     * يجعل العميل يرسل طلباً doomed مرتين.
     */
    private function allowedDecisions(Request $request, ?Application $application = null): array
    {
        if (! PermissionScopeService::can($request->user(), 'M04', 'record')) {
            return [];
        }

        $types = config('schoolfinder.application.decision_types', []);

        if ($application === null) {
            return $types;
        }

        if ($this->interviewBlocksAccept($application)) {
            return array_values(array_filter(
                $types,
                fn ($type) => $type !== 'accept',
            ));
        }

        return $types;
    }

    /**
     * هل يمنع S04 interview_decision_required القبول الآن؟
     *
     * نفس شرط الخدمة تماماً — لا نسخة ثانية منه، فنسخة ثانية هي
     * كيف يختلف ما يُعرض عن ما يُنفَّذ.
     *
     * @see ApplicationService::acceptBlockedByMissingInterview()
     */
    private function interviewBlocksAccept(Application $application): bool
    {
        return app(ApplicationService::class)->acceptBlockedByMissingInterview($application);
    }

    /**
     * هل يمكن تسجيل هذا الطلب الآن؟
     *
     * التسجيل باب M05، لكن القبول شرطه — فلا يفرض هذا الشرط هنا:
     * can_register قراءة للإرشاد، والتحقق النهائي يبقى في
     * SeatService::register() حيث معادلة السعة.
     */
    private function canRegister(Request $request, Application $application): bool
    {
        return $application->decision_type === 'accept'
            && $application->registration_number === null
            && PermissionScopeService::canViewModule($request->user(), 'M05');
    }

    private function requireField(Request $request, string $field): string
    {
        $value = $request->input($field);

        if (! is_string($value) || $value === '') {
            throw ApiException::field(ErrorCode::REQUIRED, $field);
        }

        return $value;
    }

    /**
     * يفرض مستوى «سجل» على عملية كتابة.
     *
     * middleware الوحدة يفرض m{nn}.screen فقط (قراءة). الكتابة
     * مستوى منفصل، والخلط بينهما يوسّع الصلاحية بغير قصد.
     */
    private function findApplication(Request $request, int $id): Application
    {
        $application = Application::find($id);

        $this->authorizeRecord($request, $application, 'M04', 'application');

        return $application;
    }
}
