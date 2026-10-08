<?php

namespace Tests\Feature\M02;

use App\Exceptions\DomainRuleViolation;
use App\Exceptions\ErrorCode;
use App\Models\OpportunityTask;
use App\Services\OpportunityService;
use App\Services\TaskService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Api\ApiTestCase;

/** C-4 — مهام المتابعة. */
class TaskServiceTest extends ApiTestCase
{
    private function tasks(): TaskService
    {
        return app(TaskService::class);
    }

    private function assignedLead()
    {
        $admin = $this->primaryAdmin();

        return app(OpportunityService::class)->assign($admin, $this->freshOpportunity(), $admin->id);
    }

    private function assertRule(string $code, callable $fn): void
    {
        try {
            $fn();
            $this->fail("Expected {$code}");
        } catch (DomainRuleViolation $e) {
            $this->assertSame($code, $e->ruleCode);
        }
    }

    public function test_task_creation_requires_open_and_assigned_opportunity(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->freshOpportunity();

        $this->assertRule(ErrorCode::OPPORTUNITY_UNASSIGNED, fn () => $this->tasks()->create($admin, $lead, ['title' => 'x', 'due_at' => now()->addDay()]));

        $lead = app(OpportunityService::class)->assign($admin, $lead, $admin->id);
        app(OpportunityService::class)->close($admin, $lead, 'سبب');
        $this->assertRule(ErrorCode::OPPORTUNITY_CLOSED, fn () => $this->tasks()->create($admin, $lead->fresh(), ['title' => 'x', 'due_at' => now()->addDay()]));
    }

    public function test_task_assignee_is_the_opportunity_assignee(): void
    {
        $lead = $this->assignedLead();
        $task = $this->tasks()->create($this->primaryAdmin(), $lead, ['title' => 'اتصال', 'due_at' => now()->addDay(), 'assigned_to' => 999999]);

        $this->assertSame((int) $lead->assigned_to, (int) $task->assigned_to);
        $this->assertDatabaseHas('audit_logs', ['action' => 'task.created', 'entity_id' => (string) $task->id]);
    }

    public function test_complete_requires_result_postpone_and_cancel_require_reason(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->assignedLead();
        $task = $this->tasks()->create($admin, $lead, ['title' => 'اتصال', 'due_at' => now()->addHour()]);

        $this->assertRule(ErrorCode::TASK_RESULT_REQUIRED, fn () => $this->tasks()->complete($admin, $task, ''));
        $this->assertRule(ErrorCode::TASK_POSTPONE_REASON_REQUIRED, fn () => $this->tasks()->postpone($admin, $task, now()->addDays(2), ''));
        $this->assertRule(ErrorCode::TASK_CANCEL_REASON_REQUIRED, fn () => $this->tasks()->cancel($admin, $task, null));

        try {
            $this->tasks()->postpone($admin, $task, now()->subDay(), 'سبب');
            $this->fail('past due must be rejected');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('due_at', $e->errors());
        }

        $task = $this->tasks()->start($admin, $task);
        $this->assertSame('in_progress', $task->status);
        $this->assertRule(ErrorCode::INVALID_TASK_TRANSITION, fn () => $this->tasks()->start($admin, $task));

        $task = $this->tasks()->postpone($admin, $task, now()->addDays(3), 'ولي الأمر مسافر');
        $this->assertSame(1, (int) $task->postpone_count);

        $task = $this->tasks()->complete($admin, $task, 'تم الاتصال وحُجزت زيارة');
        $this->assertSame('done', $task->status);
        $this->assertSame([], TaskService::allowedActions($task));
        $this->assertRule(ErrorCode::INVALID_TASK_TRANSITION, fn () => $this->tasks()->cancel($admin, $task, 'x'));

        foreach (['task.started', 'task.postponed', 'task.completed'] as $action) {
            $this->assertDatabaseHas('audit_logs', ['action' => $action, 'entity_id' => (string) $task->id]);
        }
    }

    public function test_buckets_are_derived_and_postpone_keeps_total(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->assignedLead();
        $now = Carbon::parse('2026-10-07 10:00:00'); // Wednesday
        Carbon::setTestNow($now);

        $make = fn ($due) => OpportunityTask::create([
            'organization_id' => $lead->organization_id, 'opportunity_id' => $lead->id,
            'title' => 't', 'due_at' => $due, 'status' => 'open', 'assigned_to' => $admin->id, 'created_by' => $admin->id,
        ]);

        $overdue = $make($now->copy()->subHour());
        $today = $make($now->copy()->addHours(3));
        $week = $make($now->copy()->addDays(2));
        $later = $make($now->copy()->addDays(10));

        $this->assertSame('overdue', TaskService::bucket($overdue, $now));
        $this->assertSame('today', TaskService::bucket($today, $now));
        $this->assertSame('this_week', TaskService::bucket($week, $now));
        $this->assertSame('later', TaskService::bucket($later, $now));

        $count = fn ($b) => TaskService::whereBucket(TaskService::scoped($lead->organization_id, [$lead->branch_id]), $b, $now)->count();
        foreach (['overdue', 'today', 'this_week', 'later'] as $b) {
            $this->assertSame(1, $count($b), $b);
        }

        $this->tasks()->postpone($admin, $overdue, $now->copy()->addDays(10), 'سبب');
        $this->assertSame(0, $count('overdue'));
        $this->assertSame(2, $count('later'));
        $this->assertSame(4, TaskService::scoped($lead->organization_id, [$lead->branch_id])->whereIn('status', TaskService::activeStatuses())->count());

        $this->assertSame(0, TaskService::scoped($lead->organization_id, [])->count(), 'empty scope is fail-closed');
        Carbon::setTestNow();
    }

    public function test_tasks_follow_the_new_opportunity_assignee(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->assignedLead();
        $task = $this->tasks()->create($admin, $lead, ['title' => 'اتصال', 'due_at' => now()->addDay()]);
        $other = $this->branchScopedUser([$this->branch()->id], ['m02.screen', 'm02.record']);

        app(OpportunityService::class)->assign($admin, $lead, $other->id);

        $this->assertSame($other->id, (int) $task->fresh()->assigned_to);
        $this->assertDatabaseHas('audit_logs', ['action' => 'task.reassigned', 'entity_id' => (string) $task->id]);
    }

    public function test_no_automatic_task_closing_on_stage_change(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->assignedLead();
        $task = $this->tasks()->create($admin, $lead, ['title' => 'اتصال', 'due_at' => now()->addDay()]);

        app(OpportunityService::class)->changeStage($admin, $lead, 'visit_booked');

        $this->assertSame('open', $task->fresh()->status);
    }
}
