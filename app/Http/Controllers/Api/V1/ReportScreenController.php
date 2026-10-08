<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Exceptions\ErrorCode;
use App\Http\Api\ApiEnvelope;
use App\Http\Controllers\ReportController as WebReportController;
use App\Models\SavedReport;
use App\Services\Reports\SavedReportService;
use App\Support\ReportScreen;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * M08 — شاشات لوحة التصميم والتقارير المحفوظة عبر /api/v1 (إضافة؛ /reports القائم بلا تغيير).
 *
 * - GET  /reports/screens/{screen}  نفس أرقام شاشة الويب بنطاق فروع المستخدم ومرشحاته.
 * - /reports/saved                   حفظ الإعداد لا النتائج؛ التعديل والحذف للمالك وحده.
 */
class ReportScreenController extends ApiController
{
    public function __construct(
        private readonly WebReportController $screens,
        private readonly SavedReportService $saved,
    ) {}

    public function show(Request $request, string $screen): JsonResponse
    {
        if (! in_array($screen, ReportScreen::SCREENS, true)) {
            throw ApiException::notFound();
        }

        $user = $request->user();
        $filters = ReportScreen::normalize($user, $screen, $request->query());
        $filter = ReportScreen::filter($user, $filters);

        return ApiEnvelope::item($this->present($this->screens->compute($user, $screen, $filter)), [
            'screen' => $screen,
            'screens' => ReportScreen::SCREENS,
            'filters' => $filters,
            'accepted_filters' => ReportScreen::DIMENSIONS[$screen],
            'periods' => ReportScreen::PERIODS,
            'team_scope' => $screen === 'team' ? (WebReportController::seesWholeTeam($user) ? 'all' : 'own') : null,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $segment = $request->query('segment', 'mine');

        if (! in_array($segment, ['mine', 'team', 'all'], true)) {
            throw ApiException::field(ErrorCode::INVALID_FILTER, 'segment');
        }

        $user = $request->user();
        $reports = $segment === 'all' ? $this->saved->visibleTo($user)->with('owner:id,name')->orderByDesc('updated_at')->get()
            : $this->saved->list($user, $segment);

        return ApiEnvelope::item($reports->map(fn (SavedReport $r) => $this->resource($request, $r))->values(), [
            'counts' => $this->saved->counts($user),
            'scheduling' => ['available' => false, 'reason' => 'no_mail_transport'],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'tab' => ['required', 'string', Rule::in(ReportScreen::SCREENS)],
            'visibility' => ['sometimes', Rule::in(SavedReport::VISIBILITIES)],
            'filters' => ['sometimes', 'array'],
        ]);

        $report = $this->saved->create($request->user(), $data['name'], $data['tab'],
            (array) ($data['filters'] ?? []), $data['visibility'] ?? 'private');

        return ApiEnvelope::created($this->resource($request, $report->load('owner:id,name')));
    }

    /** يفتح التقرير: يعيد الإعداد مع النتائج محسوبة الآن بصلاحيات من يفتح. */
    public function showSaved(Request $request, int $id): JsonResponse
    {
        $report = $this->find($request, $id);
        $user = $request->user();
        $filters = $this->saved->open($user, $report);
        $data = $this->screens->compute($user, $report->tab, ReportScreen::filter($user, $filters));

        return ApiEnvelope::item($this->resource($request, $report->fresh()->load('owner:id,name')) + [
            'results' => $this->present($data),
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $report = $this->find($request, $id);
        $this->assertOwner($request, $report);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'visibility' => ['sometimes', 'required', Rule::in(SavedReport::VISIBILITIES)],
        ]);

        $report = $this->saved->update($request->user(), $report, $data);

        return ApiEnvelope::item($this->resource($request, $report->load('owner:id,name')));
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $report = $this->find($request, $id);
        $this->assertOwner($request, $report);
        $this->saved->delete($request->user(), $report);

        return ApiEnvelope::item(['id' => $id], ['deleted' => true]);
    }

    private function find(Request $request, int $id): SavedReport
    {
        return $this->saved->find($request->user(), $id) ?? throw ApiException::notFound();
    }

    private function assertOwner(Request $request, SavedReport $report): void
    {
        if ((int) $report->user_id !== (int) $request->user()->id) {
            throw ApiException::forbidden(ErrorCode::FORBIDDEN, ['reason' => 'owner_only']);
        }
    }

    /** @return array<string, mixed> */
    private function resource(Request $request, SavedReport $r): array
    {
        $user = $request->user();
        $filters = $this->saved->restore($r);

        return [
            'id' => $r->id,
            'name' => $r->name,
            'tab' => $r->tab,
            'filters' => $filters,
            'scope_label' => ReportScreen::describe($user, $filters),
            'visibility' => $r->visibility,
            'owner' => $r->owner ? ['id' => $r->owner->id, 'name' => $r->owner->name] : null,
            'is_owner' => (int) $r->user_id === (int) $user->id,
            'last_run_at' => $r->last_run_at?->toIso8601String(),
            'schedule' => null,
            'created_at' => $r->created_at?->toIso8601String(),
            'updated_at' => $r->updated_at?->toIso8601String(),
        ];
    }

    /** يُسقط روابط الويب الداخلية من بيانات الشاشة. */
    private function present(array $data): array
    {
        if (isset($data['stalls'])) {
            $data['stalls'] = array_map(fn ($s) => [
                'key' => $s['key'],
                'count' => $s['count'],
                'detail' => $s['detail'][0],
                'detail_values' => $s['detail'][1] ?? [],
                'module' => $s['link'][2],
            ], $data['stalls']);
        }

        return $data;
    }
}
