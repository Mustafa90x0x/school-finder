<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\Visit;
use App\Services\PermissionScopeService;
use App\Services\VisitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class VisitController extends Controller
{
    public function __construct(private VisitService $visits)
    {
    }

    /* ------------------------------------------------------------------ */
    /* نطاق الزيارات (نطاق الفروع)                                          */
    /* ------------------------------------------------------------------ */

    private function canAccessRecord(Request $request, Visit $visit): bool
    {
        $user = $request->user();

        if (PermissionScopeService::coversAllBranches($user, $user->organization_id)) {
            return true;
        }

        return in_array($visit->branch_id, PermissionScopeService::branchScope($user, $user->organization_id), true);
    }

    private function denyRecord(): Response
    {
        return response()->view('errors.permission', [
            'module' => 'M03',
            'requiredPermission' => 'm03.record',
            'record' => true,
        ], 403);
    }

    private function scopeBranches(Request $request): array
    {
        $user = $request->user();

        return PermissionScopeService::coversAllBranches($user, $user->organization_id)
            ? Branch::where('organization_id', $user->organization_id)->pluck('id')->all()
            : PermissionScopeService::branchScope($user, $user->organization_id);
    }

    /* ------------------------------------------------------------------ */
    /* قائمة الزيارات (اليوم / القادمة / السابقة / الملغاة)                 */
    /* ------------------------------------------------------------------ */

    public function index(Request $request): View
    {
        $user = $request->user();
        $orgId = $user->organization_id;
        $branchIds = $this->scopeBranches($request);

        $tab = $request->query('tab', 'today');
        $activeTab = in_array($tab, ['today', 'upcoming', 'past', 'cancelled'], true) ? $tab : 'today';
        $search = trim((string) $request->query('search', ''));
        $branchId = $request->query('branch');

        $base = Visit::query()
            ->where('organization_id', $orgId)
            ->where(function ($q) use ($branchIds) {
                return $branchIds ? $q->whereIn('branch_id', $branchIds) : $q->whereRaw('1 = 0');
            });

        $counts = [
            'today' => (clone $base)->where('status', 'scheduled')
                ->whereBetween('scheduled_at', [now()->startOfDay(), now()->endOfDay()])->count(),
            'upcoming' => (clone $base)->where('status', 'scheduled')->where('scheduled_at', '>', now()->endOfDay())->count(),
            'past' => (clone $base)->where('status', 'completed')->count(),
            'cancelled' => (clone $base)->where('status', 'cancelled')->count(),
        ];

        $visits = (clone $base)
            ->with(['opportunity.branch', 'responsible'])
            ->when($search !== '', fn ($q) => $q->whereHas('opportunity', fn ($qq) =>
                $qq->where(fn ($qqq) =>
                    $qqq->where('first_name', 'like', '%' . $search . '%')
                        ->orWhere('last_name', 'like', '%' . $search . '%')
                        ->orWhere('phone', 'like', '%' . $search . '%')
                )
            ))
            ->when($branchId && in_array($branchId, $branchIds, true), fn ($q) => $q->where('branch_id', $branchId))
            ->when($activeTab === 'today', fn ($q) => $q->where('status', 'scheduled')
                ->whereBetween('scheduled_at', [now()->startOfDay(), now()->endOfDay()]))
            ->when($activeTab === 'upcoming', fn ($q) => $q->where('status', 'scheduled')->where('scheduled_at', '>', now()->endOfDay()))
            ->when($activeTab === 'past', fn ($q) => $q->where('status', 'completed'))
            ->when($activeTab === 'cancelled', fn ($q) => $q->where('status', 'cancelled'))
            ->orderBy('scheduled_at')
            ->paginate(12)
            ->withQueryString();

        return view('visits.index', [
            'tab' => $activeTab,
            'counts' => $counts,
            'visits' => $visits,
            'search' => $search,
            'branches' => $branchIds ? Branch::whereIn('id', $branchIds)->orderBy('sort')->get() : collect(),
            'filterBranch' => $branchId,
            'hasFilters' => $search !== '' || $branchId,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* جدولة زيارة (من ملف العميل)                                          */
    /* ------------------------------------------------------------------ */

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $branchIds = $this->scopeBranches($request);

        $validator = Validator::make($request->all(), [
            'opportunity_id' => ['required', 'integer'],
            'scheduled_at' => ['required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:480'],
            'location' => ['nullable', 'string', 'max:120'],
            'responsible_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where('organization_id', $user->organization_id),
            ],
            'notes' => ['nullable', 'string'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'visit_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        $opportunity = Opportunity::where('organization_id', $user->organization_id)->find($request->input('opportunity_id'));
        if (! $opportunity || ! in_array($opportunity->branch_id, $branchIds, true)) {
            return back()->withErrors(['opportunity_id' => __('validation.exists', ['attribute' => 'opportunity'])]);
        }

        $this->visits->create($user, $validator->validated());

        return redirect()
            ->route('leads.show', ['opportunity' => $opportunity, 'tab' => 'visits'])
            ->with('sf_toast', ['type' => 'success', 'message' => __('messages.visits.scheduled')]);
    }

    /* ------------------------------------------------------------------ */
    /* إكمال / إلغاء الزيارة                                                */
    /* ------------------------------------------------------------------ */

    public function complete(Request $request, Visit $visit): RedirectResponse
    {
        if ($visit->organization_id !== $request->user()->organization_id || ! $this->canAccessRecord($request, $visit)) {
            return $this->denyRecord();
        }

        $validator = Validator::make($request->all(), [
            'result' => ['required', Rule::in(VisitService::validResults())],
            'notes' => ['nullable', 'string'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'visit_complete_form' => collect($validator->errors()->all())->implode(' • ')]);
        }

        $this->visits->complete($request->user(), $visit, $validator->validated());

        return redirect()->route('visits.index', ['tab' => 'past'])
            ->with('sf_toast', ['type' => 'success', 'message' => __('messages.visits.completed')]);
    }

    public function cancel(Request $request, Visit $visit): RedirectResponse
    {
        if ($visit->organization_id !== $request->user()->organization_id || ! $this->canAccessRecord($request, $visit)) {
            return $this->denyRecord();
        }

        $validator = Validator::make($request->all(), [
            'cancel_reason' => ['nullable', 'string', 'max:200'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'visit_cancel_form' => collect($validator->errors()->all())->implode(' • ')]);
        }

        $this->visits->cancel($request->user(), $visit, $validator->validated());

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.visits.cancelled')]);
    }

    /* ------------------------------------------------------------------ */
    /* نشاط الزيارة (يُدرج في ملف العميل)                                   */
    /* ------------------------------------------------------------------ */

    public function activityEvents(Opportunity $opportunity): array
    {
        $logs = AuditLog::query()
            ->where('entity_type', (new Visit)->getMorphClass())
            ->whereIn('entity_id', $opportunity->visits()->pluck('id')->map(fn ($id) => (string) $id))
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        return $logs->map(function ($log) {
            $icon = 'calendar';
            $title = $log->action;

            if ($log->action === 'visit.scheduled') {
                $title = __('messages.visits.scheduled_event');
            } elseif ($log->action === 'visit.completed') {
                $title = __('messages.visits.completed_event') . ' — ' . VisitService::resultLabel($log->new_values['result'] ?? $log->old_values['result'] ?? '');
            } elseif ($log->action === 'visit.cancelled') {
                $title = __('messages.visits.cancelled_event');
                $icon = 'ticket';
            }

            return [
                'title' => $title,
                'by' => $log->user_id ? $log->user?->name : null,
                'at' => $log->created_at,
                'icon' => $icon,
            ];
        })->all();
    }

    /** أعضاء الفريق المرشحون لتولي الزيارة (نطاق المؤسسة). */
    public static function teamMembers(Request $request): \Illuminate\Support\Collection
    {
        return User::where('organization_id', $request->user()->organization_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }
}