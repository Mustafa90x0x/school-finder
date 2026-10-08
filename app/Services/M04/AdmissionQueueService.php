<?php

namespace App\Services\M04;

use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Branch;
use App\Models\Interview;
use App\Models\User;
use App\Services\PermissionScopeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * طوابير M04 (لوحة التصميم ص 20–23): مراجعة المستندات · التقييمات والمقابلات · القرارات · التسجيل.
 * كل طابور مقيّد بمؤسسة المستخدم ونطاق فروعه ([] = لا فروع، لا «كل الفروع»).
 * الويب والـ API يقرآن من هنا فلا يختلف العدّ بين السطحين.
 */
class AdmissionQueueService
{
    public const DOC_VIEWS = ['all', 'review', 'await', 'replace', 'ok'];

    public const ASSESS_VIEWS = ['all', 'wait', 'sched', 'going', 'done', 'review', 'ready'];

    public const DECISION_VIEWS = ['all', 'ready', 'issued'];

    public const ENROLL_VIEWS = ['all', 'pending', 'held', 'done', 'exc'];

    /** @return array<int, int> */
    public static function branchIds(User $user): array
    {
        return PermissionScopeService::coversAllBranches($user, $user->organization_id)
            ? Branch::where('organization_id', $user->organization_id)->pluck('id')->all()
            : array_map('intval', PermissionScopeService::branchScope($user, $user->organization_id) ?? []);
    }

    public static function applications(User $user): Builder
    {
        $ids = self::branchIds($user);

        return Application::query()
            ->where('organization_id', $user->organization_id)
            ->where(fn ($q) => $ids ? $q->whereIn('branch_id', $ids) : $q->whereRaw('1 = 0'));
    }

    /** مرشحات مشتركة: الفرع (داخل النطاق) · الصف · العام · المسؤول. */
    public static function applyFilters(Builder $q, User $user, array $f): Builder
    {
        $ids = self::branchIds($user);

        return $q
            ->when(! empty($f['branch']) && in_array((int) $f['branch'], $ids, true), fn ($qq) => $qq->where('branch_id', (int) $f['branch']))
            ->when(! empty($f['grade']), fn ($qq) => $qq->where('grade', $f['grade']))
            ->when(! empty($f['year']), fn ($qq) => $qq->where('academic_year_id', (int) $f['year']))
            ->when(($f['assignee'] ?? null) === 'none', fn ($qq) => $qq->whereNull('assigned_to'))
            ->when(! empty($f['assignee']) && $f['assignee'] !== 'none', fn ($qq) => $qq->where('assigned_to', (int) $f['assignee']));
    }

    /* ------------------------------------------------------------------ */
    /* عدّادات تبويبات الموديول                                              */
    /* ------------------------------------------------------------------ */

