<?php

namespace Tests\Feature\M02;

use App\Exceptions\DomainRuleViolation;
use App\Exceptions\ErrorCode;
use App\Models\Application;
use App\Models\Opportunity;
use App\Services\ApplicationService;
use App\Services\OpportunityService;
use App\Services\TaskService;
use Tests\Feature\Api\ApiTestCase;

/** C-1 / C-2 — مرحلة CRM ونتيجة الفرصة على مستوى الخدمة. */
class CrmStageAndOutcomeTest extends ApiTestCase
{
    private function svc(): OpportunityService
    {
        return app(OpportunityService::class);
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

    public function test_new_leads_start_new_and_open(): void
    {
        $lead = $this->svc()->create($this->primaryAdmin(), [
            'branch_id' => $this->branch()->id,
            'first_name' => 'سارة',
            'phone' => '0501112222',
            'source' => 'whatsapp',
        ]);

        $this->assertSame('new', $lead->crm_stage);
        $this->assertSame('open', $lead->outcome);
        $this->assertSame('new', $lead->status, 'legacy status remains');
        $this->assertNull($lead->academic_year_id, 'C-2: incomplete lead allowed');
        $this->assertFalse(OpportunityService::completeness($lead)['complete']);
        $this->assertSame(['grade'], OpportunityService::completeness($lead)['missing']);
    }

    public function test_manual_stage_moves_forward_only_and_audits(): void
    {
        $lead = $this->freshOpportunity();
        $admin = $this->primaryAdmin();

        $lead = $this->svc()->changeStage($admin, $lead, 'qualified');
        $this->assertSame('qualified', $lead->crm_stage);
        $this->assertSame('contacted', $lead->status, 'legacy status follows forward');

        $this->assertRule(ErrorCode::INVALID_STAGE_TRANSITION, fn () => $this->svc()->changeStage($admin, $lead, 'contacted'));
        $this->assertRule(ErrorCode::INVALID_STAGE_TRANSITION, fn () => $this->svc()->changeStage($admin, $lead, 'ready'));
        $this->assertRule(ErrorCode::INVALID_STAGE_TRANSITION, fn () => $this->svc()->changeStage($admin, $lead, 'converted'));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'opportunity.stage_changed',
            'entity_id' => (string) $lead->id,
            'module' => 'M02',
        ]);
    }

    public function test_visit_booked_stage_does_not_imply_ready(): void
    {
        $lead = $this->svc()->changeStage($this->primaryAdmin(), $this->freshOpportunity(), 'visit_booked');

        $this->assertSame('visit_booked', $lead->crm_stage);
        $this->assertNull($lead->ready_at);
    }

    public function test_completed_visit_does_not_advance_crm_stage(): void
    {
        [$visit, $lead] = $this->visit(['scheduled_at' => now()->subHour()]);

        app(\App\Services\VisitService::class)->complete($this->primaryAdmin(), $visit, ['result' => 'attended']);

        $lead->refresh();
        $this->assertSame('visit', $lead->status, 'legacy status still follows the visit (M03 unchanged)');
        $this->assertSame('new', $lead->crm_stage, 'a visit never makes a lead qualified, visit_booked or ready by itself');
        $this->assertNull($lead->ready_at);
    }

    public function test_ready_requires_year_and_grade(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->freshOpportunity();
        $lead->forceFill(['academic_year_id' => null, 'grade' => null])->save();

        $this->assertRule(ErrorCode::READY_REQUIRES_ACADEMIC_YEAR, fn () => $this->svc()->markReady($admin, $lead->fresh()));

        $lead->forceFill(['academic_year_id' => $this->year()->id])->save();
        $this->assertRule(ErrorCode::READY_REQUIREMENTS_MISSING, fn () => $this->svc()->markReady($admin, $lead->fresh()));

        $lead->forceFill(['academic_year_id' => $this->year()->id, 'grade' => 'الأول الابتدائي'])->save();
        $ready = $this->svc()->markReady($admin, $lead->fresh());

        $this->assertSame('ready', $ready->crm_stage);
        $this->assertNotNull($ready->ready_at);
        $this->assertSame($admin->id, (int) $ready->ready_by);
    }

    public function test_converted_only_through_application_creation(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->freshOpportunity();

        $app = app(ApplicationService::class)->createDraft($admin, [
            'opportunity_id' => $lead->id,
            'academic_year_id' => $lead->academic_year_id,
        ]);

        $lead->refresh();
        $this->assertInstanceOf(Application::class, $app);
        $this->assertSame('converted', $lead->crm_stage);
        $this->assertSame('open', $lead->outcome, 'conversion does not close the lead');
    }

    public function test_close_requires_reason_and_reopen_restores_without_duplicates(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->svc()->changeStage($admin, $this->freshOpportunity(), 'contacted');
        $count = Opportunity::count();

        $this->assertRule(ErrorCode::CLOSE_REASON_REQUIRED, fn () => $this->svc()->close($admin, $lead, '  '));

        $closed = $this->svc()->close($admin, $lead, 'اختار مدرسة أخرى');
        $this->assertSame('closed', $closed->outcome);
        $this->assertSame('rejected', $closed->status);
        $this->assertSame('contacted', $closed->crm_stage, 'stage kept on close');
        $this->assertSame('اختار مدرسة أخرى', $closed->close_reason);

        $this->assertRule(ErrorCode::OPPORTUNITY_CLOSED, fn () => $this->svc()->changeStage($admin, $closed, 'qualified'));

        $open = $this->svc()->reopen($admin, $closed);
        $this->assertSame('open', $open->outcome);
        $this->assertSame('contacted', $open->status, 'legacy status restored');
        $this->assertNull($open->close_reason);
        $this->assertSame($count, Opportunity::count(), 'reopen does not duplicate');

        $this->assertRule(ErrorCode::OPPORTUNITY_NOT_CLOSED, fn () => $this->svc()->reopen($admin, $open));

        foreach (['opportunity.closed', 'opportunity.reopened'] as $action) {
            $this->assertDatabaseHas('audit_logs', ['action' => $action, 'entity_id' => (string) $lead->id]);
        }
    }

    public function test_close_blocked_while_tasks_are_open(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->svc()->assign($admin, $this->freshOpportunity(), $admin->id);
        $task = app(TaskService::class)->create($admin, $lead, ['title' => 'اتصال', 'due_at' => now()->addDay()]);

        $this->assertRule(ErrorCode::OPPORTUNITY_HAS_OPEN_TASKS, fn () => $this->svc()->close($admin, $lead->fresh(), 'سبب'));
        $this->assertRule(ErrorCode::OPPORTUNITY_HAS_OPEN_TASKS, fn () => $this->svc()->assign($admin, $lead->fresh(), null));

        app(TaskService::class)->complete($admin, $task, 'تم الاتصال');
        $this->assertSame('closed', $this->svc()->close($admin, $lead->fresh(), 'سبب')->outcome);
    }

    public function test_legacy_status_endpoint_keeps_crm_in_sync(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->freshOpportunity();

        $lead = $this->svc()->transition($admin, $lead, 'contacted');
        $this->assertSame('contacted', $lead->fresh()->crm_stage);

        $lead = $this->svc()->transition($admin, $lead->fresh(), 'rejected');
        $lead->refresh();
        $this->assertSame('closed', $lead->outcome);
        $this->assertSame(OpportunityService::LEGACY_CLOSE_REASON, $lead->close_reason);
        $this->assertSame(__('m02.outcome.legacy_reason'), $lead->close_reason_label);
    }

    public function test_legacy_applied_without_application_does_not_mark_converted(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->freshOpportunity(attrs: ['status' => 'visit']);
        $lead->forceFill(['crm_stage' => 'visit_booked'])->save();

        $lead = $this->svc()->transition($admin, $lead, 'applied');
        $this->assertSame('visit_booked', $lead->fresh()->crm_stage, 'converted needs a real application');
    }

    public function test_assign_rejects_users_of_other_orgs_and_only_if_unassigned_guards(): void
    {
        $admin = $this->primaryAdmin();
        $rival = $this->rivalTenant();
        $lead = $this->freshOpportunity();

        $this->assertRule(ErrorCode::INVALID_REFERENCE, fn () => $this->svc()->assign($admin, $lead, $rival['user']->id));

        $lead = $this->svc()->assign($admin, $lead, $admin->id);
        $other = $this->branchScopedUser([$this->branch()->id], ['m02.screen', 'm02.record']);
        $this->assertRule(ErrorCode::ALREADY_ASSIGNED, fn () => $this->svc()->assign($other, $lead, $other->id, onlyIfUnassigned: true));
    }

    public function test_duplicate_indicator_matches_same_branch_grade_phone_and_name(): void
    {
        $a = $this->freshOpportunity(attrs: ['phone' => '0590000001', 'first_name' => 'Lina']);
        $b = $this->freshOpportunity(attrs: ['phone' => '0590000001', 'first_name' => 'lina']);
        $c = $this->freshOpportunity(attrs: ['phone' => '0590000001', 'first_name' => 'Omar']);

        $dups = OpportunityService::potentialDuplicates([$a, $b, $c], $a->organization_id, [$a->branch_id]);

        $this->assertArrayHasKey($a->id, $dups);
        $this->assertArrayHasKey($b->id, $dups);
        $this->assertArrayNotHasKey($c->id, $dups);
        $this->assertSame([], OpportunityService::potentialDuplicates([$a, $b], $a->organization_id, []), 'empty branch scope never matches');
    }

    public function test_notes_are_stored_and_audited_without_body_copy(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->freshOpportunity();
        $note = $this->svc()->addNote($admin, $lead, 'نص سري');

        $this->assertDatabaseHas('opportunity_notes', ['id' => $note->id, 'opportunity_id' => $lead->id]);
        $log = \DB::table('audit_logs')->where('action', 'opportunity.note_added')->latest('id')->first();
        $this->assertStringNotContainsString('نص سري', (string) $log->new_values);
    }
}
