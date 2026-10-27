<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\ApiEnvelope;
use App\Http\Resources\VisitResource;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\Visit;
use App\Services\SubscriptionLimitWarning;
use App\Services\VisitService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * M03 — الزيارات والمواعيد.
 *
 * الزيارات اختيارية في رحلة العميل («المسار يكتمل جزئياً من التوفر
 * دونها»)، لذلك لا يفترض وجود زيارة لأي فرصة ولا تُشتق منها حالة
 * طلب. لذلك هذا الموديول أصغر من M04 عمداً.
 *
 * حالات الزيارة نهائية: «أُكملت» و«أُلغيت» لا تعودان. إكمال الزيارة
 * يرفع مرحلة الفرصة إلى «زيارة» في service نفسه — لا يُكرَّر هنا.
 */
class VisitController extends ApiController
{
    private const TABS = ['today', 'tomorrow', 'day_after', 'upcoming', 'past', 'cancelled'];

    public function __construct(
        private readonly VisitService $visits,
        private readonly SubscriptionLimitWarning $limits,
    ) {}

    /**
     * GET /visits
     *
     * العدّادات تُحسب على النطاق الكامل قبل الفلاتر، تماماً كما في
     * M02: ترقيم التبويب لا يجوز أن يهبط بمجرد كتابة حرف بحث.
     */
    public function index(Request $request): JsonResponse
    {
        $tab = $this->filterIn($request, 'tab', self::TABS) ?? 'today';
        $branchId = $this->filterId($request, 'branch_id', $this->scopedBranchIds($request));

        $base = $this->scopedQuery($request, Visit::class);
        $counts = $this->counts($base);

        $visits = $this->applySort(
            $request,
            $this->applyTab($this->applyFilters($base, $request), $tab, $branchId),
            ['scheduled_at', 'created_at', 'status'],
            'scheduled_at',
            // صاعداً: أول زيارة قادمة أهم من آخر زيارة أُنشئت.
            'asc',
        );

        $paginator = $this->paginateQuery(
            $request,
            $visits->with(['opportunity.branch', 'branch', 'responsible']),
        );

        return ApiEnvelope::paginated(
            $paginator,
            VisitResource::collection($paginator),
            ['tab' => $tab, 'counts' => $counts],
        );
    }

    /**
     * POST /visits
     */
    public function store(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M03');

        $data = $request->validate([
            'opportunity_id' => ['required', 'integer'],
            'scheduled_at' => ['required', 'date'],
            'type' => ['nullable', Rule::in(VisitService::types())],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:480'],
            'location' => ['nullable', 'string', 'max:120'],
            'responsible_id' => ['nullable', 'integer', $this->orgUserRule($request)],
            'notes' => ['nullable', 'string'],
        ]);

        // الفرصة يجب أن تكون في النطاق قبل استدعاء الخدمة: الخدمة
        // نفسها تفحص المؤسسة فقط، فلا تفحص فرعها.
        $opportunity = Opportunity::find((int) $data['opportunity_id']);
        $this->authorizeRecord($request, $opportunity, 'M02', 'opportunity');

        $visit = $this->visits->create($request->user(), $data);

        return ApiEnvelope::created(
            VisitResource::make($visit->load(['opportunity', 'branch', 'responsible'])),
            meta: $this->limits->metaFor($request->user(), 'visits'),
        );
    }

    /**
     * GET /visits/{id}
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $visit = $this->findVisit($request, $id);

        $visit->load(['opportunity.branch', 'branch', 'responsible']);

        return ApiEnvelope::item(
            VisitResource::make($visit)->resolve($request),
            ['can_confirm' => $visit->status === 'scheduled' && $visit->confirmed_at === null,
                'can_complete' => ! VisitService::statusIsTerminal((string) $visit->status),
                'can_cancel' => ! VisitService::statusIsTerminal((string) $visit->status)],
        );
    }

    /**
     * PATCH /visits/{id}/complete
     *
     * الإكمال بنتيجة (حضر/لم يحضر). النتيجة مطلوبة لا اختيارية:
     * «اكتملت بلا نتيجة» لا معنى له في سجل الزيارة.
     */
    public function complete(Request $request, int $id): JsonResponse
    {
        $visit = $this->findVisit($request, $id);
        $this->assertLevel($request, 'M03');

        $data = $request->validate([
            'result' => ['required', Rule::in(VisitService::validResults())],
            'notes' => ['nullable', 'string'],
        ]);

        $visit = $this->visits->complete($request->user(), $visit, $data);

        return ApiEnvelope::item(
            VisitResource::make($visit->load(['opportunity', 'branch', 'responsible'])),
        );
    }

    /**
     * PATCH /visits/{id}/confirm
     *
     * تأكيد موعد محجوز (حالة العرض «مؤكدة»). بلا جسم: التأكيد حدث
     * واحد لا يتكرر، ويرفض على موعد مكتمل أو ملغى أو مؤكد سلفاً (409).
     */
    public function confirm(Request $request, int $id): JsonResponse
    {
        $visit = $this->findVisit($request, $id);
        $this->assertLevel($request, 'M03');

        $visit = $this->visits->confirm($request->user(), $visit);

        return ApiEnvelope::item(
            VisitResource::make($visit->load(['opportunity', 'branch', 'responsible'])),
        );
    }

