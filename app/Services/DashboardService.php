<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\Inquiry;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\Visit;
use App\Support\ReportFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * M01 — الرئيسية (تصميم S01): «العمل المطلوب اليوم»، ملخص الفرص ومصادرها خلال الفترة،
 * زيارات اليوم، التقديم والقبول والمقاعد للعام المختار، والحملات الجارية.
 *
 * كل الأرقام تُقرأ لحظة العرض من الموديول المالك وبنطاق فروع المستخدم،
 * ولا تُخزَّن. لا يوجد كيان «مهمة» مستقل: المهام هي مواعيد المتابعة على الفرص.
 */
class DashboardService
{
    public function __construct(private ReportService $reports)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(User $user, ?AcademicYear $year, int $days = 30): array
    {
        $orgId = (int) $user->organization_id;
        $branchIds = PermissionScopeService::coversAllBranches($user, $orgId)
            ? null
            : (PermissionScopeService::branchScope($user, $orgId) ?? []);
        $from = now()->subDays($days)->startOfDay();

        return [
            'days' => $days,
            'generated_at' => now(),
            'work' => $this->work($orgId, $branchIds),
            'pipeline' => $this->pipeline($orgId, $branchIds, $from),
            'sources' => $this->sources($orgId, $branchIds, $from),
            'visits' => $this->todayVisits($orgId, $branchIds),
            'applications' => $this->applications($orgId, $branchIds, $year?->id),
            'seats' => $this->seats($orgId, $branchIds, $year?->id),
            'campaigns' => $this->campaigns($orgId, $branchIds, $from),
            // m01m02 — بطاقة «جودة التشغيل» (لوحة التصميم ص 1) وحالة «لا توجد بيانات لهذا العام بعد».
            'quality' => $this->quality($orgId, $branchIds, $from),
            'has_data' => $this->hasData($orgId, $branchIds, $year?->id),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* العمل المطلوب اليوم                                                   */
    /* ------------------------------------------------------------------ */

    /**
     * @return array<string, array{count: int, hint: string|null}>
     */
    private function work(int $orgId, ?array $branchIds): array
    {
        $terminal = OpportunityService::terminalStages();
        $open = fn () => $this->scope(Opportunity::query(), $orgId, $branchIds, 'branch_id')->whereNotIn('status', $terminal);

        $unassigned = $open()->where('outcome', 'open')->whereNull('assigned_to');
        $oldestUnassigned = (clone $unassigned)->min('created_at');

        // استفسار وارد لم يُردّ عليه: لا يوجد استفسار صادر يشير إليه كأصل.
        $awaiting = $this->scope(Inquiry::query(), $orgId, $branchIds, null)
            ->where('direction', 'in')
            ->whereDoesntHave('replies')
            ->whereHas('opportunity', fn (Builder $q) => $q->whereNotIn('status', $terminal)
                ->when($branchIds !== null, fn ($q) => $branchIds ? $q->whereIn('branch_id', $branchIds) : $q->whereRaw('1 = 0')));
        $oldestAwaiting = (clone $awaiting)->min('created_at');

        // m01m02: «مهام متأخرة» تُقرأ من المهام الحقيقية (C-4) لا من حقل التوافق next_follow_up_at —
        // مهمة نشطة فات استحقاقها على فرصة مفتوحة، ومسؤولها مسؤول فرصتها.
        $overdue = $this->overdueTasks($orgId, $branchIds);
        $overdueMembers = (clone $overdue)->whereNotNull('opportunity_tasks.assigned_to')->distinct()->count('opportunity_tasks.assigned_to');

        $review = $this->scope(Application::query(), $orgId, $branchIds, 'branch_id')
            ->whereIn('status', ['submitted', 'docs_review', 'evaluation', 'interview']);
        $withNewDocs = (clone $review)->whereHas('documents', fn (Builder $q) => $q->where('status', 'submitted'))->count();

        /*
         * تطبيق الهاتف (مضاف؛ count/hint كما هما): أرقام منظّمة بدل نصّ التلميح وحده —
         * محادثات الاستفسار المفتوحة وانتظارها (من InquiryService نفسه)، أقدم خمول بلا إسناد،
         * وتوزيع المهام المتأخرة على المسؤولين.
         */
        $scopeIds = $branchIds ?? \App\Models\Branch::where('organization_id', $orgId)->pluck('id')->all();
        $threads = \App\Services\LeadListService::inquiryThreads($orgId, $scopeIds);
        $inquiryCounters = \App\Services\LeadListService::inquiryCounters(clone $threads);
        $oldestOpenThread = (clone $threads)->where('inquiries.processing_status', '!=', 'closed')
            ->min(\Illuminate\Support\Facades\DB::raw('coalesce(inquiries.sent_at, inquiries.created_at)'));
        $oldestIdle = (clone $unassigned)->min(\Illuminate\Support\Facades\DB::raw('coalesce(last_activity_at, created_at)'));
        $byMember = (clone $overdue)->whereNotNull('opportunity_tasks.assigned_to')
            ->selectRaw('opportunity_tasks.assigned_to as user_id, count(*) as total')
            ->groupBy('opportunity_tasks.assigned_to')
            ->orderByDesc('total')
            ->limit(5)
            ->get();
        $memberNames = User::whereIn('id', $byMember->pluck('user_id'))->pluck('name', 'id');

        return [
            'unassigned' => [
                'count' => $unassigned->count(),
                'hint' => $oldestUnassigned ? __('messages.dashboard.work.unassigned_hint', ['when' => Carbon::parse($oldestUnassigned)->diffForHumans()]) : null,
                'oldest_created_at' => $oldestUnassigned ? Carbon::parse($oldestUnassigned)->toIso8601String() : null,
                'oldest_idle_at' => $oldestIdle ? Carbon::parse($oldestIdle)->toIso8601String() : null,
                'oldest_idle_days' => $oldestIdle ? (int) Carbon::parse($oldestIdle)->startOfDay()->diffInDays(today()) : null,
            ],
            'inquiries' => [
                'count' => $awaiting->count(),
                'hint' => $oldestAwaiting ? __('messages.dashboard.work.inquiries_hint', ['when' => Carbon::parse($oldestAwaiting)->diffForHumans()]) : null,
                'open' => (int) ($inquiryCounters['open'] ?? 0),
                'waiting_us' => (int) ($inquiryCounters['waiting_us'] ?? 0),
                'needs_first_reply' => (int) ($inquiryCounters['needs_first_reply'] ?? 0),
                'unassigned' => (int) ($inquiryCounters['unassigned'] ?? 0),
                'oldest_open_at' => $oldestOpenThread ? Carbon::parse($oldestOpenThread)->toIso8601String() : null,
            ],
            'overdue' => [
                'count' => $overdue->count(),
                'hint' => $overdueMembers ? trans_choice('messages.dashboard.work.overdue_hint', $overdueMembers, ['count' => $overdueMembers]) : null,
                'by_member' => $byMember->map(fn ($row) => [
                    'id' => (int) $row->user_id,
                    'name' => (string) ($memberNames[$row->user_id] ?? '—'),
                    'count' => (int) $row->total,
                ])->values()->all(),
            ],
            'review' => [
                'count' => $review->count(),
                'hint' => $withNewDocs ? trans_choice('messages.dashboard.work.review_hint', $withNewDocs, ['count' => $withNewDocs]) : null,
            ],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* ملخص الفرص ومصادرها (الفترة المعروضة)                                  */
    /* ------------------------------------------------------------------ */

    /**
     * @return array<string, int>
     */
    private function pipeline(int $orgId, ?array $branchIds, Carbon $from): array
    {
        $leads = fn () => $this->scope(Opportunity::query(), $orgId, $branchIds, 'branch_id')->where('created_at', '>=', $from);

        return [
            'new' => $leads()->count(),
            // مرحلة CRM (C-1): «تم التواصل» = بلغت «تم التواصل» أو ما بعدها، «وصلت للتقديم» = تحوّلت بطلب فعلي،
            // و«أُغلقت مع سبب» = محور النتيجة. المحوران مستقلان فلا تُجمع الأعمدة.
            'contacted' => $leads()->where('crm_stage', '!=', 'new')->count(),
            'applied' => $leads()->where('crm_stage', 'converted')->count(),
            'closed' => $leads()->where('outcome', 'closed')->count(),
        ];
    }

    /**
     * @return array<int, array{key: string, label: string, count: int, percent: int}>
     */
    private function sources(int $orgId, ?array $branchIds, Carbon $from): array
    {
        $rows = $this->scope(Opportunity::query(), $orgId, $branchIds, 'branch_id')
            ->where('created_at', '>=', $from)
            ->selectRaw('source, COUNT(*) as total')
            ->groupBy('source')
            ->orderByDesc('total')
            ->get();
        $sum = max(1, (int) $rows->sum('total'));

        return $rows->map(fn ($r) => [
            'key' => (string) $r->source,
            'label' => __('messages.leads.channels.'.$r->source),
            'count' => (int) $r->total,
            'percent' => (int) round($r->total * 100 / $sum),
        ])->values()->all();
    }

    /* ------------------------------------------------------------------ */
    /* زيارات اليوم                                                          */
    /* ------------------------------------------------------------------ */

    /**
     * @return \Illuminate\Support\Collection<int, Visit>
     */
    private function todayVisits(int $orgId, ?array $branchIds)
    {
        return $this->scope(Visit::query()->with(['opportunity', 'branch', 'responsible']), $orgId, $branchIds, 'branch_id')
            ->whereDate('scheduled_at', today())
            ->orderBy('scheduled_at')
            ->limit(6)
            ->get();
    }

    /* ------------------------------------------------------------------ */
    /* التقديم والقبول والمقاعد (العام المختار)                                */
    /* ------------------------------------------------------------------ */

    /**
     * @return array<string, int>
     */
    private function applications(int $orgId, ?array $branchIds, ?int $yearId): array
    {
        $apps = fn () => $this->scope(Application::query(), $orgId, $branchIds, 'branch_id')
            ->when($yearId, fn ($q) => $q->where('academic_year_id', $yearId));

        $accepted = $apps()->where('decision_type', 'accept')->count();
        $enrolled = $apps()->where('status', 'enrolled')->count();

        return [
            'drafts' => $apps()->where('status', 'draft')->count(),
            'submitted' => $apps()->whereNotIn('status', ['draft', 'withdrawn'])->count(),
            'awaiting' => $apps()->where('status', 'decision')->whereNull('decision_type')->count(),
            'accepted' => $accepted,
            'enrolled' => $enrolled,
            'not_enrolled' => max(0, $accepted - $enrolled),
        ];
    }

    /**
     * @return array<int, array{grade: string, approved: int, enrolled: int, holds: int, available: int}>
     */
    private function seats(int $orgId, ?array $branchIds, ?int $yearId): array
    {
        $filter = ReportFilter::make($orgId, $branchIds, null, null, $yearId);

        return collect($this->reports->capacity($filter)['rows'] ?? [])
            ->map(fn ($row) => [
                'grade' => $row['grade'],
                'approved' => (int) $row['approved'],
                'enrolled' => (int) collect($row['rows'])->sum('enrolled'),
                'holds' => (int) collect($row['rows'])->sum('holds'),
                'available' => (int) collect($row['rows'])->sum('available'),
            ])
            ->take(4)
            ->values()
            ->all();
    }

    /* ------------------------------------------------------------------ */
    /* الحملات الجارية                                                      */
    /* ------------------------------------------------------------------ */

    /**
     * @return array<int, array<string, mixed>>
     */
    private function campaigns(int $orgId, ?array $branchIds, Carbon $from): array
    {
        $filter = ReportFilter::make($orgId, $branchIds, $from, now());

        return collect($this->reports->campaigns($filter)['rows'] ?? [])
            ->where('status', 'active')
            ->take(5)
            ->values()
            ->all();
    }

    /* ------------------------------------------------------------------ */
    /* جودة التشغيل (m01m02)                                                */
    /* ------------------------------------------------------------------ */

    private function overdueTasks(int $orgId, ?array $branchIds): Builder
    {
        return TaskService::scoped($orgId, $branchIds === null ? \App\Models\Branch::where('organization_id', $orgId)->pluck('id')->all() : $branchIds)
            ->whereIn('opportunity_tasks.status', TaskService::activeStatuses())
            ->where('opportunity_tasks.due_at', '<', now())
            ->whereHas('opportunity', fn (Builder $q) => $q->where('outcome', 'open'));
    }

    /**
     * «متابعات مستحقة» = المهام المفتوحة (نشطة) في السجل؛ «فرص ببيانات مكتملة» = تعريف
     * OpportunityService::completeness (طفل وصف) على فرص الفترة؛ «متوسط زمن أول رد» قرار معلّق
     * (لا تعريف معتمد لـ«النشاط المؤهل») فيُعرض بين قوسين ولا يُحسب.
     *
     * @return array{due_tasks: int, complete: int, period_total: int, complete_percent: int|null, first_response: null}
     */
    private function quality(int $orgId, ?array $branchIds, Carbon $from): array
    {
        $scopeIds = $branchIds === null ? \App\Models\Branch::where('organization_id', $orgId)->pluck('id')->all() : $branchIds;
        $due = TaskService::scoped($orgId, $scopeIds)->whereIn('opportunity_tasks.status', TaskService::activeStatuses())->count();

        $leads = fn () => $this->scope(Opportunity::query(), $orgId, $branchIds, 'branch_id')->where('created_at', '>=', $from);
        $total = $leads()->count();
        $complete = $leads()->whereNotNull('grade')->where('grade', '!=', '')->whereNotNull('first_name')->where('first_name', '!=', '')->count();

        return [
            'due_tasks' => $due,
            'complete' => $complete,
            'period_total' => $total,
            'complete_percent' => $total > 0 ? (int) floor($complete * 100 / $total) : null,
            'first_response' => null,
        ];
    }

    /** هل للنطاق أي حدث حقيقي (فرصة أو طلب للعام المختار)؟ وإلا تُعرض حالة «لا توجد بيانات بعد». */
    private function hasData(int $orgId, ?array $branchIds, ?int $yearId): bool
    {
        return $this->scope(Opportunity::query(), $orgId, $branchIds, 'branch_id')->exists()
            || $this->scope(Application::query(), $orgId, $branchIds, 'branch_id')
                ->when($yearId, fn ($q) => $q->where('academic_year_id', $yearId))->exists();
    }

    /* ------------------------------------------------------------------ */

    private function scope(Builder $query, int $orgId, ?array $branchIds, ?string $branchColumn): Builder
    {
        $query->where($query->getModel()->getTable().'.organization_id', $orgId);

        if ($branchIds !== null && $branchColumn !== null) {
            $branchIds ? $query->whereIn($branchColumn, $branchIds) : $query->whereRaw('1 = 0');
        }

        return $query;
    }
}
