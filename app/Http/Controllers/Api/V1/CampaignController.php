<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Exceptions\ErrorCode;
use App\Http\Api\ApiEnvelope;
use App\Http\Resources\CampaignResource;
use App\Http\Resources\OpportunityBriefResource;
use App\Models\AdsCampaign;
use App\Models\Branch;
use App\Models\Opportunity;
use App\Services\CampaignService;
use App\Services\OpportunityService;
use App\Services\SubscriptionLimitWarning;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * الحملات الإعلانية — M07.
 *
 * قرارات تختلف عن الويب:
 *
 * 1) لا مسارات مرقّمة بخطوات المعالج. الويب ينشئ الحملة في أربع
 *    خطوات لأن كل خطوة شاشةٌ منفصلة، لكن الحقول كلها أعمدة على
 *    صفٍّ واحد، وحالة «المسودة الناقصة» حالةُ نطاقٍ لا حالةُ
 *    واجهة: missingForLaunch() ما زال يمنع الإطلاق حتى لو
 *    أُرسلت الحقول كلها طلباً واحداً. فـ POST /campaigns واحد
 *    يكفي، وثلاثة مسارات بأرقام خطوات واجهة لا يحتاجها أحد.
 *
 * 2) الحالة حقل مطلق لا فعل في المسار. الأفعال الخمسة في الويب
 *    (launch/pause/resume/end/archive) ثنائية على خمسة، فالهدف
 *    من كل فعل يحدّده من أين جئت وإلى أين ذهبت: PATCH
 *    /campaigns/{id}/status {status: "paused"} واحد بدل خمسة
 *    مسارات، والانتقال غير القانوني 409 لا 422.
 *
 * 3) الإسناد مورد فرعي بأفعال HTTP: POST تُسند وDELETE تفكّ.
 *    «إلغاء إسناد» تاردة في الواجهة لأنها زرّان على الشاشة نفسها.
 */
class CampaignController extends ApiController
{
    public function __construct(
        private CampaignService $campaigns,
        private SubscriptionLimitWarning $limits,
    ) {}

    /* ------------------------------------------------------------------ */
    /* القراءة */
    /* ------------------------------------------------------------------ */

    public function index(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M07', 'screen');

        $request->validate([
            'status' => ['sometimes', Rule::in(array_keys(CampaignService::statuses()))],
        ]);

        $status = $request->query('status');

        $orgId = $this->organizationId($request);

        // نطاق الفروع (M07): حملة فرع خارج نطاق المستخدم لا تُقرأ؛ حملة بلا فرع لكل الفروع فقط.
        $campaigns = app(\App\Services\Ads\CampaignOpsService::class)->visibleQuery($request->user())
            ->when($status, fn ($q) => $q->where('status', $status))
            ->with('author')
            ->latest('id')
            ->limit(100)
            ->get();

        return ApiEnvelope::item([
            'campaigns' => CampaignResource::collection($campaigns)->resolve($request),
            'totals' => $this->campaigns->indexTotals($orgId, $status),
        ]);
    }

