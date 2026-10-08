<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\DeliveryLog;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Models\Visit;
use App\Services\LeadListService;
use App\Services\PermissionScopeService;
use App\Services\SettingService;
use App\Services\TaskService;
use App\Services\VisitAvailabilityService;
use App\Services\VisitService;
use App\Support\VisitPresenter;
use App\Support\VisitSessionLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M03 S03 تفاصيل الزيارة + إجراءات الموعد من القائمة والتفاصيل:
 * تسجيل الحضور · لم يحضر · النتيجة · إعادة الجدولة · التعديل · فترات التوافر.
 *
 * كل إجراء: (1) الموعد من مؤسسة المستخدم وداخل نطاق فروعه، (2) صلاحية m03.record —
 * الشاشة وحدها لا تكفي للكتابة، (3) القاعدة في VisitService؛ خرقها يعود بالسبب إلى الشاشة نفسها.
 */
class VisitActionController extends Controller
{
    public function __construct(
        private VisitService $visits,
        private VisitAvailabilityService $availability,
    ) {}

    /* ------------------------------------------------------------------ */
    /* البوابة                                                              */
    /* ------------------------------------------------------------------ */

    private function inScope(Request $request, Visit $visit): bool
    {
        $user = $request->user();

        return $visit->organization_id === $user->organization_id
            && (PermissionScopeService::coversAllBranches($user, $user->organization_id)
                || in_array((int) $visit->branch_id, array_map('intval', PermissionScopeService::branchScope($user, $user->organization_id) ?? []), true));
    }

    private function denyScope(): Response
    {
        return response()->view('errors.permission', [
            'module' => 'M03', 'requiredPermission' => 'm03.record', 'record' => true, 'outOfScope' => true,
        ], 403);
    }

    /** null = مسموح بالكتابة؛ وإلا استجابة المنع. */
    private function gate(Request $request, Visit $visit): ?Response
    {
        if (! $this->inScope($request, $visit)) {
            return $this->denyScope();
        }

        if (! PermissionScopeService::can($request->user(), 'M03', 'record')) {
            return response()->view('errors.permission', ['module' => 'M03', 'requiredPermission' => 'm03.record'], 403);
        }

        return null;
    }

    private function attempt(callable $action, string $message, string $log): RedirectResponse
    {
        try {
            $action();
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors(), 'm03')->withInput()
                ->with('sf_toast', ['type' => 'error', 'message' => collect($e->errors())->flatten()->first()]);
        }

        VisitSessionLog::push($log);

