<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Exceptions\ErrorCode;
use App\Http\Api\ApiEnvelope;
use App\Http\Resources\ApplicationResource;
use App\Http\Resources\AuditLogResource;
use App\Http\Resources\CapacityResource;
use App\Http\Resources\FeeResource;
use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Capacity;
use App\Models\Fee;
use App\Services\AuditLogService;
use App\Services\SeatService;
use App\Services\SubscriptionLimitWarning;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * M05 — المقاعد والرسوم.
 *
 * المعادلة المعتمدة (S10) هي المرجع الوحيد للمتاح:
 *
 *     available = approved − enrolled − active_holds
 *
 * كل رقم هنا يأتي من SeatService. ReportService::capacity() يحسب
 * المعادلة بطريقة أخرى (بلا تصفية status ولا decision_type ولا
 * year) فتعارض معه — انظر D4 في API_AUDIT. لذلك M08 يبقى تبعياً
 * لـ M05، وهذا المتحكم لا يعيد حساب شيء بنفسه.
 *
 * انحراف مقصود عن الويب: تسجيل الطلب هنا
 * `POST /seats/applications/{id}/register` لا `POST
 * /seats/register/{application}` — المسار الأخير فعل داخل مسار
 * (RPC)، وهذا مذكور كملاحظة P1.9 في التدقيق.
 */
class SeatController extends ApiController
{
    private const TABS = ['capacity', 'fees', 'ledger'];

    public function __construct(
        private readonly SeatService $seats,
        private readonly AuditLogService $audit,
        private readonly SubscriptionLimitWarning $limits,
    ) {}

    /**
     * GET /seats
     */
    public function index(Request $request): JsonResponse
    {
        $tab = $this->filterIn($request, 'tab', self::TABS) ?? 'capacity';

        return match ($tab) {
            'fees' => $this->feesTab($request),
            'ledger' => $this->ledgerTab($request),
            default => $this->capacityTab($request),
        };
    }

