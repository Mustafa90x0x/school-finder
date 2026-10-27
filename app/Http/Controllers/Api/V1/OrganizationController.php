<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ErrorCode;
use App\Http\Api\ApiEnvelope;
use App\Http\Resources\BranchResource;
use App\Http\Resources\OrganizationFacilityResource;
use App\Http\Resources\OrganizationFollowerResource;
use App\Http\Resources\OrganizationMediaResource;
use App\Http\Resources\OrganizationProgramResource;
use App\Http\Resources\OrganizationPublishLogResource;
use App\Http\Resources\OrganizationResource;
use App\Http\Resources\OrganizationReviewResource;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\OrganizationFacility;
use App\Models\OrganizationFollower;
use App\Models\OrganizationMedia;
use App\Models\OrganizationProgram;
use App\Models\OrganizationPublishLog;
use App\Models\OrganizationReview;
use App\Services\OrgService;
use App\Services\PermissionScopeService;
use App\Services\SubscriptionLimitWarning;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * M06 — ملف المؤسسة.
 *
 * كل المجموعات هنا مؤسسية لا فروعية: لا واحدة منها تحمل branch_id،
 * فكل الاستعلامات orgScopedQuery لا scopedQuery. فرعان من فروع
 * المؤسسة يريان الملف نفسه — وهذا مقصود، لا نقص نطاق.
 *
 * قراران يختلفان عن الويب:
 *
 * 1. التبديل يبقى تبديلاً في الخدمة، لكن المسار يستقبل الحالة
 *    المطلوبة لا "اقلب". PATCH /branches/{id} بـ {"is_active": true}
 *    Put-if-changed يجعل الطلب زائلاً (إرساله مرتين لا يبدّل مرتين)،
 *    و POST /toggle يحتاج عميلاً يقرأ قبل أن يكتب ليعرف الحالة.
 *    الخدمة نفسها لا تغيّر: يُستدعى toggleBranch عند الاختلاف فقط،
 *    فالتدقيق لا يسجّل حركة لم تحدث.
 *
 * 2. PUT للملف الأساسي لا PATCH — انظر SettingController لنفس السبب:
 *    updateProfile يكتب كل حقل بـ ?? null، فالحقل المُغفل يصير null.
 */
class OrganizationController extends ApiController
{
    /**
     * التبويبات كما في organization.index — عشرة تبويبات، اثنان منها
     * عن النشر ('publish' و 'publishlog') لا واحد.
     */
    private const TABS = [
        'overview', 'basic', 'branches', 'programs', 'facilities',
        'media', 'publish', 'reviews', 'followers', 'publishlog',
    ];

    public function __construct(
        private readonly OrgService $org,
        private readonly SubscriptionLimitWarning $limits,
    ) {
    }

    /**
     * GET /organization?tab=...
     *
     * تبويب مجهول خطأ تصفية لا تدهد إلى 'overview': العميل يختار
     * التبويب ويردّ الخطأ. الويب يهدّ إلى overview ويخفي الخطأ.
     */
    public function index(Request $request): JsonResponse
    {
        $tab = $request->query('tab', 'overview');

        if (! in_array($tab, self::TABS, true)) {
            $this->failFilter('tab');
        }

        $organization = $this->organization($request);

        return ApiEnvelope::item(match ($tab) {
            'overview' => $this->overview($request, $organization),
            'basic' => OrganizationResource::make($organization),
            'branches' => $this->branches($request, $organization),
            'programs' => $this->programs($request, $organization),
            'facilities' => $this->facilities($request, $organization),
            'media' => $this->media($request, $organization),
            'publish' => $this->publishTab($request, $organization),
            'reviews' => $this->reviews($request),
            'followers' => $this->followers($request),
            'publishlog' => $this->publishLog($request),
        }, [
            'tab' => $tab,
            'tabs' => self::TABS,
            'can_write' => $this->canWrite($request),
        ]);
    }