    /** @return array{documents: int, interviews: int, decisions: int, enrolled: int} */
    public static function tabCounts(User $user): array
    {
        $apps = self::applications($user);

        return [
            'documents' => ApplicationDocument::whereIn('application_id', (clone $apps)->whereNotIn('status', ['draft', 'withdrawn'])->select('id'))
                ->where('status', 'submitted')->count(),
            'interviews' => Interview::whereIn('application_id', (clone $apps)->whereIn('status', ['evaluation', 'interview'])->select('id'))
                ->where('result', '!=', 'cancelled')
                ->where(fn ($q) => $q->where('result', 'no_show')->orWhere(fn ($qq) => $qq->where('result', 'pending')->whereNull('outcome_recorded_at')))
                ->count(),
            'decisions' => (clone $apps)->where('status', 'decision')->whereNull('decision_type')->count(),
            'enrolled' => self::enrollBase($user)->get()->filter(fn ($a) => self::enrollMatches($a, 'pending'))->count(),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* مراجعة المستندات                                                      */
    /* ------------------------------------------------------------------ */

    public static function docMatches(Builder $q, string $view): Builder
    {
        return match ($view) {
            'review' => $q->where('status', 'submitted'),
            'await' => $q->where('status', 'missing'),
            'replace' => $q->where('status', 'rejected'),
            'ok' => $q->where('status', 'approved'),
            default => $q,
        };
    }

    public static function documentsBase(User $user, array $f): Builder
    {
        $apps = self::applyFilters(self::applications($user)->whereNotIn('status', ['draft', 'withdrawn']), $user, $f);

        return ApplicationDocument::query()
            ->whereIn('application_id', $apps->select('id'))
            ->when(! empty($f['type']), fn ($q) => $q->where('key', $f['type']));
    }

    /** @return array{rows: LengthAwarePaginator, counts: array<string, int>, view: string} */
    public static function documents(User $user, array $f, string $view, int $perPage): array
    {
        $view = in_array($view, self::DOC_VIEWS, true) ? $view : 'review';
        $base = self::documentsBase($user, $f);

        $counts = [];
        foreach (self::DOC_VIEWS as $v) {
            $counts[$v] = self::docMatches(clone $base, $v)->count();
        }

        $rows = self::docMatches(clone $base, $view)
            ->with(['application.assignee', 'application.branch'])
            ->orderByRaw("CASE status WHEN 'submitted' THEN 0 WHEN 'rejected' THEN 1 WHEN 'missing' THEN 2 ELSE 3 END")
            ->orderByDesc('submitted_at')->orderBy('id')
            ->paginate($perPage)->withQueryString();

        return ['rows' => $rows, 'counts' => $counts, 'view' => $view];
    }

    /* ------------------------------------------------------------------ */
    /* التقييمات والمقابلات                                                   */
    /* ------------------------------------------------------------------ */

    /**
     * صفوف «سجلّ التقييم»: السجلّات الفعلية + مكوّن مُفعَّل لم يُجدول بعد على طلب قيد التقييم
     * (صف «بانتظار الجدولة» بلا رمز سجلّ).
     *
     * @return Collection<int, array{application: Application, record: ?Interview, kind: string, state: string, code: ?string}>
     */
    public static function assessmentRows(User $user, array $f): Collection
    {
        $apps = self::applyFilters(self::applications($user), $user, $f)
            ->whereIn('status', ['evaluation', 'interview', 'decision', 'enrolled'])
            ->with(['documents', 'interviews.interviewer', 'interviews.outcomeRecorder', 'assignee', 'branch', 'organization'])
            ->orderByDesc('last_activity_at')->orderByDesc('id')
            ->get();

        $rows = collect();
        foreach ($apps as $a) {
            $ids = $a->interviews->sortBy('id')->pluck('id');
            foreach ($a->interviews->sortByDesc('scheduled_at') as $i) {
                if ($i->result === 'cancelled') {
                    continue;
                }
                $rows->push(['application' => $a, 'record' => $i, 'kind' => $i->kind, 'state' => AdmissionState::assessmentState($i), 'code' => AdmissionState::assessmentCode($i, $ids)]);
            }
            foreach (AdmissionState::awaitingComponents($a) as $kind) {
                $rows->push(['application' => $a, 'record' => null, 'kind' => $kind, 'state' => 'awaiting', 'code' => null]);
            }
        }

        return $rows
            ->when(! empty($f['kind']), fn ($c) => $c->filter(fn ($r) => $r['kind'] === $f['kind']))
            ->when(! empty($f['assessor']), fn ($c) => $c->filter(fn ($r) => (string) ($r['record']?->interviewer_id) === (string) $f['assessor']))
            ->values();
    }

    public static function assessMatches(array $r, string $view): bool
    {
        return match ($view) {
            'wait' => $r['state'] === 'awaiting',
            'sched' => $r['state'] === 'scheduled',
            'going' => $r['state'] === 'in_progress',
            'done' => $r['state'] === 'done',
            'review' => $r['state'] === 'needs_review',
            'ready' => $r['application']->status === 'decision' && $r['application']->decision_type === null,
            default => true,
        };
    }

    /** @return array{rows: LengthAwarePaginator, counts: array<string, int>, view: string, waiting_apps: int, ready_apps: int} */
    public static function assessments(User $user, array $f, string $view, int $perPage, int $page): array
    {
        $view = in_array($view, self::ASSESS_VIEWS, true) ? $view : 'all';
        $all = self::assessmentRows($user, $f);

        $counts = [];
        foreach (self::ASSESS_VIEWS as $v) {
            $counts[$v] = $all->filter(fn ($r) => self::assessMatches($r, $v))->count();
        }

        $apps = self::applyFilters(self::applications($user), $user, $f);

        return [
            'rows' => self::paginate($all->filter(fn ($r) => self::assessMatches($r, $view))->values(), $perPage, $page),
            'counts' => $counts,
            'view' => $view,
            // «عدّان مختلفان» (ص 21): عن الطلبات لا عن السجلّات.
            'waiting_apps' => $all->filter(fn ($r) => $r['state'] === 'awaiting')->pluck('application.id')->unique()->count(),
            'ready_apps' => (clone $apps)->where('status', 'decision')->whereNull('decision_type')->count(),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* القرارات                                                             */
    /* ------------------------------------------------------------------ */

    public static function decisionMatches(Builder $q, string $view): Builder
    {
        return match ($view) {
            'ready' => $q->whereNull('decision_type'),
            'issued' => $q->whereNotNull('decision_type'),
            default => $q,
        };
    }

    /** @return array{rows: LengthAwarePaginator, counts: array<string, int>, view: string} */
    public static function decisions(User $user, array $f, string $view, int $perPage): array
    {
        $view = in_array($view, self::DECISION_VIEWS, true) ? $view : 'ready';
        $base = self::applyFilters(self::applications($user), $user, $f)->where('status', 'decision');

        $counts = [];
        foreach (self::DECISION_VIEWS as $v) {
            $counts[$v] = self::decisionMatches(clone $base, $v)->count();
        }

        $rows = self::decisionMatches(clone $base, $view)
            ->with(['documents', 'interviews', 'branch', 'decisions.decider', 'decisionMaker', 'exceptionRecords', 'organization'])
            ->orderByRaw('CASE WHEN decision_type IS NULL THEN 0 ELSE 1 END')
            ->orderByDesc('last_activity_at')->orderByDesc('id')
            ->paginate($perPage)->withQueryString();

        return ['rows' => $rows, 'counts' => $counts, 'view' => $view];
    }

    /* ------------------------------------------------------------------ */
    /* التسجيل                                                              */
    /* ------------------------------------------------------------------ */

    public static function enrollBase(User $user, array $f = []): Builder
    {
        return self::applyFilters(self::applications($user), $user, $f)
            ->where('decision_type', 'accept')
            ->with(['branch', 'decisions', 'exceptionRecords', 'documents', 'interviews']);
    }

    public static function enrollMatches(Application $a, string $view): bool
    {
        $enr = AdmissionState::enrollmentState($a);
        $hold = AdmissionState::holdState($a);

        return match ($view) {
            'pending' => ! in_array($enr, ['enrolled', 'cancelled'], true),
            'held' => $hold === 'active',
            'done' => $enr === 'enrolled',
            'exc' => in_array($hold, ['expired', 'released'], true) || $enr === 'cancelled',
            default => true,
        };
    }

    /** @return array{rows: LengthAwarePaginator, counts: array<string, int>, view: string, totals: array{holds: int, enrolled: int, seats: int}} */
    public static function enrollment(User $user, array $f, string $view, int $perPage, int $page): array
    {
        $view = in_array($view, self::ENROLL_VIEWS, true) ? $view : 'all';
        $all = self::enrollBase($user, $f)->orderByDesc('last_activity_at')->orderByDesc('id')->get();

        $counts = [];
        foreach (self::ENROLL_VIEWS as $v) {
            $counts[$v] = $all->filter(fn ($a) => self::enrollMatches($a, $v))->count();
        }

        $filtered = $all->filter(fn ($a) => self::enrollMatches($a, $view))->values();
        $holds = $filtered->filter(fn ($a) => AdmissionState::holdState($a) === 'active')->count();
        $enrolled = $filtered->filter(fn ($a) => $a->status === 'enrolled')->count();

        return [
            'rows' => self::paginate($filtered, $perPage, $page),
            'counts' => $counts,
            'view' => $view,
            'totals' => ['holds' => $holds, 'enrolled' => $enrolled, 'seats' => $holds + $enrolled],
        ];
    }

    private static function paginate(Collection $items, int $perPage, int $page): LengthAwarePaginator
    {
        $page = max(1, $page);
        $last = max(1, (int) ceil($items->count() / $perPage));
        $page = min($page, $last);

        return (new LengthAwarePaginator($items->forPage($page, $perPage)->values(), $items->count(), $perPage, $page, [
            'path' => request()->url(),
            'pageName' => 'page',
        ]))->withQueryString();
    }
}
