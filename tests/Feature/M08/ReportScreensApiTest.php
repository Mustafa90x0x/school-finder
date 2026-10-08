<?php

namespace Tests\Feature\M08;

use App\Models\Branch;
use App\Models\SavedReport;
use Tests\Feature\Api\ApiTestCase;

/** M08 — /api/v1/reports/screens و /api/v1/reports/saved. */
class ReportScreensApiTest extends ApiTestCase
{
    public function test_every_screen_returns_data_with_filters_meta(): void
    {
        $headers = $this->admin();

        foreach (['overview', 'funnel', 'sources', 'team', 'visits', 'applications', 'capacity'] as $screen) {
            $this->getJson("/api/v1/reports/screens/$screen?period=last_90", $headers)
                ->assertOk()
                ->assertJsonPath('meta.screen', $screen)
                ->assertJsonStructure(['data' => ['has_data', 'computed_at'], 'meta' => ['filters', 'accepted_filters']]);
        }

        $this->getJson('/api/v1/reports/screens/funnel', $headers)
            ->assertJsonPath('data.steps.0.key', 'sessions')
            ->assertJsonPath('data.steps.0.count', null);
        $this->getJson('/api/v1/reports/screens/nothing', $headers)->assertNotFound();
    }

    public function test_screen_filters_are_validated_and_scoped(): void
    {
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $nk = Branch::where('code', 'NK')->firstOrFail();
        $user = $this->branchScopedUser([$hq->id], ['m08.screen']);
        $headers = $this->tokenFor($user);

        $this->getJson("/api/v1/reports/screens/overview?branch={$nk->id}", $headers)->assertStatus(422);
        $this->getJson('/api/v1/reports/screens/overview?period=custom&from=2026-02-01', $headers)->assertStatus(422);
        $this->getJson("/api/v1/reports/screens/overview?branch={$hq->id}", $headers)->assertOk()->assertJsonPath('meta.filters.branch', $hq->id);
        $this->getJson('/api/v1/reports/screens/team', $headers)->assertOk()->assertJsonPath('meta.team_scope', 'own');
    }

    public function test_saved_reports_crud_and_ownership(): void
    {
        $headers = $this->admin();

        $id = $this->postJson('/api/v1/reports/saved', [
            'name' => 'تقرير API', 'tab' => 'sources', 'visibility' => 'team', 'filters' => ['period' => 'this_month'],
        ], $headers)->assertCreated()->assertJsonPath('data.filters.period', 'this_month')->json('data.id');

        $this->postJson('/api/v1/reports/saved', ['name' => 'تقرير API', 'tab' => 'overview'], $headers)->assertStatus(422);
        $this->postJson('/api/v1/reports/saved', ['name' => 'x', 'tab' => 'bad'], $headers)->assertStatus(422);

        $this->getJson('/api/v1/reports/saved', $headers)->assertOk()->assertJsonFragment(['name' => 'تقرير API']);
        $this->getJson("/api/v1/reports/saved/$id", $headers)->assertOk()->assertJsonStructure(['data' => ['results' => ['rows']]]);
        $this->assertNotNull(SavedReport::find($id)->last_run_at);

        $this->patchJson("/api/v1/reports/saved/$id", ['name' => 'معاد التسمية'], $headers)->assertOk()->assertJsonPath('data.name', 'معاد التسمية');

        // عضو آخر يرى المشترك ولا يعدّله.
        $other = $this->tokenFor($this->branchScopedUser([Branch::where('code', 'HQ')->value('id')], ['m08.screen']));
        $this->getJson('/api/v1/reports/saved?segment=team', $other)->assertOk()->assertJsonFragment(['name' => 'معاد التسمية']);
        $this->patchJson("/api/v1/reports/saved/$id", ['name' => 'x'], $other)->assertForbidden();
        $this->deleteJson("/api/v1/reports/saved/$id", [], $other)->assertForbidden();

        $this->deleteJson("/api/v1/reports/saved/$id", [], $headers)->assertOk();
        $this->getJson("/api/v1/reports/saved/$id", $headers)->assertNotFound();
    }

    public function test_api_requires_m08_screen(): void
    {
        $user = $this->branchScopedUser([Branch::where('code', 'HQ')->value('id')], ['m02.screen']);
        $headers = $this->tokenFor($user);

        $this->getJson('/api/v1/reports/screens/overview', $headers)->assertForbidden();
        $this->getJson('/api/v1/reports/saved', $headers)->assertForbidden();
    }
}
