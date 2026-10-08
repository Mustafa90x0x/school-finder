<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\ApiEnvelope;
use App\Http\Resources\InquiryResource;
use App\Http\Resources\OpportunityResource;
use App\Http\Resources\Refs;
use App\Http\Resources\TaskResource;
use App\Models\Inquiry;
use App\Models\Opportunity;
use App\Models\OpportunityTask;
use App\Services\ApplicationService;
use App\Services\InquiryService;
use App\Services\LeadListService;
use App\Services\OpportunityService;
use App\Services\ReportService;
use App\Services\TaskService;
use App\Support\ReportFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * M02 Phase 2 — نقاط /api/v1 الجديدة لـ CRM والمهام ومعالجة الاستفسارات (مضافة؛ لا تغيّر نقطة قائمة).
 *
 * كل نقطة: الفرصة من مؤسسة المستخدم وداخل نطاق فروعه (authorizeRecord: 404 لمؤسسة أخرى، 403 خارج النطاق)،
 * الكتابة تتطلب m02.record (assertLevel)، والمهمة/الاستفسار يتبع الفرصة نفسها — لا يُوثق بالمعرّف وحده.
 * خرق قاعدة عمل = DomainRuleViolation ⇐ 409/422 بكود آلي (ErrorCode) في errors[].code.
 */
class LeadCrmController extends ApiController
{
    public function __construct(
        private readonly OpportunityService $opportunities,
        private readonly TaskService $tasks,
        private readonly InquiryService $inquiries,
    ) {}

    private function findLead(Request $request, int $id): Opportunity
    {
        $lead = Opportunity::find($id);
        $this->authorizeRecord($request, $lead, 'M02', 'lead');

        return $lead;
    }