    /**
     * GET /organization/filters
     *
     * القوائم المرجعية: قيم مغلقة تحتاجها الواجهة لبناء النموذج.
     * facility_statuses و media_types و review_statuses تصل
     * بالشكل ['active' => ['color' => 'green']] — نمرّر اللون كما
     * هو لأن الواجهة تستعمله، ولا نوسّعها إلى value/label لأن
     * Config يعرّفها هكذا ولاGui التزم بتلك الصيغة.
     */
    public function filters(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M06', 'screen');

        return ApiEnvelope::item([
            'stages' => OrgService::stages(),
            'facility_types' => OrgService::facilityTypes(),
            'facility_statuses' => OrgService::facilityStatuses(),
            'media_types' => OrgService::mediaTypes(),
            'review_statuses' => OrgService::reviewStatuses(),
            'follower_sources' => OrgService::followerSources(),
            'publish' => [
                'required_fields' => config('schoolfinder.org.publish.required_fields', []),
            ],
        ]);
    }

    /**
     * PUT /organization/profile
     *
     * استبدال كامل. لا slug ولا status ولا timezone ولا locale:
     * نموذج الويب لا يحرّرها، وجعلها قابلة للكتابة عبر الـ API
     * يخلق طريقاً حول مقيّد آخر.
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M06');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'tagline' => ['nullable', 'string', 'max:120'],
            'about' => ['nullable', 'string', 'max:4000'],
            'description' => ['nullable', 'string', 'max:2000'],
            'license_no' => ['nullable', 'string', 'max:120'],
            'founded_year' => ['nullable', 'integer', 'between:1950,2030'],
            'accreditation' => ['nullable', 'string', 'max:160'],
            'address' => ['nullable', 'string', 'max:255'],
            'website' => ['nullable', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:120'],
        ]);

        $organization = $this->org->updateProfile($request->user(), $data);

        return ApiEnvelope::item(OrganizationResource::make($organization), [
            'replaced_whole_profile' => true,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* الفروع                                                               */
    /* ------------------------------------------------------------------ */

    public function showBranch(Request $request, int $id): JsonResponse
    {
        return ApiEnvelope::item(BranchResource::make($this->findBranch($request, $id)));
    }