        return back()->with('sf_toast', ['type' => 'success', 'message' => $message]);
    }

    /* ------------------------------------------------------------------ */
    /* S03 تفاصيل الزيارة                                                    */
    /* ------------------------------------------------------------------ */

    public function show(Request $request, Visit $visit, SettingService $settings): View|Response
    {
        if (! $this->inScope($request, $visit)) {
            return response()->view('visits.show_denied', [], 403);
        }

        $visit->load(['opportunity.branch', 'opportunity.academicYear', 'opportunity.applications', 'branch', 'responsible', 'outcomeRecorder', 'canceller']);
        $user = $request->user();
        $organization = $user->organization;
        $opportunity = $visit->opportunity;

        $history = AuditLog::query()
            ->where('entity_type', $visit->getMorphClass())
            ->where('entity_id', (string) $visit->id)
            ->with('user')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        // التذكير: قالب «تذكير بالزيارة» المعتمد والمفعّل، والتوقيت من S05 المعتمد، وآخر تسليم مسجّل في M12.
        $templates = MessageTemplate::where('organization_id', $user->organization_id)
            ->where('scenario', 'visit_reminder')->where('is_active', true)->where('is_approved', true)->get();
        $lastDelivery = $templates->isEmpty() ? null : DeliveryLog::where('organization_id', $user->organization_id)
            ->where('opportunity_id', $visit->opportunity_id)
            ->whereIn('template_id', $templates->pluck('id'))
            ->where('created_at', '>=', $visit->created_at)
            ->latest('id')->first();

        $taskBlocker = $opportunity ? app(TaskService::class)->creationBlocker($opportunity) : null;
        $applicationBlocker = $opportunity ? LeadListService::startApplicationBlocker($opportunity, PermissionScopeService::can($user, 'M04', 'record')) : null;

        return view('visits.show', [
            'visit' => $visit,
            'opportunity' => $opportunity,
            'actions' => VisitService::actionStates($visit),
            'canWrite' => PermissionScopeService::can($user, 'M03', 'record'),
            'canTask' => PermissionScopeService::can($user, 'M02', 'record'),
            'canApply' => PermissionScopeService::can($user, 'M04', 'record'),
            'taskBlocker' => $taskBlocker ? __('api.errors.'.$taskBlocker) : null,
            'applicationBlocker' => $applicationBlocker,
            'history' => $history,
            'templates' => $templates,
            'lastDelivery' => $lastDelivery,
            'reminderMinutes' => $organization && $settings->adopted($organization, 'reminder_lead_min') ? (int) $settings->get($organization, 'reminder_lead_min') : null,
            'tzLabel' => VisitController::timezoneLabelFor($organization, $settings),
            'team' => User::where('organization_id', $user->organization_id)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'when' => VisitPresenter::when($visit->scheduled_at),
            'started' => now()->gte($visit->scheduled_at),
            'ended' => now()->gte($visit->ends_at),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* الإجراءات                                                            */
    /* ------------------------------------------------------------------ */

    public function attend(Request $request, Visit $visit): Response
    {
        if ($deny = $this->gate($request, $visit)) {
            return $deny;
        }

        $data = $request->validateWithBag('m03', [
            'outcome_notes' => ['nullable', 'string', 'max:2000'],
        ], [], (array) __('m03.attributes'));

        return $this->attempt(
            fn () => $this->visits->attend($request->user(), $visit, $data['outcome_notes'] ?? null),
            __('m03.flash.attended'),
            __('m03.log.attended', ['no' => $visit->reference, 'from' => $visit->display_status_label]),
        );
    }

    public function noShow(Request $request, Visit $visit): Response
    {
        if ($deny = $this->gate($request, $visit)) {
            return $deny;
        }

        return $this->attempt(
            fn () => $this->visits->noShow($request->user(), $visit),
            __('messages.visits.marked_no_show'),
            __('m03.log.no_show', ['no' => $visit->reference, 'from' => $visit->display_status_label, 'when' => VisitPresenter::when($visit->scheduled_at)]),
        );
    }

    public function outcome(Request $request, Visit $visit): Response
    {
        if ($deny = $this->gate($request, $visit)) {
            return $deny;
        }

        $data = $request->validateWithBag('m03', [
            'outcome_notes' => ['required', 'string', 'max:2000'],
        ], [], (array) __('m03.attributes'));

        return $this->attempt(
            fn () => $this->visits->recordOutcome($request->user(), $visit, $data['outcome_notes']),
            __('m03.flash.outcome'),
            __('m03.log.outcome', ['no' => $visit->reference]),
        );
    }

    public function reschedule(Request $request, Visit $visit): Response
    {
        if ($deny = $this->gate($request, $visit)) {
            return $deny;
        }

        $data = $request->validateWithBag('m03', [
            'scheduled_at' => ['required', 'date_format:Y-m-d H:i'],
        ], [], (array) __('m03.attributes'));

        $from = VisitPresenter::when($visit->scheduled_at);
        $to = VisitPresenter::when(Carbon::parse($data['scheduled_at']));

        return $this->attempt(
            fn () => $this->visits->reschedule($request->user(), $visit, $data['scheduled_at']),
            __('m03.flash.rescheduled'),
            __('m03.log.rescheduled', ['no' => $visit->reference, 'from' => $from, 'to' => $to, 'status' => $visit->display_status_label]),
        );
    }

    public function update(Request $request, Visit $visit): Response
    {
        if ($deny = $this->gate($request, $visit)) {
            return $deny;
        }

        $user = $request->user();
        $data = $request->validateWithBag('m03', [
            'type' => ['required', Rule::in(VisitService::types())],
            'responsible_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('organization_id', $user->organization_id)->where('is_active', true)],
            'expected_attendees' => ['nullable', 'integer', 'min:1', 'max:20'],
            'location' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'version' => ['nullable', 'string', 'max:40'],
        ], [], (array) __('m03.attributes'));

        try {
            $this->visits->updateDetails($user, $visit, collect($data)->except('version')->all(), $data['version'] ?? null);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors(), 'm03')->withInput()
                ->with('sf_toast', ['type' => 'error', 'message' => collect($e->errors())->flatten()->first()]);
        }

        VisitSessionLog::push(__('m03.log.updated', ['no' => $visit->reference]));

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('m03.flash.updated')]);
    }

    /**
     * فترات اليوم من التوافر لإعادة الجدولة (JSON للحوار): كل فترة متاحة أو ممنوعة بسببها.
     */
    public function slots(Request $request, Visit $visit): JsonResponse|Response
    {
        if (! $this->inScope($request, $visit)) {
            return $this->denyScope();
        }

        $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $date = Carbon::createFromFormat('Y-m-d', $request->query('date'))->startOfDay();

        if (! $visit->branch || ! $this->availability->isConfigured($visit->branch)) {
            return response()->json(['configured' => false, 'slots' => [], 'message' => __('m03.reschedule.not_configured')]);
        }

        return response()->json([
            'configured' => true,
            'slots' => $this->availability->slots($visit->branch, $date, (int) $visit->duration_minutes, $visit->responsible_id, $visit->id),
            'message' => $this->availability->hoursOn($visit->branch, $date) ? null : __('m03.reschedule.day_closed'),
        ]);
    }
}
