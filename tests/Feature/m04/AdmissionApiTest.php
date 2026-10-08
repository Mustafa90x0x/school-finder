<?php

namespace Tests\Feature\m04;

use App\Models\Branch;
use Tests\Feature\Api\ApiTestCase;

/** M04 — /api/v1/m04: الحالة المشتقة، الطوابير، والإجراءات بنفس قواعد الويب. */
class AdmissionApiTest extends ApiTestCase
{
    use M04Fixtures;

    public function test_state_endpoint_exposes_stage_actions_and_reasons(): void
    {
        $app = $this->m04App(['status' => 'submitted'], [[true, 'missing']]);

        $this->getJson("/api/v1/m04/applications/{$app->id}/state", $this->admin())
            ->assertOk()
            ->assertJsonPath('data.stage', 'needs_completion')
            ->assertJsonPath('data.documents.0.upload_state', 'missing')
            ->assertJsonPath('data.documents.0.actions.ask.ok', true)
            ->assertJsonPath('data.documents.0.actions.approve.ok', false)
            ->assertJsonStructure(['data' => ['reference', 'gaps', 'next_step', 'hold_state', 'enrollment_state', 'seats_consumed', 'actions' => ['decision', 'enrollment']]]);
    }

    public function test_queues_return_rows_view_counts_and_tab_counts(): void
    {
        $this->m04App(['status' => 'docs_review'], [[true, 'submitted']]);
        $this->m04ReadyForDecision();
        $headers = $this->admin();

        $this->getJson('/api/v1/m04/queues/documents?view=review', $headers)->assertOk()
            ->assertJsonPath('meta.view', 'review')->assertJsonPath('data.0.review_state', 'pending')
            ->assertJsonStructure(['meta' => ['view_counts' => ['all', 'review', 'await', 'replace', 'ok'], 'tab_counts', 'pagination']]);
        $this->getJson('/api/v1/m04/queues/decisions', $headers)->assertOk()->assertJsonPath('meta.view', 'ready');
        $this->getJson('/api/v1/m04/queues/assessments', $headers)->assertOk()->assertJsonStructure(['meta' => ['waiting_apps', 'ready_apps']]);
        $this->getJson('/api/v1/m04/queues/enrollment', $headers)->assertOk()->assertJsonStructure(['meta' => ['totals']]);
        $this->getJson('/api/v1/m04/queues/nope', $headers)->assertNotFound();
    }

    public function test_issue_and_revise_decision_with_versions_and_codes(): void
    {
        $app = $this->m04ReadyForDecision();
        $headers = $this->admin();

        $this->postJson("/api/v1/m04/applications/{$app->id}/decisions", ['decision_type' => 'accept'], $headers)->assertStatus(422);
        $this->postJson("/api/v1/m04/applications/{$app->id}/decisions", ['decision_type' => 'accept', 'reason' => 'استوفى'], $headers)
            ->assertOk()->assertJsonPath('data.decision_type', 'accept')->assertJsonPath('data.hold_state', 'active');
        $this->postJson("/api/v1/m04/applications/{$app->id}/decisions", ['decision_type' => 'reject', 'reason' => 'x'], $headers)
            ->assertStatus(409)->assertJsonPath('errors.0.code', 'm04_decision_blocked');
        $this->postJson("/api/v1/m04/applications/{$app->id}/decisions/revise", ['decision_type' => 'waitlist', 'reason' => 'إعادة نظر'], $headers)
            ->assertOk()->assertJsonPath('data.hold_state', 'released');
        $this->getJson("/api/v1/m04/applications/{$app->id}/decisions", $headers)->assertOk()
            ->assertJsonPath('data.0.version', 2)->assertJsonPath('data.1.version', 1)->assertJsonPath('data.0.reason', 'إعادة نظر');

        // الحقل القائم في مورد الطلب لم يتغير شكله.
        $this->getJson("/api/v1/applications/{$app->id}", $headers)->assertOk()->assertJsonPath('data.decision.type', 'waitlist');
    }