    public function storeBranch(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M06');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:30', 'alpha_num'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'integer'],
        ]);

        $branch = $this->org->createBranch($request->user(), $data);

        return ApiEnvelope::created(
            BranchResource::make($branch),
            route('api.v1.organization.branches.show', ['id' => $branch->id]),
            $this->limits->metaFor($request->user(), 'branches'),
        );
    }

    public function updateBranch(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M06');

        $branch = $this->findBranch($request, $id);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);

        return ApiEnvelope::item(BranchResource::make(
            $this->putIfChanged($request, $branch, (bool) $data['is_active'], fn (Branch $b) => $this->org->toggleBranch($request->user(), $b)),
        ));
    }

    /* ------------------------------------------------------------------ */
    /* البرامج                                                              */
    /* ------------------------------------------------------------------ */

    public function showProgram(Request $request, int $id): JsonResponse
    {
        return ApiEnvelope::item(OrganizationProgramResource::make($this->findProgram($request, $id)));
    }

    public function storeProgram(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M06');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'stage' => ['required', Rule::in(OrgService::stages())],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'integer'],
            // M06 S04 (لوحة التصميم): حقول اختيارية جديدة.
            'curriculum' => ['nullable', 'string', 'max:120'],
            'languages' => ['nullable', 'string', 'max:120'],
            'admission_status' => ['nullable', Rule::in(array_keys(config('m06.admission_statuses')))],
            // نشر عام: التقديم الإلكتروني للبرنامج — بلاغ قيمه لمحرك زرّ الملف العام.
            'online_application_enabled' => ['nullable', 'boolean'],
            'grades' => ['nullable', 'array', 'max:30'],
            'grades.*' => ['string', 'max:60'],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['integer'],
            'description_en' => ['nullable', 'string', 'max:2000'],
        ]);

        $data['admission_status'] = $data['admission_status'] ?? 'open';
        $program = app(\App\Services\OrgProfileService::class)->saveProgram($request->user(), null, $data);

        return ApiEnvelope::created(
            OrganizationProgramResource::make($program),
            route('api.v1.organization.programs.show', ['id' => $program->id]),
        );
    }

    public function updateProgram(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M06');

        $program = $this->findProgram($request, $id);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);

        return ApiEnvelope::item(OrganizationProgramResource::make(
            $this->putIfChanged($request, $program, (bool) $data['is_active'], fn (OrganizationProgram $p) => $this->org->toggleProgram($request->user(), $p)),
        ));
    }

    /* ------------------------------------------------------------------ */
    /* المرافق                                                             */
    /* ------------------------------------------------------------------ */

    public function showFacility(Request $request, int $id): JsonResponse
    {
        return ApiEnvelope::item(OrganizationFacilityResource::make($this->findFacility($request, $id)));
    }

    public function storeFacility(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M06');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'type' => ['required', Rule::in(array_keys(OrgService::facilityTypes()))],
            'capacity' => ['nullable', 'integer', 'min:0', 'max:1000'],
            //Statuses مقفولة: حالتان لا ثالثة، فالحقل يُتحقَّق منه
            //بقائمة المرجع لا بـ string.
            'status' => ['required', Rule::in(array_keys(OrgService::facilityStatuses()))],
            'notes' => ['nullable', 'string', 'max:1000'],
            // M06 S05 (لوحة التصميم): حقول اختيارية جديدة.
            'kind' => ['nullable', Rule::in(config('m06.facility_kinds'))],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['integer'],
            'status_note' => ['nullable', 'string', 'max:80'],
        ]);

        $data['kind'] = $data['kind'] ?? 'facility';
        $facility = app(\App\Services\OrgProfileService::class)->saveFacility($request->user(), null, $data);

        return ApiEnvelope::created(
            OrganizationFacilityResource::make($facility),
            route('api.v1.organization.facilities.show', ['id' => $facility->id]),
        );
    }

    public function updateFacility(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M06');

        $facility = $this->findFacility($request, $id);
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(OrgService::facilityStatuses()))],
        ]);

        return ApiEnvelope::item(OrganizationFacilityResource::make(
            $this->putIfChanged($request, $facility, (string) $data['status'], fn (OrganizationFacility $f) => $this->org->toggleFacility($request->user(), $f)),
        ));
    }

    /* ------------------------------------------------------------------ */
    /* الوسائط                                                             */
    /* ------------------------------------------------------------------ */

    public function storeMedia(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M06');

        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:160'],
            'type' => ['required', Rule::in(array_keys(OrgService::mediaTypes()))],
            'url' => ['required', 'string', 'max:255'],
            'is_featured' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'integer'],
        ]);

        $media = $this->org->addMedia($request->user(), $data);

        return ApiEnvelope::created(
            OrganizationMediaResource::make($media),
            route('api.v1.organization.media.show', ['id' => $media->id]),
        );
    }

    public function showMedia(Request $request, int $id): JsonResponse
    {
        return ApiEnvelope::item(OrganizationMediaResource::make($this->findMedia($request, $id)));
    }

    public function destroyMedia(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M06');

        $media = $this->findMedia($request, $id);
        $this->org->removeMedia($request->user(), $media);

        // DELETEkj: not 204. The body carries the deleted id so a
        // client can drop the row from its list without a refetch;
        // 204 with no body leaves it guessing.
        return ApiEnvelope::item(['id' => (int) $media->id], ['deleted' => true]);
    }

    /* ------------------------------------------------------------------ */
    /* المراجعات                                                            */
    /* ------------------------------------------------------------------ */

    public function showReview(Request $request, int $id): JsonResponse
    {
        return ApiEnvelope::item(OrganizationReviewResource::make($this->findReview($request, $id)));
    }

    /**
     * POST /organization/reviews
     *
     * status غير قابل للكتابة عند الإنشاء. حركة الإشراف تكتب
     * reviewed_by و reviewed_at، ولو قُبل الحقل لقيّمت المراجعة
     * نفسها لحظة ظهورها فيها لترك أثراً بلا مشرف قائم.
     */
    public function storeReview(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M06');

        $data = $request->validate([
            'reviewer_name' => ['required', 'string', 'max:120'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);

        $review = $this->org->createReview($request->user(), $data);

        return ApiEnvelope::created(
            OrganizationReviewResource::make($review),
            route('api.v1.organization.reviews.show', ['id' => $review->id]),
        );
    }

    public function updateReviewStatus(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M06');

        $review = $this->findReview($request, $id);
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(OrgService::reviewStatuses()))],
        ]);

        return ApiEnvelope::item(
            OrganizationReviewResource::make($this->org->moderateReview($request->user(), $review, $data['status'])),
        );
    }

    /* ------------------------------------------------------------------ */
    /* المتابعون                                                            */
    /* ------------------------------------------------------------------ */

    public function showFollower(Request $request, int $id): JsonResponse
    {
        return ApiEnvelope::item(OrganizationFollowerResource::make($this->findFollower($request, $id)));
    }

    public function storeFollower(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M06');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'contact' => ['required', 'string', 'max:160'],
            'source' => ['nullable', Rule::in(OrgService::followerSources())],
        ]);

        $follower = $this->org->addFollower($request->user(), $data);

        return ApiEnvelope::created(
            OrganizationFollowerResource::make($follower),
            route('api.v1.organization.followers.show', ['id' => $follower->id]),
        );
    }

    public function destroyFollower(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M06');

        $follower = $this->findFollower($request, $id);
        $this->org->removeFollower($request->user(), $follower);

        return ApiEnvelope::ok(['id' => (int) $follower->id]);
    }

    /* ------------------------------------------------------------------ */
    /* النشر وسجله                                                         */
    /* ------------------------------------------------------------------ */

    /**
     * POST /organization/publish
     *
     *OrgService يرمي DomainRuleViolation بـ 409 و org_not_ready_to_publish
     * عند نقص البيانات. الخلافة المطبّقة (انظر bootstrap/app.php) هي
     * التي تختار 409: نقص الجاهزية تعارض حالة لا خطأ في الطلب.
     */
    public function publish(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M06');

        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);

        $organization = $this->org->publish($request->user(), $data['note'] ?? null);

        return ApiEnvelope::item(OrganizationResource::make($organization), [
            'action' => 'published',
            'rev' => (int) $organization->published_rev,
        ]);
    }

    /**
     * POST /organization/submit-review
     *
     * إرسال المسودة للمراجعة قبل الاعتماد والنشر (تصميم M06 S10).
     * يرفض بـ 409 إن نقصت متطلبات النشر، أو إن كان الملف منشوراً بلا تغييرات معلّقة.
     * الاعتماد نفسه هو POST /organization/publish.
     */
    public function submitReview(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M06');

        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $organization = \App\Models\Organization::findOrFail($this->organizationId($request));
        $changes = app(\App\Services\OrgDraftService::class)->changes($organization)->count();

        $organization = $this->org->submitForReview($request->user(), $data['note'] ?? null, $changes);

        return ApiEnvelope::item(OrganizationResource::make($organization), [
            'action' => 'review_requested',
            'pending_changes' => $changes,
        ]);
    }

    public function unpublish(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M06');

        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);

        $organization = $this->org->unpublish($request->user(), $data['note'] ?? null);

        return ApiEnvelope::item(OrganizationResource::make($organization), [
            'action' => 'unpublished',
            // unpublish لا يزيد الرقم: النسخة تبقى آخر نسخة منشورة،
            // وسحب النشر أثر لا نسخة جديدة.
            'rev' => (int) $organization->published_rev,
        ]);
    }

    public function showPublishLog(Request $request, int $id): JsonResponse
    {
        $log = $this->orgScopedQuery($request, OrganizationPublishLog::class)->find($id);
        $this->authorizeRecord($request, $log, 'M06', 'publish_log');

        return ApiEnvelope::item(OrganizationPublishLogResource::make($log->load('author')));
    }

    /* ------------------------------------------------------------------ */
    /* التبويبات                                                           */
    /* ------------------------------------------------------------------ */

    /**
     * overview: بطاقة واحدة تجمع ما تحتاجه الشاشة الأولى دون أن
     * تُحمَّل المجموعات السبع كاملة. شاشة الويب ترسلها كلها
     * وتُنفق سبعة استعلامات على تبويب واحد.
     */
    private function overview(Request $request, Organization $organization): array
    {
        $reviews = $this->reviewsQuery($request)->get();

        return [
            'organization' => OrganizationResource::make($organization),
            'totals' => $this->totals($request, $organization, $reviews),
            // آخر ثلاثة آثار نشر: يكفي لlatest في البطاقة، وسجل
            // النشر الكامل له مساره.
            'recent_publish_log' => OrganizationPublishLogResource::collection(
                $this->orgScopedQuery($request, OrganizationPublishLog::class)
                    ->with('author')
                    ->latest('id')
                    ->limit(3)
                    ->get(),
            ),
        ];
    }

    private function branches(Request $request, Organization $organization): array
    {
        return BranchResource::collection(
            $this->orgScopedQuery($request, Branch::class)->orderBy('sort')->orderBy('id')->get(),
        )->resolve($request);
    }

    private function programs(Request $request, Organization $organization): array
    {
        return OrganizationProgramResource::collection(
            $this->orgScopedQuery($request, OrganizationProgram::class)->orderBy('sort')->orderBy('id')->get(),
        )->resolve($request);
    }

    private function facilities(Request $request, Organization $organization): array
    {
        return OrganizationFacilityResource::collection(
            $this->orgScopedQuery($request, OrganizationFacility::class)->orderByDesc('id')->get(),
        )->resolve($request);
    }

    private function media(Request $request, Organization $organization): array
    {
        return OrganizationMediaResource::collection(
            $this->orgScopedQuery($request, OrganizationMedia::class)
                ->orderByDesc('is_featured')->orderBy('sort')->orderBy('id')->get(),
        )->resolve($request);
    }

    private function reviews(Request $request): array
    {
        return [
            'reviews' => OrganizationReviewResource::collection($this->reviewsQuery($request)->get())->resolve($request),
            // التوزيع على كامل المراجعات لا على المُصفّاة. لو اشتُقّ
            // من نفس الاستعلام لحسب نفسه بنفسه: status=approved
            // يعطي توزيعاً فيه approved وحده، فينهار العدّاد إلى صفر
            // كلما ضيّق المستخدم التصفية.
            'distribution' => $this->orgScopedQuery($request, OrganizationReview::class)
                ->selectRaw('status, count(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status')
                ->all(),
        ];
    }

    private function followers(Request $request): array
    {
        return OrganizationFollowerResource::collection(
            $this->orgScopedQuery($request, OrganizationFollower::class)->latest('followed_at')->get(),
        )->resolve($request);
    }

    private function publishLog(Request $request): array
    {
        return OrganizationPublishLogResource::collection(
            $this->orgScopedQuery($request, OrganizationPublishLog::class)->with('author')->latest('id')->get(),
        )->resolve($request);
    }

    private function publishTab(Request $request, Organization $organization): array
    {
        return [
            'organization' => OrganizationResource::make($organization),
            // القائمتان معاً: النسبة للعدّاد، والقائمة للسبب الذي
            // تعلّمه الواجهة سطراً سطراً. الأولى رقم والثانية تفسير.
            'completeness_percent' => $this->org->completenessPercent($organization),
            'missing' => $this->org->completeness($organization),
            'is_published' => (bool) $organization->is_published,
            'published_rev' => (int) $organization->published_rev,
        ];
    }

    private function reviewsQuery(Request $request)
    {
        $status = $request->query('status');

        $query = $this->orgScopedQuery($request, OrganizationReview::class);

        // حالة مجهولة تُخطأ لا تُهدأ. المقصود هنا عكس ?tab=:
        // "لا مراجعات بهذه الحالة" جوابها قائمة فارغة، أما "الحالة
        // ليست في القاموس" فخطأ تصفية. الويب يهدّ إلى الكل في
        // الحالتين ويخفي الفرق.
        if ($status !== null && $status !== '') {
            if (! array_key_exists($status, OrgService::reviewStatuses())) {
                $this->failFilter('status');
            }

            $query->where('status', $status);
        }

        return $query->latest('id');
    }

    private function totals(Request $request, Organization $organization, $reviews): array
    {
        $branchIds = $this->orgScopedQuery($request, Branch::class)->pluck('id');

        return [
            'branches' => $branchIds->count(),
            'branches_active' => $this->orgScopedQuery($request, Branch::class)->where('is_active', true)->count(),
            'programs' => $this->orgScopedQuery($request, OrganizationProgram::class)->count(),
            'programs_active' => $this->orgScopedQuery($request, OrganizationProgram::class)->where('is_active', true)->count(),
            'facilities' => $this->orgScopedQuery($request, OrganizationFacility::class)->count(),
            'media' => $this->orgScopedQuery($request, OrganizationMedia::class)->count(),
            'followers' => $this->orgScopedQuery($request, OrganizationFollower::class)->count(),
            'reviews' => $reviews->count(),
            'reviews_by_status' => $reviews->groupBy('status')->map->count()->all(),
            'avg_rating' => $reviews->where('status', 'approved')->avg('rating'),
            'completeness_percent' => $this->org->completenessPercent($organization),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* أدوات                                                               */
    /* ------------------------------------------------------------------ */

    /**
     * يضبط الحالة المطلوبة إن اختلفت عمّا هي عليه.
     *
     * الخدمة تقدّم toggle لا set، وهذه الحيلة تجعلها put دون
     * تغيير توقيعها: تستدعي toggle عند الاختلاف فقط. النتيجة
     * idempotence وسجل تدقيق بلا حركة صفرية — نفس ما يفعله
     * toggleReadiness في M11.
     */
    private function putIfChanged(Request $request, $model, $desired, callable $toggle)
    {
        $current = $model instanceof OrganizationFacility ? $model->status : (bool) $model->is_active;

        if ($current === $desired) {
            return $model;
        }

        return $toggle($model);
    }

    private function findBranch(Request $request, int $id): Branch
    {
        return $this->findScoped($request, Branch::class, $id, 'branch');
    }

    private function findProgram(Request $request, int $id): OrganizationProgram
    {
        return $this->findScoped($request, OrganizationProgram::class, $id, 'program');
    }

    private function findFacility(Request $request, int $id): OrganizationFacility
    {
        return $this->findScoped($request, OrganizationFacility::class, $id, 'facility');
    }

    private function findMedia(Request $request, int $id): OrganizationMedia
    {
        return $this->findScoped($request, OrganizationMedia::class, $id, 'media');
    }

    private function findReview(Request $request, int $id): OrganizationReview
    {
        return $this->findScoped($request, OrganizationReview::class, $id, 'review');
    }

    private function findFollower(Request $request, int $id): OrganizationFollower
    {
        return $this->findScoped($request, OrganizationFollower::class, $id, 'follower');
    }

    private function findScoped(Request $request, string $model, int $id, string $type): object
    {
        $record = $this->orgScopedQuery($request, $model)->find($id);
        $this->authorizeRecord($request, $record, 'M06', $type);

        return $record;
    }

    private function organization(Request $request): Organization
    {
        return Organization::findOrFail($this->organizationId($request));
    }

    private function canWrite(Request $request): bool
    {
        return PermissionScopeService::can($request->user(), 'M06', 'record');
    }
}
