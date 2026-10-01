<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Inquiry;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\Visit;
use App\Services\OpportunityService;
use App\Services\PermissionScopeService;
use App\Services\VisitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class LeadController extends Controller
{
    public function __construct(private OpportunityService $opportunities) {}

    /* ------------------------------------------------------------------ */
    /* نطاق السجل */
    /* ------------------------------------------------------------------ */

    private function canAccessRecord(Request $request, Opportunity $opportunity): bool
    {
        $user = $request->user();

        if (PermissionScopeService::coversAllBranches($user, $user->organization_id)) {
            return true;
        }

        return in_array($opportunity->branch_id, PermissionScopeService::branchScope($user, $user->organization_id), true);
    }

    private function denyRecord(): Response
    {
        return response()->view('errors.permission', [
            'module' => 'M02',
            'requiredPermission' => 'm02.record',
            'record' => true,
            'outOfScope' => true,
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
    /* القائمة */
    /* ------------------------------------------------------------------ */

    public function index(Request $request): View|Response
    {
        $user = $request->user();
        $orgId = $user->organization_id;
        $branchIds = $this->scopeBranches($request);

        $tab = $request->query('tab', 'all');
        $search = trim((string) $request->query('search', ''));
        $branchId = $request->query('branch');
        $status = $request->query('status');
        $yearId = $request->query('year');

        $base = Opportunity::query()
            ->where('organization_id', $orgId)
            ->where(function ($q) use ($branchIds) {
                return $branchIds ? $q->whereIn('branch_id', $branchIds) : $q->whereRaw('1 = 0');
            });

        $counts = [
            'all' => (clone $base)->count(),
            'active' => (clone $base)->whereNotIn('status', OpportunityService::terminalStages())->count(),
            'week' => (clone $base)->where('created_at', '>=', now()->subWeek())->count(),
            'followups' => (clone $base)
                ->whereNotIn('status', OpportunityService::terminalStages())
                ->where(fn ($q) => $q->where('next_follow_up_at', '<=', now())->orWhereNull('next_follow_up_at'))
                ->count(),
            'enrolled' => (clone $base)->where('status', 'enrolled')->count(),
            'inquiries' => Inquiry::query()
                ->whereIn('opportunity_id', (clone $base)->pluck('id'))
                ->count(),
        ];

        $hasFilters = $search !== '' || $branchId || $status || $yearId;
        $activeTab = in_array($tab, ['all', 'followups', 'stages'], true) ? 'active' : $tab;

        $leads = (clone $base)
            ->with(['branch', 'academicYear', 'assignee'])
            ->withCount('inquiries')
            ->when($search !== '', fn ($q) => $q->where(fn ($qq) => $qq->where('first_name', 'like', '%'.$search.'%')
                ->orWhere('last_name', 'like', '%'.$search.'%')
                ->orWhere('phone', 'like', '%'.$search.'%')
            ))
            ->when($branchId && in_array($branchId, $branchIds, true), fn ($q) => $q->where('branch_id', $branchId))
            ->when($status && in_array($status, OpportunityService::validStages(), true), fn ($q) => $q->where('status', $status))
            ->when($yearId, fn ($q) => $q->where('academic_year_id', $yearId))
            ->when($activeTab === 'followups' && $tab === 'followups', fn ($q) => $q
                ->whereNotIn('status', OpportunityService::terminalStages())
                ->where(fn ($qq) => $qq->where('next_follow_up_at', '<=', now())->orWhereNull('next_follow_up_at')))
            ->orderByDesc('last_activity_at')
            ->paginate(12)
            ->withQueryString();

        $recentInquiries = null;
        if ($tab === 'inquiries') {
            $recentInquiries = Inquiry::query()
                ->with(['opportunity.branch'])
                ->whereIn('opportunity_id', (clone $base)->pluck('id'))
                ->when($search !== '', fn ($q) => $q->where('content', 'like', '%'.$search.'%'))
                ->when($status && in_array($status, config('schoolfinder.opportunity.inquiry_statuses', []), true), fn ($q) => $q->where('status', $status))
                ->orderByDesc('sent_at')
                ->limit(25)
                ->get();
        }

        $board = null;
        if ($tab === 'stages') {
            $board = OpportunityService::stagesOrdered()
                ->map(function ($key) use ($base, $search) {
                    $items = (clone $base)
                        ->with(['branch'])
                        ->where('status', $key)
                        ->when($search !== '', fn ($q) => $q->where(fn ($qq) => $qq->where('first_name', 'like', '%'.$search.'%')
                            ->orWhere('last_name', 'like', '%'.$search.'%')
                            ->orWhere('phone', 'like', '%'.$search.'%')
                        ))
                        ->orderByDesc('last_activity_at')
                        ->limit(6)
                        ->get();

                    return [
                        'stage' => $key,
                        'count' => (clone $base)->where('status', $key)->count(),
                        'items' => $items,
                    ];
                });
        }

        return view('leads.index', [
            'tab' => $tab,
            'activeTab' => $activeTab,
            'counts' => $counts,
            'leads' => $leads,
            'recentInquiries' => $recentInquiries,
            'board' => $board,
            'search' => $search,
            'branches' => $branchIds ? Branch::whereIn('id', $branchIds)->orderBy('sort')->get() : collect(),
            'years' => AcademicYear::where('organization_id', $orgId)->orderByDesc('sort')->get(),
            'statuses' => OpportunityService::pipelineStatuses(),
            'hasFilters' => $hasFilters,
            'filterBranch' => $branchId,
            'filterStatus' => $status,
            'filterYear' => $yearId,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* إنشاء */
    /* ------------------------------------------------------------------ */

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $branchIds = $this->scopeBranches($request);

        $data = $request->validate([
            'branch_id' => ['required', 'integer', Rule::in($branchIds)],
            'academic_year_id' => ['required', 'integer'],
            'grade' => ['required', 'string', 'max:40'],
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['nullable', 'string', 'max:60'],
            'english_name' => ['nullable', 'string', 'max:80'],
            'birth_date' => ['nullable', 'date'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:120'],
            'guardian_name' => ['nullable', 'string', 'max:80'],
            'guardian_relation' => ['nullable', 'string', 'max:40'],
            'source' => ['required', Rule::in(config('schoolfinder.opportunity.channels'))],
            'notes' => ['nullable', 'string'],
        ]);

        if (! AcademicYear::where('organization_id', $user->organization_id)->whereKey($data['academic_year_id'])->exists()) {
            return back()->withErrors(['academic_year_id' => __('validation.exists', ['attribute' => __('messages.leads.field_year')])]);
        }

        $opportunity = $this->opportunities->create($user, $data);

        return redirect()
            ->route('leads.show', $opportunity)
            ->with('sf_toast', ['type' => 'success', 'message' => __('messages.leads.count').' «'.$opportunity->full_name.'»']);
    }

    /* ------------------------------------------------------------------ */
    /* ملف العميل (6 تبويبات بالضبط) */
    /* ------------------------------------------------------------------ */

    public function show(Request $request, Opportunity $opportunity): View|Response
    {
        if ($opportunity->organization_id !== $request->user()->organization_id || ! $this->canAccessRecord($request, $opportunity)) {
            return $this->denyRecord();
        }

        $tab = in_array($request->query('tab', 'overview'), ['overview', 'activity', 'inquiries', 'visits', 'tasks', 'application'], true)
            ? $request->query('tab', 'overview')
            : 'overview';

        $opportunity->load([
            'branch',
            'academicYear',
            'assignee',
            'creator',
            'inquiries.sender',
            'applications',
            'visits.responsible',
        ]);

        $events = $this->activityEvents($opportunity);

        return view('leads.show', [
            'lead' => $opportunity,
            'tab' => $tab,
            'events' => $events,
            'channels' => config('schoolfinder.opportunity.channels'),
            'inquiryStatuses' => config('schoolfinder.opportunity.inquiry_statuses'),
            'statuses' => OpportunityService::pipelineStatuses(),
            'assignees' => User::where('organization_id', $request->user()->organization_id)->where('is_active', true)->orderBy('name')->get(),
            'years' => AcademicYear::where('organization_id', $request->user()->organization_id)->orderByDesc('sort')->get(),
            'team' => User::where('organization_id', $request->user()->organization_id)->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    private function activityEvents(Opportunity $opportunity): array
    {
        $inquiryIds = $opportunity->inquiries()->pluck('id')->all();
        $visitIds = $opportunity->visits()->pluck('id')->all();

        $logs = AuditLog::query()
            ->where(function ($q) use ($opportunity, $inquiryIds, $visitIds) {
                $q->where(fn ($qq) => $qq->where('entity_type', $opportunity->getMorphClass())->where('entity_id', (string) $opportunity->id));
                if ($inquiryIds) {
                    $q->orWhere(fn ($qq) => $qq->where('entity_type', (new Inquiry)->getMorphClass())->whereIn('entity_id', array_map('strval', $inquiryIds)));
                }
                if ($visitIds) {
                    $q->orWhere(fn ($qq) => $qq->where('entity_type', (new Visit)->getMorphClass())->whereIn('entity_id', array_map('strval', $visitIds)));
                }
            })
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        $events = [];

        foreach ($logs as $log) {
            $type = 'system';
            $icon = 'refresh';
            $title = $log->action;

            if ($log->action === 'opportunity.created') {
                $title = 'أُنشئت الفرصة';
                $icon = 'user-plus';
            } elseif ($log->action === 'opportunity.status') {
                $title = __('messages.leads.status_changed_to').' «'.
                    OpportunityService::stageLabel($log->new_values['new'] ?? $log->old_values['new'] ?? '').'»';
                $icon = 'kanban';
            } elseif ($log->action === 'inquiry.created') {
                $directionKey = ($log->new_values['direction'] ?? 'in') === 'out' ? 'direction_out' : 'direction_in';
                $title = __('messages.leads.inquiry_created').' — '.
                    __('messages.leads.channels.'.($log->new_values['channel'] ?? 'other')).' ('.
                    __('messages.leads.'.$directionKey).')';
                $icon = ($log->new_values['direction'] ?? 'in') === 'out' ? 'send' : 'inbox';
            } elseif ($log->action === 'opportunity.updated') {
                $title = 'تعديل بيانات الفرصة';
                $icon = 'edit';
            } elseif ($log->action === 'visit.scheduled') {
                $title = __('messages.visits.scheduled_event');
                $icon = 'visit';
            } elseif ($log->action === 'visit.completed') {
                $title = __('messages.visits.completed_event').' — '.
                    VisitService::resultLabel($log->new_values['result'] ?? $log->old_values['result'] ?? '');
                $icon = 'check';
            } elseif ($log->action === 'visit.cancelled') {
                $title = __('messages.visits.cancelled_event');
                $icon = 'ticket';
            }

            $events[] = [
                'title' => $title,
                'by' => $log->user_id ? $log->user?->name : null,
                'at' => $log->created_at,
                'icon' => $icon,
            ];
        }

        // الاستفسارات نفسها أحداث تُعرض في النشاط (M02 S06 T2)
        foreach ($opportunity->inquiries as $inquiry) {
            $events[] = [
                'title' => __("messages.leads.direction_{$inquiry->direction}").' — '.$inquiry->channel_label,
                'by' => $inquiry->sender?->name,
                'at' => $inquiry->sent_at ?? $inquiry->created_at,
                'icon' => $inquiry->direction === 'out' ? 'send' : 'inbox',
                'preview' => mb_substr($inquiry->content, 0, 90),
            ];
        }

        usort($events, fn ($a, $b) => $b['at']->timestamp <=> $a['at']->timestamp);

        return $events;
    }

    /* ------------------------------------------------------------------ */
    /* تحديث البيانات + الحالة */
    /* ------------------------------------------------------------------ */

    public function update(Request $request, Opportunity $opportunity): RedirectResponse
    {
        if ($opportunity->organization_id !== $request->user()->organization_id || ! $this->canAccessRecord($request, $opportunity)) {
            return $this->denyRecord();
        }

        if (($request->input('assigned_to') ?? '') === '') {
            $request->merge(['assigned_to' => null]);
        }

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['nullable', 'string', 'max:60'],
            'english_name' => ['nullable', 'string', 'max:80'],
            'birth_date' => ['nullable', 'date'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:120'],
            'guardian_name' => ['nullable', 'string', 'max:80'],
            'guardian_relation' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string'],
            'assigned_to' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where('organization_id', $request->user()->organization_id),
            ],
        ]);

        $this->opportunities->update($request->user(), $opportunity, $data);

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.leads.status_updated')]);
    }

    public function status(Request $request, Opportunity $opportunity): RedirectResponse
    {
        if ($opportunity->organization_id !== $request->user()->organization_id || ! $this->canAccessRecord($request, $opportunity)) {
            return $this->denyRecord();
        }

        $validator = Validator::make($request->all(), [
            'status' => ['required', Rule::in(OpportunityService::validStages())],
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->with('sf_toast', ['type' => 'error', 'message' => __('messages.leads.status_updated').' ✗']);
        }

        $this->opportunities->transition($request->user(), $opportunity, $validator->validated()['status']);

        return back()->with('sf_toast', [
            'type' => 'success',
            'message' => __('messages.leads.status_changed_to').' «'.OpportunityService::stageLabel($validator->validated()['status']).'»',
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* الاستفسارات */
    /* ------------------------------------------------------------------ */

    public function storeInquiry(Request $request, Opportunity $opportunity): RedirectResponse
    {
        if ($opportunity->organization_id !== $request->user()->organization_id || ! $this->canAccessRecord($request, $opportunity)) {
            return $this->denyRecord();
        }

        $validator = Validator::make($request->all(), [
            'channel' => ['required', Rule::in(config('schoolfinder.opportunity.channels'))],
            'direction' => ['required', Rule::in(['in', 'out'])],
            'content' => ['required', 'string', 'min:1', 'max:2000'],
            'status' => ['nullable', Rule::in(config('schoolfinder.opportunity.inquiry_statuses'))],
        ]);

        if ($validator->fails()) {
            return back()
                ->withErrors([...$validator->errors()->toArray(), 'inquiry_form' => collect($validator->errors()->all())->implode(' • ')])
                ->withInput();
        }

        $this->opportunities->addInquiry($request->user(), $opportunity, $validator->validated());

        return redirect()->route('leads.show', ['opportunity' => $opportunity, 'tab' => 'inquiries'])
            ->with('sf_toast', ['type' => 'success', 'message' => __('messages.leads.inquiry_created')]);
    }
}