    public function filters(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M07', 'screen');

        return ApiEnvelope::item([
            // معالج الحملة (تصميم M07 S02…S05): النتائج وأزرارها، القوالب، الباقات، المواضع، الحد الأقصى للأيام.
            'wizard' => $this->wizardCatalog($this->organizationId($request)),
            'statuses' => CampaignService::statuses(),
            'objectives' => CampaignService::objectives(),
            'channels' => CampaignService::channels(),
            'currencies' => CampaignService::currencies(),
            'target_grades' => CampaignService::targetGrades(),
            'terminals' => CampaignService::terminals(),
            'stages' => $this->stages(),
            // الخطوة الأولى تحتاج فروع المؤسسة، والحملات ليست
            // للفرع فلا يقيّدها نطاق الفروع: المرشّح من العميل
            // لا من خادم.
            'branches' => $this->orgScopedQuery($request, Branch::class)
                ->orderBy('sort')
                ->orderBy('id')
                ->get(['id', 'name', 'code', 'is_active']),
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M07', 'screen');

        $campaign = $this->findCampaign($request, $id);
        $tab = $this->tab($request);

        $record = $this->present($request, $campaign);

        if ($tab === 'performance') {
            return ApiEnvelope::item([
                'campaign' => $record,
                'kpis' => $this->campaigns->kpis($campaign),
                'attributed' => $this->attributedLeads($request, $campaign),
                'unattributed' => $this->unattributedLeads($request),
            ], ['tab' => $tab, 'tabs' => $this->tabs()]);
        }

        return ApiEnvelope::item([
            'campaign' => $record,
            'branches' => $this->orgScopedQuery($request, Branch::class)
                ->orderBy('sort')
                ->orderBy('id')
                ->get(['id', 'name', 'code', 'is_active']),
            'channels' => CampaignService::channels(),
            'objectives' => CampaignService::objectives(),
            'statuses' => CampaignService::statuses(),
            'currencies' => CampaignService::currencies(),
            'stages' => $this->stages(),
        ], ['tab' => $tab, 'tabs' => $this->tabs()]);
    }

    /* ------------------------------------------------------------------ */
    /* الكتابة */
    /* ------------------------------------------------------------------ */

    public function store(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M07');

        $data = $request->validate($this->rules($request, false));

        // الهدف يُشتق من النتيجة المطلوبة (معالج الويب) إن لم يُرسل صراحة.
        $data['objective'] ??= isset($data['outcome'])
            ? (CampaignService::outcomes()[$data['outcome']]['objective'] ?? 'leads')
            : 'leads';

        // خطوتان وثلاث بلا إلزام: المسودة الناقصة حالةٌ مشروعة،
        // وشرط «الحملة الناقصة لا تُطلق» في missingForLaunch لا
        // في التحقق.
        $campaign = $this->campaigns->saveStep($request->user(), null, 1, $data);

        if (isset($data['target_grades']) || isset($data['target_branches'])) {
            $campaign = $this->campaigns->saveStep($request->user(), $campaign, 2, $data);
        }

        if (isset($data['channels']) || isset($data['currency'])) {
            $campaign = $this->campaigns->saveStep($request->user(), $campaign, 3, $data);
        }

        $campaign = $this->saveWizardFields($request, $campaign, $data);

        return ApiEnvelope::created(
            $this->present($request, $campaign->load('author')),
            null,
            ['id' => $campaign->id] + $this->limits->metaFor($request->user(), 'campaigns'),
        );
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M07');

        $campaign = $this->findCampaign($request, $id);

        $data = $request->validate($this->rules($request, true));

        $campaign = $this->campaigns->updateSettings($request->user(), $campaign, $data);
        $campaign = $this->saveWizardFields($request, $campaign, $data);

        return ApiEnvelope::item($this->present($request, $campaign->load('author')));
    }

    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M07');

        $campaign = $this->findCampaign($request, $id);

        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(CampaignService::statuses()))],
        ]);

        $campaign = match ($data['status']) {
            // الهدف 'active' وحده يأتي من حالتين: مسودة تُطلق،
            // ومتوقفة تُستأنف. من أي حالة أخرى يمرّ resume()
            // فيرفض بـ 409.
            'active' => $campaign->status === 'draft'
                ? $this->campaigns->launch($request->user(), $campaign)
                : $this->campaigns->resume($request->user(), $campaign),
            'paused' => $this->campaigns->pause($request->user(), $campaign),
            'ended' => $this->campaigns->end($request->user(), $campaign),
            'archived' => $this->campaigns->archive($request->user(), $campaign),
            // 'draft' هدفٌ غير قابل للوصول من حالة قائمة: لا حالة
            // تُرجِع الحملة إلى مسودة بعد بدء دورة حياتها.
            'draft' => throw ApiException::conflict(ErrorCode::INVALID_CAMPAIGN_TRANSITION, [
                'reason' => ErrorCode::INVALID_CAMPAIGN_TRANSITION,
                'module' => 'M07',
                'from' => $campaign->status,
                'to' => 'draft',
            ]),
        };

        return ApiEnvelope::item($this->present($request, $campaign->load('author')));
    }

    /**
     * PUT /campaigns/{id}/package
     *
     * الباقة والجدولة والدفع (الخطوة 3): commit=true (الافتراض) يتحقق من الحد الأقصى للأيام
     * والأيام المحجوزة والسعر المعتمد، ثم يدفع لمن يملك الإذن المالي (فاتورة ADS-…)
     * أو يسجّل طلب دفع لغيره. commit=false يحفظ مسودة بلا دفع. بعد الدفع لا تتغير الباقة ولا الفترة.
     */
    public function package(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M07');
        $campaign = $this->findCampaign($request, $id);
        $commit = $request->boolean('commit', true);

        $data = $request->validate([
            'package' => [$commit ? 'required' : 'nullable', Rule::in(array_keys(CampaignService::packages()))],
            'start_at' => [$commit ? 'required' : 'nullable', 'date', 'after_or_equal:today'],
            'end_at' => [$commit ? 'required' : 'nullable', 'date', 'after_or_equal:start_at'],
            'payment_method_id' => [
                'nullable', 'integer',
                Rule::exists('payment_methods', 'id')->where(fn ($q) => $q->where('organization_id', $this->organizationId($request))),
            ],
            'commit' => ['sometimes', 'boolean'],
        ]);

        $wasPaid = $campaign->paid_at !== null;
        $campaign = $this->campaigns->savePackage($request->user(), $campaign, $data, $commit);

        return ApiEnvelope::item($this->present($request, $campaign->load('author')), [
            'action' => match (true) {
                $wasPaid => 'locked',
                ! $commit => 'saved',
                $campaign->paid_at !== null => 'paid',
                default => 'payment_requested',
            },
            'can_pay' => CampaignService::canPay($request->user()),
            'amount' => CampaignService::amountFor($campaign->package, $campaign->start_at, $campaign->end_at),
        ]);
    }

    /**
     * GET /campaigns/{id}/booked-days?package=&from=&to=
     *
     * الأيام المحجوزة بالكامل لكل باقة (سعة الحملات المتزامنة) خلال المدى — افتراضه 120 يوماً.
     */
    public function bookedDays(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M07', 'screen');
        $campaign = $this->findCampaign($request, $id);

        $data = $request->validate([
            'package' => ['nullable', Rule::in(array_keys(CampaignService::packages()))],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $from = isset($data['from']) ? \Illuminate\Support\Carbon::parse($data['from']) : now();
        $to = isset($data['to']) ? \Illuminate\Support\Carbon::parse($data['to']) : $from->copy()->addDays(120);
        $packages = isset($data['package']) ? [$data['package']] : array_keys(CampaignService::packages());

        return ApiEnvelope::item([
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'max_days' => CampaignService::maxDays(),
            'booked' => collect($packages)->mapWithKeys(fn ($p) => [$p => $this->campaigns->bookedDays($p, $from, $to, $campaign->id)])->all(),
        ]);
    }

    /**
     * GET /campaigns/{id}/launch-checks
     *
     * شروط الإطلاق الأربعة (الخطوة 4) والخطوات الناقصة في المعالج.
     */
    public function launchChecks(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M07', 'screen');
        $campaign = $this->findCampaign($request, $id);

        $checks = $this->campaigns->launchChecks($campaign);

        return ApiEnvelope::item([
            'checks' => collect($checks)->map(fn ($ok, $key) => [
                'key' => $key,
                'label' => __('messages.campaigns.review.checks.'.$key),
                'met' => (bool) $ok,
            ])->values()->all(),
            'wizard_missing' => $this->campaigns->wizardMissing($campaign),
            'can_launch' => $campaign->status === 'draft' && ! in_array(false, $checks, true) && $this->campaigns->wizardMissing($campaign) === [],
        ]);
    }

    /**
     * POST /campaigns/{id}/image (multipart: image) · GET يعيد الملف · DELETE يحذفه.
     * JPG أو PNG حتى 5 ميغابايت بنسبة 1.91:1؛ مخالفة النسبة 422 على image.
     */
    public function storeImage(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M07');
        $campaign = $this->findCampaign($request, $id);

        $request->validate([
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:'.config('schoolfinder.campaigns.image.max_kb', 5120)],
        ]);

        $campaign = $this->campaigns->storeImage($request->user(), $campaign, $request->file('image'));

        return ApiEnvelope::item($this->present($request, $campaign->load('author')));
    }

    public function image(Request $request, int $id)
    {
        $this->assertLevel($request, 'M07', 'screen');
        $campaign = $this->findCampaign($request, $id);

        if (! $campaign->image_path || ! \Illuminate\Support\Facades\Storage::disk('local')->exists($campaign->image_path)) {
            throw ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => 'campaign_image', 'module' => 'M07']);
        }

        return \Illuminate\Support\Facades\Storage::disk('local')->response($campaign->image_path, null, ['Cache-Control' => 'private, max-age=300']);
    }

    public function destroyImage(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M07');
        $campaign = $this->findCampaign($request, $id);

        $campaign = $this->campaigns->removeImage($request->user(), $campaign);

        return ApiEnvelope::item($this->present($request, $campaign->load('author')));
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M07');

        $campaign = $this->findCampaign($request, $id);

        $this->campaigns->deleteDraft($request->user(), $campaign);

        return ApiEnvelope::item(['id' => $id], ['deleted' => true]);
    }

    /* ------------------------------------------------------------------ */
    /* الإسناد */
    /* ------------------------------------------------------------------ */

    public function attribute(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M07');

        $campaign = $this->findCampaign($request, $id);

        $ids = $this->validateOpportunityIds($request);

        $count = $this->campaigns->attribute($request->user(), $campaign, $ids);

        return ApiEnvelope::item(
            $this->present($request, $campaign->fresh()->load('author')),
            ['attributed' => $count, 'opportunity_ids' => $ids],
        );
    }

    public function unattribute(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M07');

        $campaign = $this->findCampaign($request, $id);

        $ids = $this->validateOpportunityIds($request);

        $count = $this->campaigns->unattribute($request->user(), $campaign, $ids);

        return ApiEnvelope::item(
            $this->present($request, $campaign->fresh()->load('author')),
            ['unattributed' => $count, 'opportunity_ids' => $ids],
        );
    }

    /* ------------------------------------------------------------------ */
    /* مساعدات */
    /* ------------------------------------------------------------------ */

    /**
     * قواعد الإنشاء والتحديث.
     *
     * PATCH مطلق لا جزئي: updateSettings() يقرأ name وobjective
     * وcurrency كمفاتيح مطلوبة لا بمفتاح ناقص. فقواعد «sometimes»
     * كانت ستمرّر طلباً بحقل واحد فيقع في undefined array key
     * بدل 422. فالتحديث يطلب الثلاثة، والاختيارية تُمسح صراحةً
     * بنصف null — وهي تسمية صريحة لا أثر جانبي.
     *
     * @return array<string, mixed>
     */
    private function rules(Request $request, bool $isUpdate): array
    {
        $required = $isUpdate ? 'required' : 'nullable';

        return [
            'name' => [$required, 'string', 'max:160'],
            'objective' => [$required, Rule::in(array_keys(CampaignService::objectives()))],
            'notes' => ['nullable', 'string', 'max:2000'],

            'target_grades' => ['nullable', 'array', 'min:1'],
            'target_grades.*' => ['required', Rule::in(CampaignService::targetGrades())],
            // الفروع تُرفض إن كانت من مؤسسة أخرى بدل إسقاطها
            // صامتاً: exists بمؤسسة يجعل 422 على target_branches
            // تقول للعميل إن المعرّفات خاطئة، لا صامتة.
            'target_branches' => ['nullable', 'array', 'min:1'],
            'target_branches.*' => [
                'required',
                'integer',
                Rule::exists('branches', 'id')->where(
                    fn ($q) => $q->where('organization_id', $this->organizationId($request))
                ),
            ],

            'channels' => ['nullable', 'array', 'min:1'],
            'channels.*' => ['required', Rule::in(array_keys(CampaignService::channels()))],
            'budget' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'currency' => [$required, Rule::in(CampaignService::currencies())],
            'start_at' => ['nullable', 'date'],
            'end_at' => ['nullable', 'date', 'after_or_equal:start_at'],
            'goal_leads' => ['nullable', 'integer', 'min:0', 'max:100000'],

            // حقول معالج الويب (M07 S02…S03) — كلها اختيارية هنا؛ المسودة الناقصة مشروعة.
            'outcome' => ['nullable', Rule::in(array_keys(CampaignService::outcomes()))],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where(fn ($q) => $q->where('organization_id', $this->organizationId($request)))],
            'academic_year_id' => ['nullable', 'integer', Rule::exists('academic_years', 'id')->where(fn ($q) => $q->where('organization_id', $this->organizationId($request)))],
            'governorate' => ['nullable', Rule::in(array_keys(CampaignService::geography($this->organizationId($request))))],
            'area' => ['nullable', 'string', 'max:60'],
            'neighborhoods' => ['nullable', 'array'],
            'neighborhoods.*' => ['string', 'max:60'],
            'stages' => ['nullable', 'array'],
            'stages.*' => [Rule::in(CampaignService::stages())],
            'curricula' => ['nullable', 'array'],
            'curricula.*' => [Rule::in(CampaignService::curricula())],
            'headline' => ['nullable', 'string', 'max:60'],
            'body' => ['nullable', 'string', 'max:150'],
            'cta' => ['nullable', Rule::in(CampaignService::ctas())],
            'landing_url' => ['nullable', 'string', 'max:255'],
        ];
    }

    private const TARGETING_KEYS = ['outcome', 'branch_id', 'academic_year_id', 'governorate', 'area', 'neighborhoods', 'stages', 'curricula'];

    private const CREATIVE_KEYS = ['headline', 'body', 'cta', 'landing_url'];

    /** حفظ حقول المعالج إن أُرسل أي منها: الاستهداف ثم المحتوى الإبداعي. */
    private function saveWizardFields(Request $request, AdsCampaign $campaign, array $data): AdsCampaign
    {
        if (array_intersect_key($data, array_flip(self::TARGETING_KEYS)) !== []) {
            $campaign = $this->campaigns->saveTargeting($request->user(), $campaign, [
                'name' => $campaign->name,
                'outcome' => $campaign->outcome,
                'branch_id' => $campaign->branch_id,
                'academic_year_id' => $campaign->academic_year_id,
                'governorate' => $campaign->governorate,
                'area' => $campaign->area,
                'neighborhoods' => $campaign->neighborhoods ?? [],
                'stages' => $campaign->stages ?? [],
                'curricula' => $campaign->curricula ?? [],
                ...array_intersect_key($data, array_flip(self::TARGETING_KEYS)),
            ]);
        }

        if (array_intersect_key($data, array_flip(self::CREATIVE_KEYS)) !== []) {
            $campaign = $this->campaigns->saveCreative($request->user(), $campaign, [
                'headline' => $campaign->headline,
                'body' => $campaign->body,
                'cta' => $campaign->cta,
                'landing_url' => $campaign->landing_url,
                ...array_intersect_key($data, array_flip(self::CREATIVE_KEYS)),
            ]);
        }

        return $campaign;
    }

    /** @return array<string, mixed> */
    private function wizardCatalog(int $orgId): array
    {
        return [
            'outcomes' => collect(CampaignService::outcomes())->map(fn ($o, $key) => [
                'key' => $key,
                'label' => __('messages.campaigns.outcomes.'.$key),
                'default_cta' => $o['cta'],
                'ctas' => CampaignService::ctasFor($key),
                'landing_path' => config('schoolfinder.campaigns.landing_paths.'.$key),
            ])->values()->all(),
            'ctas' => collect(CampaignService::ctas())->map(fn ($k) => ['key' => $k, 'label' => __('messages.campaigns.ctas.'.$k)])->values()->all(),
            'stages' => collect(CampaignService::stages())->map(fn ($k) => ['key' => $k, 'label' => __('messages.campaigns.stages.'.$k)])->values()->all(),
            'curricula' => collect(CampaignService::curricula())->map(fn ($k) => ['key' => $k, 'label' => __('messages.campaigns.curricula.'.$k)])->values()->all(),
            'geography' => CampaignService::geography($orgId),
            'creative_templates' => collect(config('schoolfinder.campaigns.creative_templates', []))
                ->map(fn ($t, $key) => ['key' => $key] + $t)->values()->all(),
            'packages' => collect(CampaignService::packages())->map(fn ($p, $key) => [
                'key' => $key,
                'name' => __('messages.campaigns.packages.'.$key.'.name'),
                'tagline' => __('messages.campaigns.packages.'.$key.'.tagline'),
                'price_per_week' => $p['price'],
                'currency' => 'EGP',
                'capacity' => $p['capacity'],
                'placements' => $p['placements'],
                'management' => $p['management'],
                'inquiries' => $p['inquiries'],
                'leads' => $p['leads'],
            ])->values()->all(),
            'placements' => collect(config('schoolfinder.campaigns.placements', []))->map(fn ($k) => ['key' => $k, 'label' => __('messages.campaigns.placements.'.$k)])->values()->all(),
            'management_features' => collect(config('schoolfinder.campaigns.management_features', []))->map(fn ($list) => collect($list)->map(fn ($k) => ['key' => $k, 'label' => __('messages.campaigns.features.'.$k)])->values()->all())->all(),
            'max_days' => CampaignService::maxDays(),
            'landing_host' => config('schoolfinder.campaigns.landing_host'),
            'image' => config('schoolfinder.campaigns.image'),
        ];
    }

    /**
     * @return array<int, int>
     */
    private function validateOpportunityIds(Request $request): array
    {
        $data = $request->validate([
            'opportunity_ids' => ['required', 'array', 'min:1'],
            'opportunity_ids.*' => [
                'required',
                'integer',
                Rule::exists('opportunities', 'id')->where(
                    fn ($q) => $q->where('organization_id', $this->organizationId($request))
                ),
            ],
        ]);

        return $data['opportunity_ids'];
    }

    public function findCampaign(Request $request, int $id): AdsCampaign
    {
        $campaign = $this->orgScopedQuery($request, AdsCampaign::class)
            ->whereKey($id)
            ->first();

        // خارج نطاق الفروع = غير موجود (404) كحملة مؤسسة أخرى.
        if ($campaign !== null && ! app(\App\Services\Ads\CampaignOpsService::class)->canSee($request->user(), $campaign)) {
            $campaign = null;
        }

        if ($campaign === null) {
            throw ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => 'campaign', 'module' => 'M07']);
        }

        return $campaign;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Request $request, AdsCampaign $campaign): array
    {
        // نسخة من الطلب لا تعديل الطلب نفسه: merge يحقن مفتاحاً
        // في حزمة الإدخال، وتلويث طلب العميل أثرٌ جانبي لا داعي
        // له. missing_for_launch يُحسب هنا لا عند الطلب: العميل
        // يحتاج أن يعرف *لماذا* سيُرفض الإطلاق، لا أن يجرّب ويرد.
        $probe = clone $request;
        $probe->merge(['with_launch_requirements' => true]);

        return CampaignResource::make($campaign)->resolve($probe);
    }

    private function attributedLeads(Request $request, AdsCampaign $campaign): array
    {
        return OpportunityBriefResource::collection(
            $this->orgScopedQuery($request, Opportunity::class)
                ->where('campaign_id', $campaign->id)
                ->latest('id')
                ->limit(200)
                ->get()
        )->resolve($request);
    }

    private function unattributedLeads(Request $request): array
    {
        return OpportunityBriefResource::collection(
            $this->orgScopedQuery($request, Opportunity::class)
                ->whereNull('campaign_id')
                ->latest('id')
                ->limit(200)
                ->get()
        )->resolve($request);
    }

    /**
     * @return array<int, array{key: string, label: string, color: string}>
     */
    private function stages(): array
    {
        return collect(OpportunityService::stages())
            ->map(fn ($cfg, $key) => [
                'key' => $key,
                'label' => OpportunityService::stageLabel($key),
                'color' => $cfg['color'],
            ])
            ->values()
            ->all();
    }

    private function tabs(): array
    {
        return ['settings', 'performance'];
    }

    private function tab(Request $request): string
    {
        $tab = (string) $request->query('tab', 'settings');

        if (! in_array($tab, $this->tabs(), true)) {
            $this->failFilter('tab');
        }

        return $tab;
    }
}
