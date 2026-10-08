<?php

namespace App\Http\Controllers;

use App\Models\Inquiry;
use App\Models\Opportunity;
use App\Models\OpportunityTask;
use App\Services\ApplicationService;
use App\Services\InquiryService;
use App\Services\LeadListService;
use App\Services\OpportunityService;
use App\Services\PermissionScopeService;
use App\Services\TaskService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * M02 (Phase 2) — إجراءات الويب على الفرصة ومهامها واستفساراتها.
 *
 * كل إجراء: (1) الفرصة من مؤسسة المستخدم وداخل نطاق فروعه، (2) صلاحية m02.record —
 * الشاشة وحدها لا تكفي للكتابة، (3) المهمة/الاستفسار يتبع الفرصة نفسها (لا يُوثق بالمعرّف وحده)،
 * (4) القاعدة في الخدمة؛ خرقها DomainRuleViolation (ValidationException) يعود بالخطأ إلى الشاشة.
 */
class LeadActionController extends Controller
{
    public function __construct(
        private OpportunityService $opportunities,
        private TaskService $tasks,
        private InquiryService $inquiries,
    ) {}

    /* ------------------------------------------------------------------ */
    /* البوابة                                                              */
    /* ------------------------------------------------------------------ */

    /** null = مسموح؛ وإلا استجابة المنع. */
    private function gate(Request $request, Opportunity $opportunity, string $module = 'M02'): ?Response
    {
        $user = $request->user();

        $inScope = $opportunity->organization_id === $user->organization_id
            && (PermissionScopeService::coversAllBranches($user, $user->organization_id)
                || in_array((int) $opportunity->branch_id, array_map('intval', PermissionScopeService::branchScope($user, $user->organization_id) ?? []), true));

        if (! $inScope) {
            return response()->view('errors.permission', [
                'module' => 'M02', 'requiredPermission' => 'm02.record', 'record' => true, 'outOfScope' => true,
            ], 403);
        }

        if (! PermissionScopeService::can($user, $module, 'record')) {
            return response()->view('errors.permission', [
                'module' => $module, 'requiredPermission' => PermissionScopeService::permissionKey($module, 'record'),
            ], 403);
        }

        return null;
    }

    private function done(string $message, ?Opportunity $opportunity = null, ?string $tab = null): RedirectResponse
    {
        $redirect = $tab && $opportunity
            ? redirect()->route('leads.show', ['opportunity' => $opportunity, 'tab' => $tab])
            : back();

        return $redirect->with('sf_toast', ['type' => 'success', 'message' => $message]);
    }

    /** تنفيذ القاعدة مع إعادة الخطأ إلى الشاشة نفسها (حقيبة m02 + رسالة عامة). */
    private function attempt(callable $action, string $message, ?Opportunity $opportunity = null, ?string $tab = null): RedirectResponse
    {
        try {
            $action();
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors(), 'm02')->withInput()
                ->with('sf_toast', ['type' => 'error', 'message' => collect($e->errors())->flatten()->first()]);
        }

