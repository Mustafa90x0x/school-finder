<?php

namespace App\Services;

use App\Exceptions\DomainRuleViolation;
use App\Exceptions\ErrorCode;
use App\Models\Opportunity;
use App\Models\OpportunityTask;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * C-4 — مهام المتابعة على الفرصة (PDF ص 6 و13).
 *
 * قواعد المرجع المطبّقة هنا:
 *  - المهمة تنتمي إلى فرصة، ومسؤولها هو مسؤول فرصتها (ولا يُحدَّد غيره).
 *  - لا تُنشأ مهمة على فرصة مغلقة ولا على فرصة غير مُسندة.
 *  - الإتمام يتطلب نتيجة مكتوبة؛ التأجيل والإلغاء يتطلبان سبباً.
 *  - المنجزة والملغاة تبقيان في السجل ولا تُحتسبان عملاً مستحقاً.
 *  - الدلاء الأربعة قيم مشتقة من due_at — التأجيل ينقل المهمة بينها ومجموع المفتوحة كما هو.
 *  - لا شيء يغلق المهام تلقائياً: لا إرسال الطلب ولا حجز الزيارة ولا تغيير المرحلة.
 */
class TaskService
{
    public function __construct(private AuditLogService $audit) {}

    /* ------------------------------------------------------------------ */
    /* المفردات والدلاء                                                     */
    /* ------------------------------------------------------------------ */

    public static function statuses(): array
    {
        return array_keys(config('schoolfinder.tasks.statuses', []));
    }

    /** الحالتان اللتان تُحتسبان عملاً مستحقاً. */
    public static function activeStatuses(): array
    {
        return array_keys(array_filter(config('schoolfinder.tasks.statuses', []), fn ($s) => (bool) ($s['active'] ?? false)));
    }

    public static function isActiveStatus(string $status): bool
    {
        return in_array($status, self::activeStatuses(), true);
    }

    public static function buckets(): array
    {
        return config('schoolfinder.tasks.buckets', ['overdue', 'today', 'this_week', 'later']);
    }

    /** يوم بداية الأسبوع من إعداد المؤسسة (S01 week_start)، الأحد افتراضياً. */
    public static function weekStartsOn(?Organization $organization): int
    {
        $value = $organization ? app(SettingService::class)->get($organization, 'week_start') : 'sun';

        return match ($value) {
            'sat' => Carbon::SATURDAY,
            'mon' => Carbon::MONDAY,
            default => Carbon::SUNDAY,
        };
    }

    /**
     * حدود الدلاء لحظة الحساب.
     *
     * @return array{now: Carbon, end_of_day: Carbon, end_of_week: Carbon}
     */
    public static function bounds(?Carbon $now = null, int $weekStartsOn = Carbon::SUNDAY): array
    {
        $now = ($now ?? now())->copy();
        $endOfDay = $now->copy()->endOfDay();
        $endOfWeek = $now->copy()->startOfWeek($weekStartsOn)->addDays(6)->endOfDay();

        return ['now' => $now, 'end_of_day' => $endOfDay, 'end_of_week' => $endOfWeek];
    }

    /** دلو المهمة النشطة، أو null للمنجزة والملغاة. */
    public static function bucket(OpportunityTask $task, ?Carbon $now = null, int $weekStartsOn = Carbon::SUNDAY): ?string
    {
        if (! $task->isActive() || $task->due_at === null) {
            return null;
        }

        $b = self::bounds($now, $weekStartsOn);

        return match (true) {
            $task->due_at->lt($b['now']) => 'overdue',
            $task->due_at->lte($b['end_of_day']) => 'today',
            $task->due_at->lte($b['end_of_week']) => 'this_week',
            default => 'later',
        };
    }

