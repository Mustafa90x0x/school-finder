<?php

namespace Tests\Feature\M03;

use App\Models\VisitWeeklyHour;

/** M03 عبر /api/v1: دورة حياة الموعد وتوافر الفرع — القواعد نفسها، الصلاحية، النطاق، والتحقق. */
class M03ApiTest extends M03TestCase
{
    public function test_lifecycle_endpoints_apply_the_rules(): void
    {
        $h = $this->admin();
        $future = $this->liveVisit(now()->addHours(5));

        $this->getJson("/api/v1/visits/{$future->id}/actions", $h)->assertOk()
            ->assertJsonPath('data.reference', $future->reference)
            ->assertJsonPath('data.actions.attend.ok', false)
            ->assertJsonPath('data.actions.confirm.ok', true);

        $this->postJson("/api/v1/visits/{$future->id}/attend", [], $h)->assertStatus(409)->assertJsonPath('errors.0.code', 'visit_attendance_before_start');
        $this->postJson("/api/v1/visits/{$future->id}/no-show", [], $h)->assertStatus(409)->assertJsonPath('errors.0.code', 'visit_no_show_before_end');

        $started = $this->liveVisit(now()->subMinutes(5));
        $this->postJson("/api/v1/visits/{$started->id}/attend", ['outcome_notes' => 'مهتم'], $h)->assertOk()
            ->assertJsonPath('data.display_status', 'done')->assertJsonPath('data.outcome_notes', 'مهتم');
        $this->patchJson("/api/v1/visits/{$started->id}/outcome", ['outcome_notes' => 'طلب دليل الرسوم'], $h)->assertOk()
            ->assertJsonPath('data.outcome_notes', 'طلب دليل الرسوم');
        $this->patchJson("/api/v1/visits/{$started->id}/outcome", [], $h)->assertStatus(422);

        $ended = $this->liveVisit(now()->subHours(2));
        $this->postJson("/api/v1/visits/{$ended->id}/no-show", [], $h)->assertOk()->assertJsonPath('data.display_status', 'no_show');

        $new = now()->addDays(5)->setTime(11, 0);
        $this->patchJson("/api/v1/visits/{$ended->id}/reschedule", ['scheduled_at' => $new->toDateTimeString()], $h)->assertOk()
            ->assertJsonPath('data.display_status', 'booked')->assertJsonPath('data.rescheduled_count', 1);
        $this->patchJson("/api/v1/visits/{$ended->id}/reschedule", [], $h)->assertStatus(422);

        $this->patchJson("/api/v1/visits/{$future->id}/cancel", ['cancel_reason' => ''], $h)->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'visit_cancel_reason_required');
    }

    public function test_edit_endpoint_and_concurrency(): void
    {
        $h = $this->admin();
        $visit = $this->liveVisit(now()->addDay());

        $this->patchJson("/api/v1/visits/{$visit->id}", ['expected_attendees' => 2, 'version' => '2000-01-01T00:00:00+00:00'], $h)
            ->assertStatus(409)->assertJsonPath('errors.0.code', 'visit_edit_conflict');
        $this->patchJson("/api/v1/visits/{$visit->id}", ['expected_attendees' => 2, 'location' => 'القاعة'], $h)->assertOk()
            ->assertJsonPath('data.expected_attendees', 2)->assertJsonPath('data.location', 'القاعة');
        $this->patchJson("/api/v1/visits/{$visit->id}", ['expected_attendees' => 99], $h)->assertStatus(422);
    }

    public function test_availability_endpoints(): void
    {
        $h = $this->admin();
        $branch = $this->branch();

        $this->getJson('/api/v1/visits/availability?branch_id='.$branch->id, $h)->assertOk()->assertJsonPath('data.configured', false);
        $this->postJson('/api/v1/visits/availability/setup', ['branch_id' => $branch->id], $h)->assertOk()->assertJsonPath('data.configured', true);

        $this->patchJson('/api/v1/visits/availability/capacity', ['branch_id' => $branch->id, 'capacity' => 0], $h)->assertStatus(422);
        $this->patchJson('/api/v1/visits/availability/capacity', ['branch_id' => $branch->id, 'capacity' => 3], $h)->assertOk()->assertJsonPath('data.concurrent_capacity', 3);
        $this->patchJson('/api/v1/visits/availability/pause', ['branch_id' => $branch->id, 'paused' => true], $h)->assertOk()->assertJsonPath('data.booking_paused', true);

        $date = now()->addDays(10)->format('Y-m-d');
        $created = $this->postJson('/api/v1/visits/availability/exceptions', ['branch_id' => $branch->id, 'date' => $date, 'reason' => 'إجازة الفرع'], $h)
            ->assertCreated()->assertJsonPath('data.exceptions.0.full_day', true);
        $this->deleteJson('/api/v1/visits/availability/exceptions/'.$created->json('data.id'), [], $h)->assertOk()->assertJsonCount(0, 'data.exceptions');

        $added = $this->postJson('/api/v1/visits/availability/coordinators', ['branch_id' => $branch->id, 'user_id' => $this->primaryAdmin()->id, 'concurrent_capacity' => 2], $h)->assertCreated();
        $this->patchJson('/api/v1/visits/availability/coordinators/'.$added->json('data.id'), ['accepting_new' => false], $h)->assertOk();

        $this->postJson('/api/v1/visits/availability/days/fri', ['branch_id' => $branch->id], $h)->assertOk();
        $this->postJson('/api/v1/visits/availability/days/xyz', ['branch_id' => $branch->id], $h)->assertNotFound();

        $visit = $this->liveVisit(now()->addDays(2));
        $this->getJson("/api/v1/visits/{$visit->id}/slots?date=".now()->addDays(3)->format('Y-m-d'), $h)->assertOk()->assertJsonPath('data.configured', true);
        $this->getJson("/api/v1/visits/{$visit->id}/slots", $h)->assertStatus(422);
    }

    public function test_permission_and_scope_on_api(): void
    {
        $branch = $this->branch();
        $visit = $this->liveVisit(now()->subMinutes(5));

        $screenOnly = $this->tokenFor($this->screenOnlyUser());
        $this->postJson("/api/v1/visits/{$visit->id}/attend", [], $screenOnly)->assertForbidden();
        $this->postJson('/api/v1/visits/availability/setup', ['branch_id' => $branch->id], $screenOnly)->assertForbidden();
        $this->getJson('/api/v1/visits/availability?branch_id='.$branch->id, $screenOnly)->assertOk();

        $other = $this->tokenFor($this->secondBranchUser());
        $this->postJson("/api/v1/visits/{$visit->id}/attend", [], $other)->assertForbidden()->assertJsonPath('errors.0.code', 'branch_out_of_scope');
        $this->getJson('/api/v1/visits/availability?branch_id='.$branch->id, $other)->assertForbidden();
        $this->postJson('/api/v1/visits/availability/setup', ['branch_id' => $branch->id], $other)->assertForbidden();
        $this->assertFalse(VisitWeeklyHour::where('branch_id', $branch->id)->exists());

        $rival = $this->rivalTenant();
        $rivalHeaders = $this->tokenFor($rival['user']);
        $this->getJson("/api/v1/visits/{$visit->id}/actions", $rivalHeaders)->assertNotFound();
        $this->getJson('/api/v1/visits/availability?branch_id='.$branch->id, $rivalHeaders)->assertNotFound();
    }
}
