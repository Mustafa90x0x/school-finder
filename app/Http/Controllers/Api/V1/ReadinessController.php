<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\ApiEnvelope;
use App\Models\ReadinessPreflightRun;
use App\Services\Readiness\ReadinessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * جاهزية التشغيل (لوحة التصميم ص 79–81). كل المسارات تتبع m11.settings.manage:
 * الصفحة تكشف حالة إعدادات كل الموديولات (صلاحية مالك المؤسسة).
 */
class ReadinessController extends ApiController
{
    public function __construct(private readonly ReadinessService $readiness)
    {
    }

    /** GET /readiness — الخطوات الثلاث عشرة وملخصها. */
    public function index(Request $request): JsonResponse
    {
        $this->assertKey($request, 'm11.settings.manage', 'M11');

        $steps = $this->readiness->steps($request->user());
        $summary = $this->readiness->summary($steps);

        return ApiEnvelope::item([
            'steps' => $steps->values(),
            'summary' => [
                'required_total' => $summary['required_total'],
                'required_done' => $summary['required_done'],
                'followup' => $summary['followup'],
                'optional_total' => $summary['optional_total'],
                'optional_done' => $summary['optional_done'],
                'complete' => $summary['complete'],
            ],
        ]);
    }

    /** GET /readiness/map — عقد خريطة الاعتماديات. */
    public function map(Request $request): JsonResponse
    {
        $this->assertKey($request, 'm11.settings.manage', 'M11');

        return ApiEnvelope::collection($this->readiness->mapNodes($this->readiness->steps($request->user()))->values());
    }

    /** GET /readiness/preflight — آخر تشغيل (null إن لم يُشغَّل) وهل تغيّرت الإعدادات بعده. */
    public function latest(Request $request): JsonResponse
    {
        $this->assertKey($request, 'm11.settings.manage', 'M11');

        $run = $this->readiness->latestRun($request->user());

        return ApiEnvelope::item($run ? $this->present($run) : null, [
            'stale' => $run ? $this->readiness->isStale($request->user(), $run) : null,
        ]);
    }

    /** POST /readiness/preflight — تشغيل الفحص وحفظ نتيجته. */
    public function run(Request $request): JsonResponse
    {
        $this->assertKey($request, 'm11.settings.manage', 'M11');

        $run = $this->readiness->run($request->user());

        return ApiEnvelope::created($this->present($run->fresh(['runner', 'acknowledger'])), '/api/v1/readiness/preflight');
    }

    /** POST /readiness/preflight/{id}/acknowledge — إقرار التشغيل (بلا حاجب، آخر تشغيل، غير متقادم). */
    public function acknowledge(Request $request, int $id): JsonResponse
    {
        $this->assertKey($request, 'm11.settings.manage', 'M11');

        $run = ReadinessPreflightRun::find($id);
        $this->authorizeRecord($request, $run, 'M11', 'preflight_run');

        return ApiEnvelope::item($this->present($this->readiness->acknowledge($request->user(), $run)));
    }

    private function present(ReadinessPreflightRun $run): array
    {
        return [
            'id' => (int) $run->id,
            'ran_at' => $run->ran_at?->toIso8601String(),
            'run_by' => $run->run_by !== null ? (int) $run->run_by : null,
            'run_by_name' => $run->runner?->name,
            'blockers' => (int) $run->blockers,
            'warnings' => (int) $run->warnings,
            'passes' => (int) $run->passes,
            'scope' => collect($run->scope ?? [])->except('fingerprint')->all(),
            'findings' => $run->findings,
            'acknowledged_at' => $run->acknowledged_at?->toIso8601String(),
            'acknowledged_by' => $run->acknowledged_by !== null ? (int) $run->acknowledged_by : null,
        ];
    }
}
