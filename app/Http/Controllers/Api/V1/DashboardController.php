<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\ApiEnvelope;
use App\Http\Resources\ApplicationBriefResource;
use App\Http\Resources\VisitBriefResource;
use App\Models\Application;
use App\Models\Opportunity;
use App\Models\Visit;
use App\Services\ApplicationService;
use App\Services\PermissionScopeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * M01 — لوحة المعلومات.
 *
 * لوحة الويب في هذا المشروع هي هيكل عرض فارغ: بطاقات قيمها "—"
 * بلا استعلامات خلفها. لذلك تُبنى أرقام الـ API هنا من الجداول
 * مباشرة، مطبَّقةً على نطاق فروع المستخدم كسائر الموديولات.
 */
class DashboardController extends ApiController
{
    /**
     * GET /dashboard
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $orgId = $user->organization_id;

        return ApiEnvelope::item([
            'kpis' => $this->kpis($user, $orgId),

            'today_visits' => $this->todayVisits($user, $orgId),
            'upcoming_visits' => $this->upcomingVisits($user, $orgId),
            'recent_applications' => $this->recentApplications($user, $orgId),
            'recent_leads' => $this->recentLeads($user, $orgId),

            // أقسام الرئيسية (تصميم M01 S01) بالمعادلات نفسها التي تعرضها لوحة الويب.
            'overview' => $this->overview($request),
        ]);
    }

    /**
     * GET /dashboard/overview
     *
     * «العمل المطلوب اليوم» · ملخص الفرص ومصادرها خلال الفترة · زيارات اليوم ·
     * التقديم والقبول والمقاعد للعام المختار · الحملات الجارية.
     * ?academic_year_id= (افتراضه العام الحالي) و ?days= (7 · 30 · 90).
     */
    public function overview(Request $request): JsonResponse|array
    {
        $user = $request->user();
        $years = \App\Models\AcademicYear::where('organization_id', $user->organization_id);
        $year = ($yearId = $request->query('academic_year_id'))
            ? (clone $years)->whereKey((int) $yearId)->first()
            : (clone $years)->where('is_current', true)->first() ?? (clone $years)->orderByDesc('sort')->first();
        $days = in_array((int) $request->query('days', 30), [7, 30, 90], true) ? (int) $request->query('days', 30) : 30;

        $data = app(\App\Services\DashboardService::class)->build($user, $year, $days);
        $data['academic_year'] = $year ? ['id' => (int) $year->id, 'name' => $year->name] : null;
        $data['generated_at'] = $data['generated_at']->toIso8601String();
        $data['visits'] = $data['visits']->map(fn ($v) => VisitBriefResource::make($v)->resolve($request))->all();

        return $request->route()?->getName() === 'api.v1.dashboard.overview' ? ApiEnvelope::item($data) : $data;
    }

    /**
     * GET /dashboard/kpis
     *
     * الأرقام وحدها: عميل يحدّث بطاقاته دورياً بلا إعادة تحميل
     * القوائم كاملة.
     */
    public function kpisOnly(Request $request): JsonResponse
    {
        $user = $request->user();

        return ApiEnvelope::item($this->kpis($user, $user->organization_id));
    }

    /* ------------------------------------------------------------------ */

