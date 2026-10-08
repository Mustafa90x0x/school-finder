<?php

namespace Tests\Feature\M02;

use App\Models\Branch;
use App\Models\Inquiry;
use App\Models\OpportunityTask;
use App\Services\OpportunityService;
use App\Services\TaskService;
use Tests\Feature\Api\ApiTestCase;

/** M02 Phase 2 — نقاط /api/v1 الجديدة: القواعد والأكواد والنطاق والصلاحية وتوافق الحقول القائمة. */
class LeadCrmApiTest extends ApiTestCase
{
    private function secondBranch(): Branch
    {
        return Branch::where('organization_id', $this->primaryOrg()->id)->orderBy('id')->skip(1)->firstOrFail();
    }

    public function test_show_keeps_legacy_fields_and_adds_crm_fields(): void
    {
        $lead = $this->freshOpportunity();

        $this->getJson("/api/v1/leads/{$lead->id}", $this->admin())
            ->assertOk()
            ->assertJsonPath('data.status', 'new')
            ->assertJsonStructure(['data' => [
                'id', 'status', 'status_label', 'status_order', 'is_terminal', 'grade', 'first_name', 'next_follow_up_at',
                'inquiries', 'applications', 'visits', 'activity', 'allowed_transitions',
                'crm_stage', 'crm_stage_label', 'outcome', 'close_reason', 'closed_at', 'ready_at', 'completeness',
                'tasks', 'notes', 'allowed_crm_stages', 'action_blockers', 'next_action',
            ]])
            ->assertJsonPath('data.crm_stage', 'new')
            ->assertJsonPath('data.outcome', 'open')
            ->assertJsonPath('data.completeness.complete', true);
    }

    public function test_incomplete_lead_can_be_created_and_completed_via_api(): void
    {
        $headers = $this->admin();
        $id = $this->postJson('/api/v1/leads', [
            'branch_id' => $this->branch()->id, 'first_name' => 'مريم', 'phone' => '0507770001', 'source' => 'phone',
        ], $headers)->assertCreated()
            ->assertJsonPath('data.academic_year_id', null)
            ->assertJsonPath('data.grade', null)
            ->assertJsonPath('data.completeness.complete', false)
            ->json('data.id');

        // «جاهز» بلا عام ⇐ READY_REQUIRES_ACADEMIC_YEAR
        $this->postJson("/api/v1/leads/{$id}/ready", [], $headers)
            ->assertStatus(409)->assertJsonPath('errors.0.code', 'ready_requires_academic_year');

        $this->patchJson("/api/v1/leads/{$id}", ['academic_year_id' => $this->year()->id, 'grade' => 'KG1'], $headers)
            ->assertOk()->assertJsonPath('data.completeness.complete', true);

        $this->postJson("/api/v1/leads/{$id}/ready", [], $headers)
            ->assertOk()->assertJsonPath('data.crm_stage', 'ready');
    }

    public function test_stage_close_reopen_and_error_codes(): void
    {
        $headers = $this->admin();
        $lead = $this->freshOpportunity();

        $this->postJson("/api/v1/leads/{$lead->id}/stage", ['crm_stage' => 'qualified'], $headers)
            ->assertOk()->assertJsonPath('data.crm_stage', 'qualified')->assertJsonPath('data.status', 'contacted');
        $this->postJson("/api/v1/leads/{$lead->id}/stage", ['crm_stage' => 'new'], $headers)
            ->assertStatus(409)->assertJsonPath('errors.0.code', 'invalid_stage_transition');
        $this->postJson("/api/v1/leads/{$lead->id}/stage", ['crm_stage' => 'converted'], $headers)
            ->assertStatus(409)->assertJsonPath('errors.0.code', 'invalid_stage_transition');

        $this->postJson("/api/v1/leads/{$lead->id}/close", [], $headers)
            ->assertStatus(422)->assertJsonPath('errors.0.code', 'close_reason_required');
        $this->postJson("/api/v1/leads/{$lead->id}/close", ['close_reason' => 'اختار مدرسة أقرب'], $headers)
            ->assertOk()->assertJsonPath('data.outcome', 'closed')->assertJsonPath('data.status', 'rejected');
        $this->postJson("/api/v1/leads/{$lead->id}/stage", ['crm_stage' => 'visit_booked'], $headers)
            ->assertStatus(409)->assertJsonPath('errors.0.code', 'opportunity_closed');
        $this->postJson("/api/v1/leads/{$lead->id}/reopen", [], $headers)
            ->assertOk()->assertJsonPath('data.outcome', 'open')->assertJsonPath('data.status', 'contacted');
        $this->postJson("/api/v1/leads/{$lead->id}/reopen", [], $headers)
            ->assertStatus(409)->assertJsonPath('errors.0.code', 'opportunity_not_closed');
    }