    private function leadPayload(Request $request, Opportunity $lead): JsonResponse
    {
        $fresh = $lead->fresh()->load(['branch', 'academicYear', 'assignee']);

        return ApiEnvelope::item(OpportunityResource::make($fresh), [
            'allowed_crm_stages' => $this->opportunities->allowedCrmStages($fresh),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* شاشات الموديول                                                       */
    /* ------------------------------------------------------------------ */

    /** GET /leads/overview — PDF ص 2: المؤشرات الأربعة و«يحتاج انتباهك». */
    public function overview(Request $request): JsonResponse
    {
        $orgId = $this->organizationId($request);
        $branchIds = $this->scopedBranchIds($request);
        $attention = LeadListService::attention($orgId, $branchIds, 5);

        return ApiEnvelope::item([
            'kpis' => LeadListService::overviewKpis($orgId, $branchIds),
            'attention' => [
                'no_reply' => [
                    'count' => $attention['no_reply']['count'],
                    'items' => InquiryResource::collection($attention['no_reply']['items'])->resolve($request),
                ],
                'unconfirmed_visits' => [
                    'count' => $attention['unconfirmed_visits']['count'],
                    'items' => $attention['unconfirmed_visits']['items']->map(fn ($v) => [
                        'id' => (int) $v->id,
                        'opportunity_id' => (int) $v->opportunity_id,
                        'scheduled_at' => $v->scheduled_at?->toIso8601String(),
                    ])->all(),
                ],
                'ready' => [
                    'count' => $attention['ready']['count'],
                    'items' => OpportunityResource::collection($attention['ready']['items'])->resolve($request),
                ],
                'overdue_tasks' => [
                    'count' => $attention['overdue_tasks']['count'],
                    'items' => TaskResource::collection($attention['overdue_tasks']['items'])->resolve($request),
                ],
            ],
        ]);
    }

    /** GET /leads/tasks — PDF ص 6: المهام بعروضها ودلائها وعدّاداتها ولوحة القواعد. */
    public function tasksIndex(Request $request): JsonResponse
    {
        $data = $request->validate([
            'view' => ['nullable', Rule::in(['open', 'overdue', 'today', 'this_week', 'later', 'done', 'cancelled', 'all'])],
            'assigned_to' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer'],
        ]);

        $orgId = $this->organizationId($request);
        $branchIds = $this->scopedBranchIds($request);

        if (($data['branch_id'] ?? null) !== null && ! in_array((int) $data['branch_id'], $branchIds, true)) {
            $this->failFilter('branch_id');
        }

        $weekStart = TaskService::weekStartsOn($request->user()->organization);
        $scoped = TaskService::scoped($orgId, $branchIds)
            ->when(($data['assigned_to'] ?? null) !== null, fn (Builder $q) => $q->where('opportunity_tasks.assigned_to', (int) $data['assigned_to']))
            ->when(($data['branch_id'] ?? null) !== null, fn (Builder $q) => $q->whereHas('opportunity', fn (Builder $o) => $o->where('branch_id', (int) $data['branch_id'])));

        $view = $data['view'] ?? 'open';
        $tasks = LeadListService::taskListQuery(LeadListService::applyTaskView(clone $scoped, $view, null, $weekStart))
            ->paginate($this->perPage($request))
            ->withQueryString();

        return ApiEnvelope::paginated($tasks, TaskResource::collection($tasks), [
            'view' => $view,
            'counters' => LeadListService::taskCounters(clone $scoped, null, $weekStart),
            'rules' => LeadListService::taskRuleCounters($orgId, $branchIds),
        ]);
    }

    /** GET /leads/campaign-results — PDF ص 7 (ReportService؛ الإسناد [ ] معلّق ولا يُخترع). */
    public function campaignResults(Request $request): JsonResponse
    {
        $result = app(ReportService::class)->campaignResults(
            ReportFilter::make($this->organizationId($request), $this->scopedBranchIds($request)),
        );
        $result['computed_at'] = $result['computed_at']->toIso8601String();

        return ApiEnvelope::item($result);
    }

    /* ------------------------------------------------------------------ */
    /* الفرصة: المرحلة · الجاهزية · النتيجة · الإسناد · الملاحظات            */
    /* ------------------------------------------------------------------ */

    /** POST /leads/{id}/stage — تغيير مرحلة CRM يدوياً (للأمام فقط). */
    public function stage(Request $request, int $id): JsonResponse
    {
        $lead = $this->findLead($request, $id);
        $this->assertLevel($request, 'M02');
        $data = $request->validate(['crm_stage' => ['required', Rule::in(OpportunityService::crmStageKeys())]]);

        $this->opportunities->changeStage($request->user(), $lead, $data['crm_stage']);

        return $this->leadPayload($request, $lead);
    }

    /** POST /leads/{id}/ready */
    public function ready(Request $request, int $id): JsonResponse
    {
        $lead = $this->findLead($request, $id);
        $this->assertLevel($request, 'M02');
        $this->opportunities->markReady($request->user(), $lead);

        return $this->leadPayload($request, $lead);
    }

    /** POST /leads/{id}/close — السبب إلزامي (CLOSE_REASON_REQUIRED). */
    public function close(Request $request, int $id): JsonResponse
    {
        $lead = $this->findLead($request, $id);
        $this->assertLevel($request, 'M02');
        $data = $request->validate(['close_reason' => ['nullable', 'string', 'max:500']]);

        $this->opportunities->close($request->user(), $lead, $data['close_reason'] ?? null);

        return $this->leadPayload($request, $lead);
    }

    /** POST /leads/{id}/reopen */
    public function reopen(Request $request, int $id): JsonResponse
    {
        $lead = $this->findLead($request, $id);
        $this->assertLevel($request, 'M02');
        $this->opportunities->reopen($request->user(), $lead);

        return $this->leadPayload($request, $lead);
    }

    /** POST /leads/{id}/assign — assigned_to عضو نشط في المؤسسة أو null. */
    public function assign(Request $request, int $id): JsonResponse
    {
        $lead = $this->findLead($request, $id);
        $this->assertLevel($request, 'M02');
        $data = $request->validate(['assigned_to' => ['present', 'nullable', 'integer']]);

        $this->opportunities->assign($request->user(), $lead, $data['assigned_to'] !== null ? (int) $data['assigned_to'] : null);

        return $this->leadPayload($request, $lead);
    }

    /** POST /leads/{id}/assign-me — لا يسلب فرصة مُسندة لغيره (ALREADY_ASSIGNED). */
    public function assignMe(Request $request, int $id): JsonResponse
    {
        $lead = $this->findLead($request, $id);
        $this->assertLevel($request, 'M02');
        $this->opportunities->assign($request->user(), $lead, (int) $request->user()->id, onlyIfUnassigned: true);

        return $this->leadPayload($request, $lead);
    }

    /** GET /leads/{id}/notes */
    public function notes(Request $request, int $id): JsonResponse
    {
        $lead = $this->findLead($request, $id);

        return ApiEnvelope::item($lead->internalNotes()->with('author')->get()->map(fn ($n) => [
            'id' => (int) $n->id,
            'body' => $n->body,
            'author' => Refs::user($n->author),
            'created_at' => $n->created_at?->toIso8601String(),
        ])->all());
    }

    /** POST /leads/{id}/notes */
    public function storeNote(Request $request, int $id): JsonResponse
    {
        $lead = $this->findLead($request, $id);
        $this->assertLevel($request, 'M02');
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);

        $note = $this->opportunities->addNote($request->user(), $lead, $data['body']);
        $note->load('author');

        return ApiEnvelope::created([
            'id' => (int) $note->id,
            'body' => $note->body,
            'author' => Refs::user($note->author),
            'created_at' => $note->created_at?->toIso8601String(),
        ]);
    }

    /**
     * POST /leads/{id}/application/start — «بدء طلب» من الفرصة (PDF ص 9): «جاهز للتقديم» وبلا طلب قائم،
     * ثم ApplicationService::createDraft كما هي (العام مطلوب، طلب واحد لكل عام). يتطلب m04.record.
     */
    public function startApplication(Request $request, int $id, ApplicationService $applications): JsonResponse
    {
        $lead = $this->findLead($request, $id);
        $this->assertLevel($request, 'M04');
        $lead->load('applications');

        if (($why = LeadListService::startApplicationBlocker($lead, true)) !== null) {
            throw \App\Exceptions\DomainRuleViolation::make(
                $lead->applications->isNotEmpty() ? \App\Exceptions\ErrorCode::ONE_APPLICATION_PER_YEAR
                    : ($lead->isClosed() ? \App\Exceptions\ErrorCode::OPPORTUNITY_CLOSED : \App\Exceptions\ErrorCode::APPLICATION_REQUIRES_READY),
                ['opportunity_id' => $why],
            );
        }

        $application = $applications->createDraft($request->user(), [
            'opportunity_id' => $lead->id,
            'academic_year_id' => $lead->academic_year_id,
        ]);

        return ApiEnvelope::created(\App\Http\Resources\ApplicationBriefResource::make($application->load(['branch', 'academicYear'])));
    }

    /* ------------------------------------------------------------------ */
    /* المهام                                                               */
    /* ------------------------------------------------------------------ */

    private function findTask(Opportunity $lead, int $taskId): OpportunityTask
    {
        $task = OpportunityTask::where('opportunity_id', $lead->id)
            ->where('organization_id', $lead->organization_id)
            ->find($taskId);

        if ($task === null) {
            throw \App\Exceptions\ApiException::notFound(\App\Exceptions\ErrorCode::NOT_FOUND, ['resource' => 'task', 'module' => 'M02']);
        }

        return $task;
    }

    /** GET /leads/{id}/tasks */
    public function leadTasks(Request $request, int $id): JsonResponse
    {
        $lead = $this->findLead($request, $id);

        return ApiEnvelope::item(TaskResource::collection($lead->tasks()->with('assignee')->get())->resolve($request));
    }

    /** POST /leads/{id}/tasks — مسؤولها مسؤول الفرصة (لا يُقبل assigned_to من الطلب). */
    public function storeTask(Request $request, int $id): JsonResponse
    {
        $lead = $this->findLead($request, $id);
        $this->assertLevel($request, 'M02');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'due_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $task = $this->tasks->create($request->user(), $lead, $data);

        return ApiEnvelope::created(TaskResource::make($task->load('assignee')));
    }

    /** POST /leads/{id}/tasks/{task}/{action} — start · complete(result) · postpone(due_at, postpone_reason) · cancel(cancel_reason). */
    public function taskAction(Request $request, int $id, int $task, string $action): JsonResponse
    {
        $lead = $this->findLead($request, $id);
        $this->assertLevel($request, 'M02');
        $task = $this->findTask($lead, $task);
        $user = $request->user();

        $data = $request->validate(match ($action) {
            'complete' => ['result' => ['nullable', 'string', 'max:2000']],
            'postpone' => ['due_at' => ['required', 'date'], 'postpone_reason' => ['nullable', 'string', 'max:500']],
            'cancel' => ['cancel_reason' => ['nullable', 'string', 'max:500']],
            default => [],
        });

        $task = match ($action) {
            'start' => $this->tasks->start($user, $task),
            'complete' => $this->tasks->complete($user, $task, $data['result'] ?? null),
            'postpone' => $this->tasks->postpone($user, $task, $data['due_at'], $data['postpone_reason'] ?? null),
            'cancel' => $this->tasks->cancel($user, $task, $data['cancel_reason'] ?? null),
        };

        return ApiEnvelope::item(TaskResource::make($task->load('assignee')));
    }

    /* ------------------------------------------------------------------ */
    /* معالجة الاستفسارات                                                   */
    /* ------------------------------------------------------------------ */

    /** POST /leads/{id}/inquiries/{inquiry}/{action} — assign · assign-me · start · reply · close · reopen. */
    public function inquiryAction(Request $request, int $id, int $inquiry, string $action): JsonResponse
    {
        $lead = $this->findLead($request, $id);
        $this->assertLevel($request, 'M02');
        $root = Inquiry::where('opportunity_id', $lead->id)->where('organization_id', $lead->organization_id)->find($inquiry);

        if ($root === null) {
            throw \App\Exceptions\ApiException::notFound(\App\Exceptions\ErrorCode::NOT_FOUND, ['resource' => 'inquiry', 'module' => 'M02']);
        }

        $user = $request->user();
        $data = $request->validate(match ($action) {
            'assign' => ['assigned_to' => ['present', 'nullable', 'integer']],
            'reply' => [
                'content' => ['required', 'string', 'max:2000'],
                'channel' => ['nullable', Rule::in(config('schoolfinder.opportunity.channels'))],
                'status' => ['nullable', Rule::in(InquiryService::deliveryStatuses())],
            ],
            default => [],
        });

        $reply = null;
        match ($action) {
            'assign-me' => $this->inquiries->assign($user, $root, (int) $user->id, onlyIfUnassigned: true),
            'assign' => $this->inquiries->assign($user, $root, $data['assigned_to'] !== null ? (int) $data['assigned_to'] : null),
            'start' => $this->inquiries->start($user, $root),
            'reply' => $reply = $this->inquiries->recordReply($user, $root, $data),
            'close' => $this->inquiries->close($user, $root),
            'reopen' => $this->inquiries->reopen($user, $root),
        };

        $fresh = $root->fresh()->load(['assignee', 'messages', 'sender']);
        $meta = $reply ? ['reply' => InquiryResource::make($reply->load('sender'))->resolve($request)] : [];

        return ApiEnvelope::item(InquiryResource::make($fresh), $meta);
    }
}
