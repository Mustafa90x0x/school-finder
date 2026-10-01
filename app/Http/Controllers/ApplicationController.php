<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Interview;
use App\Models\Opportunity;
use App\Models\User;
use App\Services\ApplicationService;
use App\Services\PermissionScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ApplicationController extends Controller
{
    public function __construct(private ApplicationService $applications) {}

    /* ------------------------------------------------------------------ */
    /* نطاق السجل */
    /* ------------------------------------------------------------------ */

    private function canAccessRecord(Request $request, Application $application): bool
    {
        $user = $request->user();

        if (PermissionScopeService::coversAllBranches($user, $user->organization_id)) {
            return true;
        }

        return in_array($application->branch_id, PermissionScopeService::branchScope($user, $user->organization_id), true);
    }

    private function denyRecord(): Response
    {
        return response()->view('errors.permission', [
            'module' => 'M04',
            'requiredPermission' => 'm04.record',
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

        $base = Application::query()
            ->where('organization_id', $orgId)
            ->where(function ($q) use ($branchIds) {
                return $branchIds ? $q->whereIn('branch_id', $branchIds) : $q->whereRaw('1 = 0');
            });

        $active = fn ($q) => $q->whereNotIn('status', ApplicationService::terminalStatuses());

        $counts = [
            'all' => (clone $base)->count(),
            'active' => (clone $base)->where(fn ($q) => $active($q))->count(),
            'documents' => (clone $base)->whereIn('status', ['docs_review', 'evaluation'])->count(),
            'interviews' => (clone $base)->where('status', 'interview')->count(),
            'decisions' => (clone $base)->where('status', 'decision')->count(),
            'enrolled' => (clone $base)->where('status', 'enrolled')->count(),
            'pending_docs' => ApplicationDocument::query()
                ->whereIn('application_id', (clone $base)->pluck('id'))
                ->where('status', 'missing')
                ->where('required', true)
                ->count(),
        ];

        $hasFilters = $search !== '' || $branchId || $status || $yearId;
        $activeTab = in_array($tab, ['active', 'documents', 'interviews', 'decisions', 'enrolled'], true) ? $tab : 'all';

        $applications = (clone $base)
            ->with(['branch', 'academicYear', 'opportunity', 'assignee'])
            ->withCount(['documents' => fn ($q) => $q->where('required', true)->where('status', '!=', 'approved')])
            ->when($search !== '', fn ($q) => $q->where(fn ($qq) => $qq->where('first_name', 'like', '%'.$search.'%')
                ->orWhere('last_name', 'like', '%'.$search.'%')
                ->orWhere('phone', 'like', '%'.$search.'%')
                ->orWhere('guardian_name', 'like', '%'.$search.'%')
            ))
            ->when($branchId && in_array($branchId, $branchIds, true), fn ($q) => $q->where('branch_id', $branchId))
            ->when($status && in_array($status, ApplicationService::validStatuses(), true), fn ($q) => $q->where('status', $status))
            ->when($yearId, fn ($q) => $q->where('academic_year_id', $yearId))
            ->when($activeTab !== 'all', fn ($q) => match ($activeTab) {
                'active' => $active($q),
                'documents' => $q->whereIn('status', ['docs_review', 'evaluation']),
                'interviews' => $q->where('status', 'interview'),
                'decisions' => $q->where('status', 'decision'),
                'enrolled' => $q->where('status', 'enrolled'),
                default => $q,
            })
            ->orderByDesc('last_activity_at')
            ->paginate(12)
            ->withQueryString();

        return view('applications.index', [
            'tab' => $tab,
            'activeTab' => $activeTab,
            'counts' => $counts,
            'applications' => $applications,
            'search' => $search,
            'branches' => $branchIds ? Branch::whereIn('id', $branchIds)->orderBy('sort')->get() : collect(),
            'years' => AcademicYear::where('organization_id', $orgId)->orderByDesc('sort')->get(),
            'statuses' => ApplicationService::pipelineStatuses(),
            'hasFilters' => $hasFilters,
            'filterBranch' => $branchId,
            'filterStatus' => $status,
            'filterYear' => $yearId,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* إنشاء مسودة (من تبويب التقديم في ملف العميل) */
    /* ------------------------------------------------------------------ */

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $branchIds = $this->scopeBranches($request);

        $data = $request->validate([
            'opportunity_id' => ['required', 'integer'],
            'academic_year_id' => ['required', 'integer'],
        ]);

        $opportunity = Opportunity::where('organization_id', $user->organization_id)->find($data['opportunity_id']);
        if (! $opportunity || ! in_array($opportunity->branch_id, $branchIds, true)) {
            return back()->withErrors(['opportunity_id' => __('validation.exists', ['attribute' => 'opportunity'])]);
        }

        if (! AcademicYear::where('organization_id', $user->organization_id)->whereKey($data['academic_year_id'])->exists()) {
            return back()->withErrors(['academic_year_id' => __('validation.exists', ['attribute' => __('messages.applications.field_year')])]);
        }

        $application = $this->applications->createDraft($user, $data);

        return redirect()
            ->route('applications.show', $application)
            ->with('sf_toast', ['type' => 'success', 'message' => __('messages.applications.creation_success').' «'.$application->full_name.'»']);
    }

    /* ------------------------------------------------------------------ */
    /* ملف الطلب (5 تبويبات) */
    /* ------------------------------------------------------------------ */

    public function show(Request $request, Application $application): View|Response
    {
        if ($application->organization_id !== $request->user()->organization_id || ! $this->canAccessRecord($request, $application)) {
            return $this->denyRecord();
        }

        $tab = in_array($request->query('tab', 'overview'), ['overview', 'documents', 'evaluation', 'interviews', 'decision'], true)
            ? $request->query('tab', 'overview')
            : 'overview';

        $application->load([
            'branch',
            'academicYear',
            'opportunity.branch',
            'opportunity.inquiries',
            'assignee',
            'decisionMaker',
            'documents',
            'interviews.interviewer',
        ]);

        $events = $this->activityEvents($application);

        return view('applications.show', [
            'application' => $application,
            'tab' => $tab,
            'events' => $events,
            'statuses' => ApplicationService::pipelineStatuses(),
            'decisionTypes' => config('schoolfinder.application.decision_types'),
            'years' => AcademicYear::where('organization_id', $request->user()->organization_id)->orderByDesc('sort')->get(),
            'assignees' => User::where('organization_id', $request->user()->organization_id)->where('is_active', true)->orderBy('name')->get(),
            'interviewers' => User::where('organization_id', $request->user()->organization_id)->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    private function activityEvents(Application $application): array
    {
        $logs = AuditLog::query()
            ->where(fn ($q) => $q->where(fn ($qq) => $qq->where('entity_type', $application->getMorphClass())->where('entity_id', (string) $application->id))
                ->orWhere(fn ($qq) => $qq->where('entity_type', (new ApplicationDocument)->getMorphClass())
                    ->whereIn('entity_id', $application->documents()->pluck('id')->map(fn ($id) => (string) $id)))
                ->orWhere(fn ($qq) => $qq->where('entity_type', (new Interview)->getMorphClass())
                    ->whereIn('entity_id', $application->interviews()->pluck('id')->map(fn ($id) => (string) $id)))
            )
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        $events = [];

        foreach ($logs as $log) {
            $type = 'system';
            $icon = 'refresh';
            $title = $log->action;

            if ($log->action === 'application.created') {
                $title = __('messages.applications.created_event');
                $icon = 'document';
            } elseif ($log->action === 'application.status') {
                $title = __('messages.applications.status_changed_to').' «'.
                    ApplicationService::statusLabel($log->new_values['new'] ?? $log->old_values['new'] ?? '').'»';
                $icon = 'kanban';
            } elseif ($log->action === 'application.decision') {
                $key = $log->new_values['decision_type'] ?? '';
                $title = __('messages.applications.decision_recorded').' — '.ApplicationService::decisionLabel($key);
                $icon = 'check';
            } elseif ($log->action === 'application.document') {
                $title = __('messages.applications.document_event');
                $icon = 'document-text';
            } elseif ($log->action === 'interview.scheduled') {
                $title = __('messages.applications.interview_scheduled_event');
                $icon = 'calendar';
            } elseif ($log->action === 'application.updated') {
                $title = __('messages.applications.updated_event');
                $icon = 'edit';
            }

            $events[] = [
                'title' => $title,
                'by' => $log->user_id ? $log->user?->name : null,
                'at' => $log->created_at,
                'icon' => $icon,
            ];
        }

        usort($events, fn ($a, $b) => $b['at']->timestamp <=> $a['at']->timestamp);

        return $events;
    }

    /* ------------------------------------------------------------------ */
    /* تحديث البيانات + الحالة */
    /* ------------------------------------------------------------------ */

    public function update(Request $request, Application $application): RedirectResponse
    {
        if ($application->organization_id !== $request->user()->organization_id || ! $this->canAccessRecord($request, $application)) {
            return $this->denyRecord();
        }

        if (($request->input('assigned_to') ?? '') === '') {
            $request->merge(['assigned_to' => null]);
        }

        $data = $request->validate([
            'grade' => ['nullable', 'string', 'max:40'],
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

        $this->applications->update($request->user(), $application, $data);

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.applications.status_updated')]);
    }

    public function status(Request $request, Application $application): RedirectResponse
    {
        if ($application->organization_id !== $request->user()->organization_id || ! $this->canAccessRecord($request, $application)) {
            return $this->denyRecord();
        }

        $validator = Validator::make($request->all(), [
            'status' => ['required', Rule::in(ApplicationService::validStatuses())],
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->with('sf_toast', ['type' => 'error', 'message' => __('messages.applications.status_updated').' ✗']);
        }

        $this->applications->transition($request->user(), $application, $validator->validated()['status']);

        return back()->with('sf_toast', [
            'type' => 'success',
            'message' => __('messages.applications.status_changed_to').' «'.ApplicationService::statusLabel($validator->validated()['status']).'»',
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* القرار */
    /* ------------------------------------------------------------------ */

    public function decision(Request $request, Application $application): RedirectResponse
    {
        if ($application->organization_id !== $request->user()->organization_id || ! $this->canAccessRecord($request, $application)) {
            return $this->denyRecord();
        }

        $validator = Validator::make($request->all(), [
            'decision_type' => ['required', Rule::in(config('schoolfinder.application.decision_types'))],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'decision_form' => collect($validator->errors()->all())->implode(' • ')]);
        }

        $this->applications->recordDecision($request->user(), $application, $validator->validated());

        return redirect()->route('applications.show', ['application' => $application, 'tab' => 'decision'])
            ->with('sf_toast', ['type' => 'success', 'message' => __('messages.applications.decision_recorded')]);
    }

    /* ------------------------------------------------------------------ */
    /* المقابلات */
    /* ------------------------------------------------------------------ */

    public function storeInterview(Request $request, Application $application): RedirectResponse
    {
        if ($application->organization_id !== $request->user()->organization_id || ! $this->canAccessRecord($request, $application)) {
            return $this->denyRecord();
        }

        $validator = Validator::make($request->all(), [
            'scheduled_at' => ['required', 'date', 'after:now'],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:480'],
            'location' => ['nullable', 'string', 'max:120'],
            'interviewer_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where('organization_id', $request->user()->organization_id),
            ],
            'notes' => ['nullable', 'string'],
        ]);

        if ($validator->fails()) {
            return back()
                ->withErrors([...$validator->errors()->toArray(), 'interview_form' => collect($validator->errors()->all())->implode(' • ')])
                ->withInput();
        }

        $this->applications->scheduleInterview($request->user(), $application, $validator->validated());

        return redirect()->route('applications.show', ['application' => $application, 'tab' => 'interviews'])
            ->with('sf_toast', ['type' => 'success', 'message' => __('messages.applications.interview_scheduled')]);
    }

    /* ------------------------------------------------------------------ */
    /* المستندات */
    /* ------------------------------------------------------------------ */

    public function setDocument(Request $request, Application $application, ApplicationDocument $document): RedirectResponse
    {
        if ($application->organization_id !== $request->user()->organization_id || ! $this->canAccessRecord($request, $application)) {
            return $this->denyRecord();
        }

        if ($document->application_id !== $application->id) {
            abort(404);
        }

        $validator = Validator::make($request->all(), [
            'status' => ['required', Rule::in(['missing', 'submitted', 'approved'])],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'document_form' => collect($validator->errors()->all())->implode(' • ')]);
        }

        $this->applications->setDocumentStatus($request->user(), $application, $document, $validator->validated()['status']);

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.applications.document_updated')]);
    }
}