        return $this->done($message, $opportunity, $tab);
    }

    private function taskOf(Opportunity $opportunity, OpportunityTask $task): OpportunityTask
    {
        abort_unless($task->opportunity_id === $opportunity->id && $task->organization_id === $opportunity->organization_id, 404);

        return $task;
    }

    private function threadOf(Opportunity $opportunity, Inquiry $inquiry): Inquiry
    {
        abort_unless($inquiry->opportunity_id === $opportunity->id && $inquiry->organization_id === $opportunity->organization_id, 404);

        return $inquiry;
    }

    /* ------------------------------------------------------------------ */
    /* الفرصة: المرحلة · الجاهزية · النتيجة · الإسناد · الملاحظات            */
    /* ------------------------------------------------------------------ */

    public function stage(Request $request, Opportunity $opportunity): Response
    {
        if ($deny = $this->gate($request, $opportunity)) {
            return $deny;
        }

        $data = $request->validateWithBag('m02', ['crm_stage' => ['required', Rule::in(OpportunityService::crmStageKeys())]]);

        return $this->attempt(
            fn () => $this->opportunities->changeStage($request->user(), $opportunity, $data['crm_stage']),
            __('m02.flash.stage_changed', ['stage' => OpportunityService::crmStageLabel($data['crm_stage'])]),
        );
    }

    public function ready(Request $request, Opportunity $opportunity): Response
    {
        if ($deny = $this->gate($request, $opportunity)) {
            return $deny;
        }

        return $this->attempt(fn () => $this->opportunities->markReady($request->user(), $opportunity), __('m02.flash.ready'));
    }

    public function close(Request $request, Opportunity $opportunity): Response
    {
        if ($deny = $this->gate($request, $opportunity)) {
            return $deny;
        }

        $data = $request->validateWithBag('m02', ['close_reason' => ['nullable', 'string', 'max:500']]);

        return $this->attempt(fn () => $this->opportunities->close($request->user(), $opportunity, $data['close_reason'] ?? null), __('m02.flash.closed'));
    }

    public function reopen(Request $request, Opportunity $opportunity): Response
    {
        if ($deny = $this->gate($request, $opportunity)) {
            return $deny;
        }

        return $this->attempt(fn () => $this->opportunities->reopen($request->user(), $opportunity), __('m02.flash.reopened'));
    }

    public function assign(Request $request, Opportunity $opportunity): Response
    {
        if ($deny = $this->gate($request, $opportunity)) {
            return $deny;
        }

        $data = $request->validateWithBag('m02', ['assigned_to' => ['nullable', 'integer']]);

        return $this->attempt(
            fn () => $this->opportunities->assign($request->user(), $opportunity, isset($data['assigned_to']) ? (int) $data['assigned_to'] : null),
            __('m02.flash.assigned'),
        );
    }

    /** «إسناد لي» — لا يسلب فرصة مُسندة لغيره (ALREADY_ASSIGNED). */
    public function assignMe(Request $request, Opportunity $opportunity): Response
    {
        if ($deny = $this->gate($request, $opportunity)) {
            return $deny;
        }

        return $this->attempt(
            fn () => $this->opportunities->assign($request->user(), $opportunity, $request->user()->id, onlyIfUnassigned: true),
            __('m02.flash.assigned_me'),
        );
    }

    public function note(Request $request, Opportunity $opportunity): Response
    {
        if ($deny = $this->gate($request, $opportunity)) {
            return $deny;
        }

        $data = $request->validateWithBag('m02', ['body' => ['required', 'string', 'max:2000']]);

        return $this->attempt(fn () => $this->opportunities->addNote($request->user(), $opportunity, $data['body']), __('m02.flash.note_added'));
    }

    /**
     * «بدء طلب» (ص 9): يُنشئ المسودة عبر ApplicationService ويبقى في ملف العميل.
     * يتطلب m04.record (الطلب كيان M04) وأن تكون الفرصة «جاهز للتقديم» بلا طلب قائم.
     */
    public function startApplication(Request $request, Opportunity $opportunity, ApplicationService $applications): Response
    {
        if ($deny = $this->gate($request, $opportunity, 'M04')) {
            return $deny;
        }

        $opportunity->loadMissing('applications');
        $blocker = LeadListService::startApplicationBlocker($opportunity, true);

        if ($blocker !== null) {
            return back()->withErrors(['application' => $blocker], 'm02')
                ->with('sf_toast', ['type' => 'error', 'message' => $blocker]);
        }

        return $this->attempt(fn () => $applications->createDraft($request->user(), [
                'opportunity_id' => $opportunity->id,
                'academic_year_id' => $opportunity->academic_year_id,
            ]), __('m02.flash.application_started'), $opportunity, 'application');
    }

    /* ------------------------------------------------------------------ */
    /* المهام (ص 6 و13)                                                     */
    /* ------------------------------------------------------------------ */

    public function storeTask(Request $request, Opportunity $opportunity): Response
    {
        if ($deny = $this->gate($request, $opportunity)) {
            return $deny;
        }

        $data = $request->validateWithBag('m02', [
            'title' => ['required', 'string', 'max:160'],
            'due_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [], __('m02.task.attributes'));

        return $this->attempt(fn () => $this->tasks->create($request->user(), $opportunity, $data), __('m02.flash.task_created'));
    }

    public function taskAction(Request $request, Opportunity $opportunity, OpportunityTask $task, string $action): Response
    {
        if ($deny = $this->gate($request, $opportunity)) {
            return $deny;
        }

        $task = $this->taskOf($opportunity, $task);
        $user = $request->user();

        $data = $request->validateWithBag('m02', match ($action) {
            'complete' => ['result' => ['nullable', 'string', 'max:2000']],
            'postpone' => ['due_at' => ['required', 'date'], 'postpone_reason' => ['nullable', 'string', 'max:500']],
            'cancel' => ['cancel_reason' => ['nullable', 'string', 'max:500']],
            default => [],
        }, [], __('m02.task.attributes'));

        return $this->attempt(fn () => match ($action) {
            'start' => $this->tasks->start($user, $task),
            'complete' => $this->tasks->complete($user, $task, $data['result'] ?? null),
            'postpone' => $this->tasks->postpone($user, $task, $data['due_at'], $data['postpone_reason'] ?? null),
            'cancel' => $this->tasks->cancel($user, $task, $data['cancel_reason'] ?? null),
        }, __('m02.flash.task_'.$action));
    }

    /* ------------------------------------------------------------------ */
    /* الاستفسارات (ص 5 و11)                                                */
    /* ------------------------------------------------------------------ */

    public function inquiryAction(Request $request, Opportunity $opportunity, Inquiry $inquiry, string $action): Response
    {
        if ($deny = $this->gate($request, $opportunity)) {
            return $deny;
        }

        $inquiry = $this->threadOf($opportunity, $inquiry);
        $user = $request->user();

        $data = $request->validateWithBag('m02', match ($action) {
            'assign' => ['assigned_to' => ['nullable', 'integer']],
            'reply' => [
                'content' => ['required', 'string', 'max:2000'],
                'channel' => ['nullable', Rule::in(config('schoolfinder.opportunity.channels'))],
                'status' => ['nullable', Rule::in(InquiryService::deliveryStatuses())],
            ],
            default => [],
        });

        return $this->attempt(fn () => match ($action) {
            'assign-me' => $this->inquiries->assign($user, $inquiry, $user->id, onlyIfUnassigned: true),
            'assign' => $this->inquiries->assign($user, $inquiry, isset($data['assigned_to']) ? (int) $data['assigned_to'] : null),
            'start' => $this->inquiries->start($user, $inquiry),
            'reply' => $this->inquiries->recordReply($user, $inquiry, $data),
            'close' => $this->inquiries->close($user, $inquiry),
            'reopen' => $this->inquiries->reopen($user, $inquiry),
        }, __('m02.flash.inquiry_'.str_replace('-', '_', $action)));
    }
}