    /** الشرط نفسه في SQL — للعدّادات والقوائم دون تحميل الصفوف. */
    public static function whereBucket(Builder $query, string $bucket, ?Carbon $now = null, int $weekStartsOn = Carbon::SUNDAY): Builder
    {
        $b = self::bounds($now, $weekStartsOn);
        $query->whereIn('opportunity_tasks.status', self::activeStatuses());

        return match ($bucket) {
            'overdue' => $query->where('opportunity_tasks.due_at', '<', $b['now']),
            'today' => $query->whereBetween('opportunity_tasks.due_at', [$b['now'], $b['end_of_day']]),
            'this_week' => $query->where('opportunity_tasks.due_at', '>', $b['end_of_day'])->where('opportunity_tasks.due_at', '<=', $b['end_of_week']),
            'later' => $query->where('opportunity_tasks.due_at', '>', $b['end_of_week']),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /**
     * مهام المؤسسة ضمن نطاق الفروع — النطاق يمر عبر فرصة المهمة (لا عمود فرع على المهمة).
     *
     * @param  array<int, int>  $branchIds
     */
    public static function scoped(int $organizationId, array $branchIds): Builder
    {
        return OpportunityTask::query()
            ->where('opportunity_tasks.organization_id', $organizationId)
            ->whereHas('opportunity', fn (Builder $q) => $branchIds
                ? $q->whereIn('branch_id', $branchIds)
                : $q->whereRaw('1 = 0'));
    }

    /* ------------------------------------------------------------------ */
    /* الإجراءات                                                           */
    /* ------------------------------------------------------------------ */

    /** سبب منع إنشاء مهمة على الفرصة الآن، أو null. */
    public function creationBlocker(Opportunity $opportunity): ?string
    {
        if ($opportunity->isClosed()) {
            return ErrorCode::OPPORTUNITY_CLOSED;
        }

        if ($opportunity->assigned_to === null) {
            return ErrorCode::OPPORTUNITY_UNASSIGNED;
        }

        return null;
    }

    public function create(User $user, Opportunity $opportunity, array $data): OpportunityTask
    {
        $code = $this->creationBlocker($opportunity);

        if ($code !== null) {
            throw DomainRuleViolation::make($code, ['opportunity_id' => __('api.errors.'.$code)]);
        }

        $task = OpportunityTask::create([
            'organization_id' => $opportunity->organization_id,
            'opportunity_id' => $opportunity->id,
            'title' => $data['title'],
            'notes' => $data['notes'] ?? null,
            'due_at' => Carbon::parse($data['due_at']),
            'status' => 'open',
            // مسؤول المهمة هو مسؤول فرصتها — لا يُقبل غيره من المُدخلات.
            'assigned_to' => $opportunity->assigned_to,
            'created_by' => $user->id,
        ]);

        $opportunity->forceFill(['last_activity_at' => now()])->save();

        $this->log($user, $task, 'task.created', null, [
            'title' => $task->title,
            'due_at' => $task->due_at->toIso8601String(),
            'assigned_to' => $task->assigned_to,
        ]);

        return $task;
    }

    public function start(User $user, OpportunityTask $task): OpportunityTask
    {
        if ($task->status !== 'open') {
            $this->invalid($task->status === 'in_progress' ? 'm02.task.already_started' : null);
        }

        $task->forceFill(['status' => 'in_progress', 'started_at' => now()])->save();

        $this->log($user, $task, 'task.started', ['status' => 'open'], ['status' => 'in_progress']);

        return $task->fresh();
    }

    public function complete(User $user, OpportunityTask $task, ?string $result): OpportunityTask
    {
        $this->assertActive($task);

        $result = trim((string) $result);
        if ($result === '') {
            throw DomainRuleViolation::make(ErrorCode::TASK_RESULT_REQUIRED, ['result' => __('api.errors.task_result_required')], 422);
        }

        $old = $task->status;
        $task->forceFill([
            'status' => 'done',
            'result' => $result,
            'completed_at' => now(),
            'completed_by' => $user->id,
        ])->save();

        $this->log($user, $task, 'task.completed', ['status' => $old], ['status' => 'done', 'result' => $result]);

        return $task->fresh();
    }

    public function postpone(User $user, OpportunityTask $task, mixed $dueAt, ?string $reason): OpportunityTask
    {
        $this->assertActive($task);

        $reason = trim((string) $reason);
        if ($reason === '') {
            throw DomainRuleViolation::make(ErrorCode::TASK_POSTPONE_REASON_REQUIRED, ['postpone_reason' => __('api.errors.task_postpone_reason_required')], 422);
        }

        $newDue = $dueAt ? Carbon::parse($dueAt) : null;
        if ($newDue === null || $newDue->lte(now())) {
            throw ValidationException::withMessages(['due_at' => __('m02.task.due_must_be_future')]);
        }

        $old = $task->due_at?->toIso8601String();
        $task->forceFill([
            'due_at' => $newDue,
            'postponed_at' => now(),
            'postpone_reason' => $reason,
            'postpone_count' => $task->postpone_count + 1,
        ])->save();

        $this->log($user, $task, 'task.postponed', ['due_at' => $old], ['due_at' => $newDue->toIso8601String(), 'reason' => $reason]);

        return $task->fresh();
    }

    public function cancel(User $user, OpportunityTask $task, ?string $reason): OpportunityTask
    {
        $this->assertActive($task);

        $reason = trim((string) $reason);
        if ($reason === '') {
            throw DomainRuleViolation::make(ErrorCode::TASK_CANCEL_REASON_REQUIRED, ['cancel_reason' => __('api.errors.task_cancel_reason_required')], 422);
        }

        $old = $task->status;
        $task->forceFill(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => $reason])->save();

        $this->log($user, $task, 'task.cancelled', ['status' => $old], ['status' => 'cancelled', 'reason' => $reason]);

        return $task->fresh();
    }

    /** المهام النشطة تتبع مسؤول فرصتها بعد تغييره (OpportunityService::assign). */
    public function followOpportunityAssignee(User $user, Opportunity $opportunity): void
    {
        $tasks = $opportunity->tasks()
            ->whereIn('status', self::activeStatuses())
            ->where(fn ($q) => $q->whereNull('assigned_to')->orWhere('assigned_to', '!=', $opportunity->assigned_to))
            ->get();

        foreach ($tasks as $task) {
            $old = $task->assigned_to;
            $task->forceFill(['assigned_to' => $opportunity->assigned_to])->save();
            $this->log($user, $task, 'task.reassigned', ['assigned_to' => $old], ['assigned_to' => $opportunity->assigned_to]);
        }
    }

    /** الإجراءات الممكنة الآن على المهمة — للواجهة والـ API، من القواعد نفسها. */
    public static function allowedActions(OpportunityTask $task): array
    {
        return match ($task->status) {
            'open' => ['start', 'complete', 'postpone', 'cancel'],
            'in_progress' => ['complete', 'postpone', 'cancel'],
            default => [],
        };
    }

    /* ------------------------------------------------------------------ */

    private function assertActive(OpportunityTask $task): void
    {
        if (! $task->isActive()) {
            $this->invalid();
        }
    }

    private function invalid(?string $messageKey = null): never
    {
        throw DomainRuleViolation::make(ErrorCode::INVALID_TASK_TRANSITION, [
            'status' => __($messageKey ?? 'api.errors.invalid_task_transition'),
        ]);
    }

    private function log(User $user, OpportunityTask $task, string $action, ?array $old, ?array $new): void
    {
        $this->audit->log(
            $action,
            'M02',
            $task->getMorphClass(),
            $task->id,
            $old,
            ($new ?? []) + ['opportunity_id' => $task->opportunity_id],
            $user->id,
            $user->organization_id,
        );
    }
}