    /** @return array<string, mixed> */
    private function kpis($user, ?int $orgId): array
    {
        $leads = $this->scoped(Opportunity::query(), $user);
        $visits = $this->scoped(Visit::query(), $user);
        $applications = $this->scoped(Application::query(), $user);

        $byStage = $leads
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $byVisitStatus = $visits
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $byApplicationStatus = $applications
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        return [
            'leads' => [
                'total' => array_sum($byStage),
                'by_stage' => $this->withLabels(
                    $byStage,
                    \App\Services\OpportunityService::stages(),
                    \App\Services\OpportunityService::stageLabel(...),
                ),
            ],

            'visits' => [
                'total' => array_sum($byVisitStatus),
                'today' => (clone $visits)->whereDate('scheduled_at', Carbon::today())->count(),
                'by_status' => $this->withLabels(
                    $byVisitStatus,
                    \App\Services\VisitService::statuses(),
                    \App\Services\VisitService::statusLabel(...),
                ),
            ],

            'applications' => [
                'total' => array_sum($byApplicationStatus),
                'by_status' => $this->withLabels(
                    $byApplicationStatus,
                    ApplicationService::statuses(),
                    ApplicationService::statusLabel(...),
                ),
            ],

            'enrolled' => (clone $applications)->whereNotNull('registration_number')->count(),

            // طلبات تحتاج إجراء: توصيات متراكمة هو سبب وجود
            // «قائمة مهامي» أصلاً، وإلا أين تذهب هذه الأرقام.
            'needs_action' => [
                // مرحلة طرفية تعني أن المتابعة انتهت، فلا تُحسب
                // «بلا موعد متابعة».
                'leads_without_next_follow_up' => (clone $leads)
                    ->whereNull('next_follow_up_at')
                    ->get(['status'])
                    ->reject(fn ($o) => \App\Services\OpportunityService::stageIsTerminal((string) $o->status))
                    ->count(),

                'overdue_visits' => (clone $visits)
                    ->where('status', 'scheduled')
                    ->where('scheduled_at', '<', Carbon::now())
                    ->count(),

                'applications_waiting_documents' => (clone $applications)
                    ->where('status', 'documents')
                    ->count(),

                'holds_expiring' => (clone $applications)
                    ->whereNotNull('seat_hold_until')
                    ->whereBetween('seat_hold_until', [Carbon::now(), Carbon::now()->addDays(3)])
                    ->count(),
            ],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function todayVisits($user, ?int $orgId): array
    {
        return $this->scoped(Visit::query()->with(['branch', 'opportunity', 'responsible']), $user)
            ->whereDate('scheduled_at', Carbon::today())
            ->orderBy('scheduled_at')
            ->limit(10)
            ->get()
            ->map(fn ($v) => VisitBriefResource::make($v)->resolve(request()))
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function upcomingVisits($user, ?int $orgId): array
    {
        return $this->scoped(Visit::query()->with(['branch', 'opportunity', 'responsible']), $user)
            ->where('scheduled_at', '>', Carbon::now())
            ->orderBy('scheduled_at')
            ->limit(10)
            ->get()
            ->map(fn ($v) => VisitBriefResource::make($v)->resolve(request()))
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function recentApplications($user, ?int $orgId): array
    {
        return $this->scoped(Application::query()->with(['branch', 'academicYear']), $user)
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn ($a) => ApplicationBriefResource::make($a)->resolve(request()))
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function recentLeads($user, ?int $orgId): array
    {
        return $this->scoped(Opportunity::query()->with(['branch', 'assignee', 'campaign']), $user)
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn ($o) => \App\Http\Resources\OpportunityBriefResource::make($o)->resolve(request()))
            ->all();
    }

    /**
     * تطبيق نطاق المؤسسة والفروع على استعلام.
     *
     * الأنماط الثلاثة (مؤسسة/فرع) تمر عبر نفس البوابة، فلا يحدث
     * أن يُنسى شرط في متحكم واحد.
     */
    private function scoped(Builder $query, $user): Builder
    {
        $query->where('organization_id', $user->organization_id);

        if (PermissionScopeService::coversAllBranches($user, $user->organization_id)) {
            return $query;
        }

        $branches = PermissionScopeService::branchScope($user, $user->organization_id);

        return $branches
            ? $query->whereIn('branch_id', $branches)
            : $query->whereRaw('1 = 0');
    }

    /**
     * إضافة التسمية والترتيب إلى خريطة العدّادات.
     *
     * المفاتيح غير المعروفة (حالة جديدة أُضيفت بلا تحديث التسمية)
     * تبقى ظاهرة بالرمز لا تسقط، حتى لا يختفي عدّاد عن العميل.
     *
     * @return array<int, array<string, mixed>>
     */
    private function withLabels(array $counts, array $definitions, callable $labeler): array
    {
        $known = [];
        $out = [];

        foreach ($definitions as $key => $definition) {
            if (isset($counts[$key])) {
                $known[$key] = true;

                $out[] = [
                    'key' => $key,
                    'label' => $labeler((string) $key),
                    'total' => (int) $counts[$key],
                ];
            }
        }

        foreach ($counts as $key => $total) {
            if (! isset($known[$key])) {
                $out[] = [
                    'key' => $key,
                    'label' => $labeler((string) $key),
                    'total' => (int) $total,
                ];
            }
        }

        return $out;
    }
}