    public function test_tasks_endpoints_enforce_rules(): void
    {
        $headers = $this->admin();
        $admin = $this->primaryAdmin();
        $lead = $this->freshOpportunity();

        $this->postJson("/api/v1/leads/{$lead->id}/tasks", ['title' => 'اتصال', 'due_at' => now()->addDay()->toIso8601String()], $headers)
            ->assertStatus(409)->assertJsonPath('errors.0.code', 'opportunity_unassigned');

        $this->postJson("/api/v1/leads/{$lead->id}/assign-me", [], $headers)->assertOk()->assertJsonPath('data.assigned_to', $admin->id);

        $taskId = $this->postJson("/api/v1/leads/{$lead->id}/tasks", ['title' => 'اتصال', 'due_at' => now()->addDay()->toIso8601String(), 'assigned_to' => 9999], $headers)
            ->assertCreated()->assertJsonPath('data.assigned_to', $admin->id)->assertJsonPath('data.status', 'open')
            ->json('data.id');
        $this->assertContains(OpportunityTask::find($taskId)->bucket, ['today', 'this_week', 'later']);

        $this->postJson("/api/v1/leads/{$lead->id}/close", ['close_reason' => 'x'], $headers)
            ->assertStatus(409)->assertJsonPath('errors.0.code', 'opportunity_has_open_tasks');

        $this->postJson("/api/v1/leads/{$lead->id}/tasks/{$taskId}/complete", [], $headers)
            ->assertStatus(422)->assertJsonPath('errors.0.code', 'task_result_required');
        $this->postJson("/api/v1/leads/{$lead->id}/tasks/{$taskId}/postpone", ['due_at' => now()->addDays(3)->toIso8601String()], $headers)
            ->assertStatus(422)->assertJsonPath('errors.0.code', 'task_postpone_reason_required');
        $this->postJson("/api/v1/leads/{$lead->id}/tasks/{$taskId}/cancel", [], $headers)
            ->assertStatus(422)->assertJsonPath('errors.0.code', 'task_cancel_reason_required');
        $this->postJson("/api/v1/leads/{$lead->id}/tasks/{$taskId}/start", [], $headers)
            ->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->postJson("/api/v1/leads/{$lead->id}/tasks/{$taskId}/complete", ['result' => 'تم'], $headers)
            ->assertOk()->assertJsonPath('data.status', 'done')->assertJsonPath('data.allowed_actions', []);
        $this->postJson("/api/v1/leads/{$lead->id}/tasks/{$taskId}/cancel", ['cancel_reason' => 'x'], $headers)
            ->assertStatus(409)->assertJsonPath('errors.0.code', 'invalid_task_transition');

        // مهمة فرصة أخرى عبر مسار هذه الفرصة ⇐ 404 (لا يُوثق بالمعرّف وحده).
        $other = app(OpportunityService::class)->assign($admin, $this->freshOpportunity(), $admin->id);
        $foreign = app(TaskService::class)->create($admin, $other, ['title' => 't', 'due_at' => now()->addDay()]);
        $this->postJson("/api/v1/leads/{$lead->id}/tasks/{$foreign->id}/start", [], $headers)->assertNotFound();

        $this->getJson('/api/v1/leads/tasks?view=all', $headers)->assertOk()
            ->assertJsonStructure(['data', 'meta' => ['counters' => ['open', 'overdue', 'today', 'this_week', 'later', 'done', 'cancelled', 'all'], 'rules']]);
    }

    public function test_inquiry_processing_endpoints(): void
    {
        $headers = $this->admin();
        $lead = $this->freshOpportunity();

        $rootId = $this->postJson("/api/v1/leads/{$lead->id}/inquiries", [
            'channel' => 'whatsapp', 'direction' => 'in', 'content' => 'سؤال', 'topic' => 'الرسوم',
        ], $headers)->assertCreated()
            ->assertJsonPath('data.processing_status', 'new')
            ->assertJsonPath('data.topic', 'الرسوم')
            ->assertJsonPath('data.waiting', 'us')
            ->assertJsonPath('data.status', 'submitted')
            ->json('data.id');

        $this->postJson("/api/v1/leads/{$lead->id}/inquiries/{$rootId}/reply", ['content' => 'رد'], $headers)
            ->assertStatus(409)->assertJsonPath('errors.0.code', 'inquiry_assignment_required');
        $this->postJson("/api/v1/leads/{$lead->id}/inquiries/{$rootId}/close", [], $headers)
            ->assertStatus(409)->assertJsonPath('errors.0.code', 'inquiry_reply_required');

        $this->postJson("/api/v1/leads/{$lead->id}/inquiries/{$rootId}/assign-me", [], $headers)->assertOk();
        $this->postJson("/api/v1/leads/{$lead->id}/inquiries/{$rootId}/reply", ['content' => 'رد', 'status' => 'failed'], $headers)
            ->assertOk()->assertJsonPath('data.processing_status', 'in_progress')
            ->assertJsonPath('data.delivery_failed', true)->assertJsonPath('data.waiting', 'us');
        $this->postJson("/api/v1/leads/{$lead->id}/inquiries/{$rootId}/reply", ['content' => 'رد ثانٍ'], $headers)
            ->assertOk()->assertJsonPath('data.processing_status', 'replied')->assertJsonPath('data.waiting', 'guardian');
        $this->postJson("/api/v1/leads/{$lead->id}/inquiries/{$rootId}/close", [], $headers)
            ->assertOk()->assertJsonPath('data.processing_status', 'closed');
        $this->postJson("/api/v1/leads/{$lead->id}/inquiries/{$rootId}/reopen", [], $headers)
            ->assertOk()->assertJsonPath('data.processing_status', 'in_progress');

        $this->getJson('/api/v1/leads?tab=inquiries&inquiry_view=in_progress', $headers)->assertOk()
            ->assertJsonStructure(['meta' => ['inquiry_counters' => ['open', 'new', 'in_progress', 'replied', 'closed', 'waiting_us', 'waiting_guardian']]]);
    }