    /**
     * PATCH /visits/{id}/cancel
     */
    public function cancel(Request $request, int $id): JsonResponse
    {
        $visit = $this->findVisit($request, $id);
        $this->assertLevel($request, 'M03');

        $data = $request->validate([
            'cancel_reason' => ['nullable', 'string', 'max:200'],
        ]);

        $visit = $this->visits->cancel($request->user(), $visit, $data);

        return ApiEnvelope::item(
            VisitResource::make($visit->load(['opportunity', 'branch', 'responsible'])),
        );
    }

    /**
     * GET /visits/filters
     */
    public function filters(Request $request): JsonResponse
    {
        return ApiEnvelope::item([
            'reference' => $this->scopeReference($request),
            'tabs' => collect(self::TABS)->map(fn (string $key) => [
                'key' => $key,
                'label' => __('messages.visits.tabs.'.$key),
            ])->values()->all(),
            'statuses' => collect(VisitService::statuses())
                ->map(fn (array $meta, string $key) => [
                    'key' => $key,
                    'label' => VisitService::statusLabel($key),
                    'color' => $meta['color'] ?? 'gray',
                    'is_terminal' => (bool) ($meta['terminal'] ?? false),
                ])->values()->all(),
            'types' => collect(VisitService::types())
                ->map(fn (string $key) => ['key' => $key, 'label' => __('messages.visits.types.'.$key)])->values()->all(),
            'display_statuses' => collect(VisitService::displayStatuses())
                ->map(fn (string $key) => ['key' => $key, 'label' => __('messages.visits.display.'.$key), 'color' => config('schoolfinder.visit.display_statuses.'.$key, 'gray')])->values()->all(),
            'results' => collect(VisitService::validResults())
                ->map(fn (string $key) => [
                    'key' => $key,
                    'label' => VisitService::resultLabel($key),
                ])->values()->all(),
            'responsibles' => User::where('organization_id', $this->organizationId($request))
                ->where('is_active', true)->orderBy('name')->get(['id', 'name', 'is_active']),
        ]);
    }

    /* ------------------------------------------------------------------ */

    /** @return array<string, int> */
    private function counts(Builder $base): array
    {
        return [
            'today' => (clone $base)->where('status', 'scheduled')
                ->whereBetween('scheduled_at', [now()->startOfDay(), now()->endOfDay()])->count(),
            'upcoming' => (clone $base)->where('status', 'scheduled')
                ->where('scheduled_at', '>', now()->endOfDay())->count(),
            'past' => (clone $base)->where('status', 'completed')->count(),
            'cancelled' => (clone $base)->where('status', 'cancelled')->count(),
            // تطبيق الهاتف (مضاف): عروض يومية «غدًا» و«بعد غد» — مواعيد قائمة لذلك اليوم وحده.
            'tomorrow' => self::onDay(clone $base, 1)->count(),
            'day_after' => self::onDay(clone $base, 2)->count(),
        ];
    }

    private function applyTab(Builder $query, string $tab, ?int $branchId): Builder
    {
        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        return match ($tab) {
            'today' => $query->where('status', 'scheduled')
                ->whereBetween('scheduled_at', [now()->startOfDay(), now()->endOfDay()]),
            'upcoming' => $query->where('status', 'scheduled')
                ->where('scheduled_at', '>', now()->endOfDay()),
            'past' => $query->where('status', 'completed'),
            'cancelled' => $query->where('status', 'cancelled'),
            'tomorrow' => self::onDay($query, 1),
            'day_after' => self::onDay($query, 2),
            default => $query,
        };
    }

    /** مواعيد غير ملغاة في اليوم الذي يلي اليوم بـ $offset يوم. */
    private static function onDay(Builder $query, int $offset): Builder
    {
        $day = now()->addDays($offset);

        return $query->where('status', '!=', 'cancelled')
            ->whereBetween('scheduled_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()]);
    }

    /**
     * البحث على اسم/هاتف العميل عبر العلاقة — لا نصّي على visits
     * (الزيارة لا تحمل اسم العميل أصلاً).
     */
    private function applyFilters(Builder $query, Request $request): Builder
    {
        $term = trim((string) $request->query('search', ''));

        if ($term === '') {
            return $query;
        }

        return $query->whereHas('opportunity', fn (Builder $q) => $q
            ->where(function (Builder $inner) use ($term) {
                $inner->where('first_name', 'like', '%'.$term.'%')
                    ->orWhere('last_name', 'like', '%'.$term.'%')
                    ->orWhere('phone', 'like', '%'.$term.'%');
            }));
    }

    /**
     * لا route-model binding: الربط النمطي يبحث بالسجل ثم نترك فحص
     * النطاق منفصلاً. هنا ندمج الاثنتين حتى لا يسبق أحدهما الآخر.
     */
    private function findVisit(Request $request, int $id): Visit
    {
        $visit = Visit::find($id);

        $this->authorizeRecord($request, $visit, 'M03', 'visit');

        return $visit;
    }
}