    /**
     * POST /seats/capacities
     *
     * السعة فريدة على (فرع، سنة، صف). الخيار هنا 409 صريح عند
     * التكرار بدل الصمت: التحديث التلقائي لـ upsert يوهم العميل
     * بأنه أنشأ سعة بينما هو عدّل سعة قائمة — رقمان مختلفان
     * بالسلوك نفسه.
     */
    public function storeCapacity(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M05');

        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'academic_year_id' => ['required', 'integer'],
            'grade' => ['required', 'string', 'max:80'],
            'approved' => ['required', 'integer', 'min:0'],
        ]);

        $this->assertBranchInScope($request, (int) $data['branch_id']);
        $this->assertAcademicYear($request, (int) $data['academic_year_id']);

        $duplicate = Capacity::query()
            ->where('branch_id', (int) $data['branch_id'])
            ->where('academic_year_id', (int) $data['academic_year_id'])
            ->where('grade', $data['grade'])
            ->exists();

        if ($duplicate) {
            // شكل errors قائمة مدخلات لا خريطة مفتاح=>رسائل: العميل
            // يقرأ errors[].code، والخريطة تجعله null فيصير التعارض
            // غير قابل للقراءة آلياً.
            throw new ApiException(
                ErrorCode::DUPLICATE,
                409,
                [[
                    'code' => ErrorCode::DUPLICATE,
                    'field' => 'grade',
                    'messages' => [__('messages.seats.capacity_exists')],
                ]],
                ['resource' => 'capacity', 'module' => 'M05'],
            );
        }

        $capacity = Capacity::create([
            'organization_id' => $this->organizationId($request),
            ...$data,
        ]);

        $this->audit->log(
            'capacity.created',
            'M05',
            $capacity->getMorphClass(),
            $capacity->id,
            null,
            ['grade' => $capacity->grade, 'approved' => $capacity->approved],
            $request->user()->id,
            $request->user()->organization_id,
        );

        return ApiEnvelope::created(
            CapacityResource::make($capacity->load(['branch', 'academicYear'])),
        );
    }

    /**
     * PATCH /seats/capacities/{id}
     *
     * خفض السعة تحت الاشتغال (مسجّلون + حجوزات فعّالة) يمنع —
     * إلا باستثناء موثّق يُسجَّل في التدقيق. التحقق في الخدمة.
     */
    public function updateCapacity(Request $request, int $id): JsonResponse
    {
        $capacity = $this->findCapacity($request, $id);
        $this->assertLevel($request, 'M05');

        $data = $request->validate([
            'approved' => ['required', 'integer', 'min:0'],
            'exception_note' => ['nullable', 'string', 'max:500'],
        ]);

        $capacity = $this->seats->updateCapacity(
            $request->user(),
            $capacity,
            (int) $data['approved'],
            $data['exception_note'] ?? null,
        );

        return ApiEnvelope::item(
            CapacityResource::make($capacity->load(['branch', 'academicYear'])),
        );
    }

    /**
     * POST /seats/fees
     */
    public function storeFee(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M05');

        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'academic_year_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(array_keys(SeatService::feeKinds()))],
            'grade' => ['nullable', 'string', 'max:80'],
            'amount' => ['required', 'numeric', 'min:0', 'max:999999'],
            'notes' => ['nullable', 'string'],
        ]);

        $this->assertBranchInScope($request, (int) $data['branch_id']);
        $this->assertAcademicYear($request, (int) $data['academic_year_id']);

        $fee = $this->seats->createFee($request->user(), $data);

        return ApiEnvelope::created(
            FeeResource::make($fee->load(['branch', 'academicYear'])),
        );
    }

    /**
     * POST /seats/applications/{id}/register
     *
     * التسجيل الفعلي: يمرّ بقواعد M04 (قرار أولاً) ثم يصكّ رقم
     * تسجيل. المقعد يُستهلك مرة واحدة — التحوّل إلى «مسجّل» يُخرج
     * الطلب من عدّاد الحجوزات بحكم الحالة، فلا يُخصم مرتين.
     */
    public function register(Request $request, int $id): JsonResponse
    {
        $application = Application::find($id);

        $this->authorizeRecord($request, $application, 'M05', 'application');
        $this->assertLevel($request, 'M05');

        $data = $request->validate([
            'registration_number' => ['nullable', 'string', 'max:40'],
        ]);

        $application = $this->seats->register(
            $request->user(),
            $application,
            $data['registration_number'] ?? null,
        );

        return ApiEnvelope::item(
            ApplicationResource::make(
                $application->load(['branch', 'academicYear', 'decisionMaker']),
            ),
            meta: $this->limits->metaFor($request->user(), 'seats'),
        );
    }

    /**
     * GET /seats/filters
     */
    public function filters(Request $request): JsonResponse
    {
        $orgId = $this->organizationId($request);

        return ApiEnvelope::item([
            'reference' => $this->scopeReference($request),
            'tabs' => collect(self::TABS)->map(fn (string $key) => [
                'key' => $key,
                'label' => __('messages.seats.tabs.'.$key),
            ])->values()->all(),
            'fee_kinds' => collect(SeatService::feeKinds())
                ->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])
                ->values()->all(),
            'grades' => Capacity::where('organization_id', $orgId)
                ->distinct()->orderBy('grade')->pluck('grade')->filter()->all(),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* التبويبات */
    /* ------------------------------------------------------------------ */

    /**
     * سطر السعة مع الأرقام المحسوبة من الخدمة.
     *
     * ملاحظة: `available` قد يكون سالباً (تعارض) ولا يُقصّ إلى
     * صفر — الصفر يعني «مكتمل» والسالب يعني «متجاوز للاشتغال»،
     * وخلطهما يخفي تعارضاً يحتاج معالجة.
     */
    private function capacityTab(Request $request): JsonResponse
    {
        $branchId = $this->filterId($request, 'branch_id', $this->scopedBranchIds($request));
        $yearId = $this->filterId($request, 'academic_year_id', $this->yearIds($request));

        $query = $this->applyCapacityFilters(
            $this->scopedQuery($request, Capacity::class),
            $branchId,
            $yearId,
        )->with(['branch', 'academicYear']);

        // totals على كامل النطاق المفلتر لا على الصفحة: المجموع الذي
        // يتبع الصفحة يجعل الرقم يقفز مع كل ترقيم، والعميل يعامله
        // كإجمالي المؤسسة.
        $totals = $this->capacityTotals(clone $query);

        $paginator = $this->paginateQuery(
            $request,
            $this->applySort(
                $request,
                $query,
                ['academic_year_id', 'branch_id', 'grade', 'approved'],
                'grade',
                'asc',
            ),
        );

        return ApiEnvelope::paginated(
            $paginator,
            CapacityResource::collection($paginator),
            [
                'tab' => 'capacity',
                'totals' => $totals,
                'equation' => 'available = approved - registered - holds',
                'authority' => 'App\\Services\\SeatService',
            ],
        );
    }

    /**
     * مجاميع لوحة السعة — كل رقم من دوال SeatService نفسها.
     *
     * @return array<string, int>
     */
    private function capacityTotals(Builder $query): array
    {
        $capacities = $query->get();

        return [
            'rows' => $capacities->count(),
            'approved' => (int) $capacities->sum(fn (Capacity $c) => $c->approved),
            'registered' => $capacities->sum(fn (Capacity $c) => SeatService::registeredFor($c)),
            'holds' => $capacities->sum(fn (Capacity $c) => SeatService::activeHoldsFor($c)),
            'committed' => $capacities->sum(fn (Capacity $c) => SeatService::committedFor($c)),
            'available' => $capacities->sum(fn (Capacity $c) => SeatService::availableFor($c)),
            'overcommitted_rows' => $capacities
                ->filter(fn (Capacity $c) => SeatService::availableFor($c) < 0)->count(),
        ];
    }

    private function feesTab(Request $request): JsonResponse
    {
        $branchId = $this->filterId($request, 'branch_id', $this->scopedBranchIds($request));
        $yearId = $this->filterId($request, 'academic_year_id', $this->yearIds($request));
        $active = $this->filterIn($request, 'active', ['1', '0']);

        $query = $this->scopedQuery($request, Fee::class);

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        if ($yearId !== null) {
            $query->where('academic_year_id', $yearId);
        }

        if ($active !== null) {
            $query->where('active', $active === '1');
        }

        $paginator = $this->paginateQuery(
            $request,
            $this->applySearch($request, $query, ['name', 'grade'])
                ->with(['branch', 'academicYear'])
                ->orderByDesc('active')
                ->orderBy('grade')
                ->orderBy('amount'),
        );

        return ApiEnvelope::paginated(
            $paginator,
            FeeResource::collection($paginator),
            ['tab' => 'fees'],
        );
    }

    /**
     * سجل الموديول = تدقيق M05.
     *
     * audit_logs لا تحمل branch_id، فالنطاق هنا مؤسسة فقط لا فرع.
     * مصمَّم كسجل تدقيق لا كقائمة مقاعد: مصدر الحقيقة للسعة هو
     * تبويب capacity لا هذا.
     */
    private function ledgerTab(Request $request): JsonResponse
    {
        $paginator = $this->paginateQuery(
            $request,
            AuditLog::query()
                ->where('organization_id', $this->organizationId($request))
                ->where('module', 'M05')
                ->with('user')
                ->orderByDesc('id'),
        );

        return ApiEnvelope::paginated(
            $paginator,
            AuditLogResource::collection($paginator),
            ['tab' => 'ledger', 'scope' => 'organization'],
        );
    }

    /* ------------------------------------------------------------------ */

    private function applyCapacityFilters(Builder $query, ?int $branchId, ?int $yearId): Builder
    {
        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        if ($yearId !== null) {
            $query->where('academic_year_id', $yearId);
        }

        return $query;
    }

    /** @return array<int, int> */
    private function yearIds(Request $request): array
    {
        return AcademicYear::where('organization_id', $this->organizationId($request))
            ->pluck('id')->map('intval')->all();
    }

    private function findCapacity(Request $request, int $id): Capacity
    {
        $capacity = Capacity::find($id);

        $this->authorizeRecord($request, $capacity, 'M05', 'capacity');

        return $capacity;
    }
}