    public function test_views_overview_campaign_results_and_invalid_filters(): void
    {
        $headers = $this->admin();

        $this->getJson('/api/v1/leads?view=ready', $headers)->assertOk()
            ->assertJsonStructure(['meta' => ['view_counts' => ['all', 'new', 'needs_follow_up', 'qualified', 'visit_booked', 'ready', 'converted', 'no_reply', 'overdue'], 'distribution']]);
        $this->getJson('/api/v1/leads?view=bogus', $headers)->assertUnprocessable();
        $this->getJson('/api/v1/leads?crm_stage=bogus', $headers)->assertUnprocessable();

        $this->getJson('/api/v1/leads/overview', $headers)->assertOk()
            ->assertJsonStructure(['data' => ['kpis' => ['new', 'needs_follow_up', 'upcoming_visits', 'ready'], 'attention' => ['no_reply', 'unconfirmed_visits', 'ready', 'overdue_tasks']]]);
        $this->getJson('/api/v1/leads/campaign-results', $headers)->assertOk()
            ->assertJsonStructure(['data' => ['rows', 'totals', 'quality', 'unattributed', 'attribution']])
            ->assertJsonPath('data.attribution.model_codified', false);
    }

    public function test_start_application_requires_ready_and_marks_converted(): void
    {
        $headers = $this->admin();
        $lead = $this->freshOpportunity();

        $this->postJson("/api/v1/leads/{$lead->id}/application/start", [], $headers)
            ->assertStatus(409)->assertJsonPath('errors.0.code', 'application_requires_ready');

        $this->postJson("/api/v1/leads/{$lead->id}/ready", [], $headers)->assertOk();
        $this->postJson("/api/v1/leads/{$lead->id}/application/start", [], $headers)->assertCreated();
        $this->assertSame('converted', $lead->fresh()->crm_stage);

        $this->postJson("/api/v1/leads/{$lead->id}/application/start", [], $headers)
            ->assertStatus(409)->assertJsonPath('errors.0.code', \App\Exceptions\ErrorCode::ONE_APPLICATION_PER_YEAR);
    }

    public function test_cross_tenant_is_404_and_cross_branch_is_403(): void
    {
        $rival = $this->rivalTenant();
        $rivalHeaders = $this->tokenFor($rival['user']);
        $lead = $this->freshOpportunity();

        foreach (['stage' => ['crm_stage' => 'contacted'], 'ready' => [], 'close' => ['close_reason' => 'x'], 'assign-me' => [], 'notes' => ['body' => 'x'], 'tasks' => ['title' => 't', 'due_at' => now()->addDay()->toIso8601String()]] as $path => $body) {
            $this->postJson("/api/v1/leads/{$lead->id}/{$path}", $body, $rivalHeaders)->assertNotFound();
        }

        $scoped = $this->branchScopedUser([$this->branch()->id], ['m02.screen', 'm02.record']);
        $outside = $this->freshOpportunity(attrs: ['branch_id' => $this->secondBranch()->id]);
        $this->postJson("/api/v1/leads/{$outside->id}/close", ['close_reason' => 'x'], $this->tokenFor($scoped))->assertForbidden();
        $this->assertSame('open', $outside->fresh()->outcome);

        $inquiry = Inquiry::create(['organization_id' => $outside->organization_id, 'opportunity_id' => $outside->id, 'channel' => 'sms', 'direction' => 'in', 'status' => 'submitted', 'content' => 'x', 'processing_status' => 'new']);
        $this->postJson("/api/v1/leads/{$outside->id}/inquiries/{$inquiry->id}/assign-me", [], $this->tokenFor($scoped))->assertForbidden();
    }

    public function test_screen_only_user_cannot_mutate(): void
    {
        $viewer = $this->branchScopedUser([$this->branch()->id], ['m02.screen']);
        $headers = $this->tokenFor($viewer);
        $lead = $this->freshOpportunity();

        $this->getJson("/api/v1/leads/{$lead->id}", $headers)->assertOk();
        $this->postJson("/api/v1/leads/{$lead->id}/stage", ['crm_stage' => 'contacted'], $headers)->assertForbidden();
        $this->postJson("/api/v1/leads/{$lead->id}/assign-me", [], $headers)->assertForbidden();
        $this->assertSame('new', $lead->fresh()->crm_stage);
    }
}