    public function test_document_review_and_assessment_flow_via_api(): void
    {
        $app = $this->m04App(['status' => 'docs_review'], [[true, 'submitted']]);
        $doc = $app->documents->first();
        $headers = $this->admin();

        $this->postJson("/api/v1/m04/applications/{$app->id}/documents/{$doc->id}/reject", [], $headers)->assertStatus(422);
        $this->postJson("/api/v1/m04/applications/{$app->id}/documents/{$doc->id}/approve", [], $headers)
            ->assertOk()->assertJsonPath('data.review_state', 'approved');
        $this->postJson("/api/v1/m04/applications/{$app->id}/documents/{$doc->id}/completion-requests", [], $headers)
            ->assertStatus(409)->assertJsonPath('errors.0.code', 'm04_document_not_missing');

        $this->postJson("/api/v1/m04/applications/{$app->id}/send-to-evaluation", [], $headers)->assertOk()->assertJsonPath('data.stage', 'in_eval');
        $rec = $this->postJson("/api/v1/m04/applications/{$app->id}/assessments", ['kind' => 'readiness', 'scheduled_at' => now()->addDay()->toIso8601String()], $headers)
            ->assertCreated()->assertJsonPath('data.state', 'scheduled')->json('data.id');
        $this->postJson("/api/v1/m04/applications/{$app->id}/assessments/{$rec}/result", ['outcome' => 'x', 'recommendation' => 'recommended'], $headers)
            ->assertStatus(409)->assertJsonPath('errors.0.code', 'm04_assessment_state');
        $this->postJson("/api/v1/m04/applications/{$app->id}/assessments/{$rec}/attendance", ['attended' => true], $headers)
            ->assertStatus(409)->assertJsonPath('errors.0.code', 'm04_assessment_state');
        $this->travel(2)->days();
        $this->postJson("/api/v1/m04/applications/{$app->id}/assessments/{$rec}/attendance", ['attended' => true], $headers)->assertOk()->assertJsonPath('data.state', 'in_progress');
        $this->postJson("/api/v1/m04/applications/{$app->id}/assessments/{$rec}/result", ['outcome' => 'مستوفٍ', 'recommendation' => 'recommended'], $headers)
            ->assertOk()->assertJsonPath('data.state', 'done');
        $this->getJson("/api/v1/m04/applications/{$app->id}/assessments", $headers)->assertOk()
            ->assertJsonPath('data.awaiting_components', ['parent_interview']);
    }

    public function test_hold_enroll_and_exception_via_api(): void
    {
        $app = $this->m04ReadyForDecision(['decision_type' => 'accept', 'decided_at' => now(), 'seat_hold_until' => now()->addDays(3)]);
        $headers = $this->admin();

        $this->postJson("/api/v1/m04/applications/{$app->id}/hold/release", ['reason' => 'لا رد'], $headers)->assertOk()->assertJsonPath('data.hold_state', 'released');
        $this->postJson("/api/v1/m04/applications/{$app->id}/enroll", [], $headers)->assertStatus(409)->assertJsonPath('errors.0.code', 'm04_enroll_blocked');
        $this->postJson("/api/v1/m04/applications/{$app->id}/hold", [], $headers)->assertOk()->assertJsonPath('data.hold_state', 'active');
        $this->postJson("/api/v1/m04/applications/{$app->id}/enroll", [], $headers)->assertOk()
            ->assertJsonPath('data.enrollment_state', 'enrolled')->assertJsonPath('data.seats_consumed', 1);
        $this->postJson("/api/v1/m04/applications/{$app->id}/exceptions", ['kind' => 'withdrawal', 'reason' => 'x'], $headers)->assertStatus(422);
        $this->postJson("/api/v1/m04/applications/{$app->id}/exceptions", ['kind' => 'enrollment_cancelled', 'reason' => 'نقل'], $headers)
            ->assertCreated()->assertJsonPath('data.effect', 'recorded');
        $this->getJson("/api/v1/m04/applications/{$app->id}/exceptions", $headers)->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_permission_and_scope_on_api(): void
    {
        $app = $this->m04ReadyForDecision();
        $branches = Branch::where('organization_id', $this->primaryOrg()->id)->orderBy('id')->get();

        $viewer = $this->branchScopedUser($branches->pluck('id')->all(), ['m04.screen']);
        $h = $this->tokenFor($viewer);
        $this->getJson("/api/v1/m04/applications/{$app->id}/state", $h)->assertOk();
        $this->postJson("/api/v1/m04/applications/{$app->id}/decisions", ['decision_type' => 'accept', 'reason' => 'x'], $h)->assertStatus(403);

        $other = $this->branchScopedUser([$branches[1]->id], ['m04.screen', 'm04.record']);
        $this->getJson("/api/v1/m04/applications/{$app->id}/state", $this->tokenFor($other))->assertStatus(403);

        $rival = $this->rivalTenant();
        $this->getJson("/api/v1/m04/applications/{$app->id}/state", $this->tokenFor($rival['user']))->assertStatus(404);
        $this->getJson('/api/v1/m04/queues/decisions', $this->tokenFor($rival['user']))->assertOk()->assertJsonCount(0, 'data');
    }
}
