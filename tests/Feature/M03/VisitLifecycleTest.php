<?php

namespace Tests\Feature\M03;

use App\Models\AuditLog;
use App\Models\Visit;
use App\Services\VisitService;

/** M03 S02/S03 — قواعد دورة حياة الموعد على الويب: التوقيت، الأسباب، إعادة الجدولة المؤرخة، التعارض، الصلاحيات. */
class VisitLifecycleTest extends M03TestCase
{
    public function test_attendance_only_after_start_and_advances_stage(): void
    {
        $admin = $this->primaryAdmin();
        $future = $this->liveVisit(now()->addHours(3));

        $this->actingAs($admin)->post(route('visits.attend', $future))->assertRedirect()->assertSessionHasErrors('status', null, 'm03');
        $this->assertSame('booked', $future->fresh()->display_status);

        $started = $this->liveVisit(now()->subMinutes(10));
        $this->post(route('visits.attend', $started), ['outcome_notes' => 'مهتمة بالتقديم'])->assertRedirect()->assertSessionHasNoErrors();

        $fresh = $started->fresh();
        $this->assertSame('done', $fresh->display_status);
        $this->assertSame('مهتمة بالتقديم', $fresh->outcome_notes);
        $this->assertSame($admin->id, $fresh->outcome_recorded_by);
        $this->assertSame('visit', $fresh->opportunity->status);
    }

    public function test_no_show_only_after_end_and_never_twice(): void
    {
        $this->actingAs($this->primaryAdmin());
        $running = $this->liveVisit(now()->subMinutes(10), ['duration_minutes' => 45]);
        $this->post(route('visits.no_show', $running))->assertSessionHasErrors('status', null, 'm03');

        $ended = $this->liveVisit(now()->subHours(2));
        $this->post(route('visits.no_show', $ended))->assertSessionHasNoErrors();
        $this->assertSame('no_show', $ended->fresh()->display_status);

        $this->post(route('visits.no_show', $ended))->assertSessionHasErrors('status', null, 'm03');
    }

    public function test_cancel_requires_reason_and_keeps_party(): void
    {
        $this->actingAs($this->primaryAdmin());
        $visit = $this->liveVisit(now()->addDay());

        $this->patch(route('visits.cancel', $visit), ['cancel_reason' => ''])->assertSessionHasErrors('cancel_reason');
        $this->assertSame('scheduled', $visit->fresh()->status);

        $this->patch(route('visits.cancel', $visit), ['cancel_reason' => 'تعارض سفر', 'cancelled_by_party' => 'guardian'])->assertSessionHasNoErrors();
        $fresh = $visit->fresh();
        $this->assertSame('cancelled', $fresh->display_status);
        $this->assertSame('guardian', $fresh->cancelled_by_party);
        $this->assertNotNull($fresh->cancelled_at);

        $this->patch(route('visits.cancel', $visit), ['cancel_reason' => 'x', 'cancelled_by_party' => 'nobody'])->assertSessionHasErrors('cancelled_by_party');
    }

    public function test_reschedule_is_a_dated_change_not_a_new_visit(): void
    {
        $admin = $this->primaryAdmin();
        $visit = $this->liveVisit(now()->addDays(2)->setTime(10, 0), ['confirmed_at' => now()]);
        $before = Visit::count();
        $new = now()->addDays(3)->setTime(11, 30)->format('Y-m-d H:i');

        $this->actingAs($admin)->patch(route('visits.reschedule', $visit), ['scheduled_at' => $new])->assertSessionHasNoErrors();

        $fresh = $visit->fresh();
        $this->assertSame($before, Visit::count());
        $this->assertSame($new, $fresh->scheduled_at->format('Y-m-d H:i'));
        $this->assertSame(now()->addDays(2)->setTime(10, 0)->format('Y-m-d H:i'), $fresh->previous_scheduled_at->format('Y-m-d H:i'));
        $this->assertSame(1, $fresh->rescheduled_count);
        $this->assertSame('confirmed', $fresh->display_status, 'الحالة كما هي');
        $this->assertTrue(AuditLog::where('action', 'visit.rescheduled')->where('entity_id', (string) $visit->id)->exists());

        // تحقق المدخلات: صيغة الوقت مطلوبة.
        $this->patch(route('visits.reschedule', $visit), ['scheduled_at' => 'غدًا'])->assertSessionHasErrors('scheduled_at', null, 'm03');
    }

    public function test_no_show_can_be_rescheduled_back_to_booked_but_done_cannot(): void
    {
        $this->actingAs($this->primaryAdmin());
        $noShow = $this->liveVisit(now()->subDays(2), ['status' => 'completed', 'result' => 'no_show']);

        $this->patch(route('visits.reschedule', $noShow), ['scheduled_at' => now()->addDays(4)->setTime(9, 0)->format('Y-m-d H:i')])->assertSessionHasNoErrors();
        $this->assertSame('booked', $noShow->fresh()->display_status);

        $done = $this->liveVisit(now()->subDays(2), ['status' => 'completed', 'result' => 'attended']);
        $this->patch(route('visits.reschedule', $done), ['scheduled_at' => now()->addDays(4)->format('Y-m-d H:i')])->assertSessionHasErrors('status', null, 'm03');
    }

    public function test_reschedule_takes_its_slot_from_availability(): void
    {
        $this->actingAs($this->primaryAdmin());
        $this->openWeek($this->branch(), '09:00', '15:00');
        $visit = $this->liveVisit($this->futureMonday(10));

        $this->patch(route('visits.reschedule', $visit), ['scheduled_at' => $this->futureMonday(18)->format('Y-m-d H:i')])
            ->assertSessionHasErrors('scheduled_at', null, 'm03');

        $slots = $this->getJson(route('visits.slots', ['visit' => $visit, 'date' => $this->futureMonday()->format('Y-m-d')]))->assertOk()->json();
        $this->assertTrue($slots['configured']);
        $free = collect($slots['slots'])->firstWhere('available', true);
        $this->assertNotNull($free);

        $this->patch(route('visits.reschedule', $visit), ['scheduled_at' => $free['at']])->assertSessionHasNoErrors();
    }

    public function test_outcome_only_after_attendance(): void
    {
        $this->actingAs($this->primaryAdmin());
        $live = $this->liveVisit(now()->addDay());
        $this->patch(route('visits.outcome', $live), ['outcome_notes' => 'x'])->assertSessionHasErrors('status', null, 'm03');

        $done = $this->liveVisit(now()->subDay(), ['status' => 'completed', 'result' => 'attended']);
        $this->patch(route('visits.outcome', $done), ['outcome_notes' => ''])->assertSessionHasErrors('outcome_notes', null, 'm03');
        $this->patch(route('visits.outcome', $done), ['outcome_notes' => 'طلبت دليل الرسوم'])->assertSessionHasNoErrors();
        $this->assertSame('طلبت دليل الرسوم', $done->fresh()->outcome_notes);
    }

    public function test_edit_detects_concurrent_change(): void
    {
        $admin = $this->primaryAdmin();
        $visit = $this->liveVisit(now()->addDay());
        $stale = $visit->updated_at->toIso8601String();

        $this->travel(5)->seconds();
        $visit->forceFill(['location' => 'تعديل آخر'])->save();

        $this->actingAs($admin)->patch(route('visits.update', $visit), ['type' => 'scheduled_call', 'version' => $stale])
            ->assertSessionHasErrors('version', null, 'm03');
        $this->assertSame('school_visit', $visit->fresh()->type);

        $this->patch(route('visits.update', $visit), [
            'type' => 'scheduled_call', 'expected_attendees' => 3, 'notes' => 'رسوم الأخوة', 'version' => $visit->fresh()->updated_at->toIso8601String(),
        ])->assertSessionHasNoErrors();
        $this->assertSame('scheduled_call', $visit->fresh()->type);
        $this->assertSame(3, $visit->fresh()->expected_attendees);

        $this->patch(route('visits.update', $visit), ['type' => 'teleport'])->assertSessionHasErrors('type', null, 'm03');
    }

    public function test_actions_need_record_permission_and_branch_scope(): void
    {
        $visit = $this->liveVisit(now()->subMinutes(10));

        $this->actingAs($this->screenOnlyUser())->post(route('visits.attend', $visit))->assertForbidden();
        $this->patch(route('visits.confirm', $visit))->assertForbidden();
        $this->patch(route('visits.cancel', $visit), ['cancel_reason' => 'x'])->assertForbidden();
        $this->assertSame('scheduled', $visit->fresh()->status);

        $other = $this->secondBranchUser();
        $this->actingAs($other)->get(route('visits.show', $visit))->assertForbidden()->assertDontSee($visit->opportunity->contact_name);
        $this->post(route('visits.attend', $visit))->assertForbidden();
        $this->patch(route('visits.reschedule', $visit), ['scheduled_at' => now()->addDay()->format('Y-m-d H:i')])->assertForbidden();
        $this->get(route('visits.slots', ['visit' => $visit, 'date' => now()->format('Y-m-d')]))->assertForbidden();
    }

    public function test_detail_page_renders_each_state_with_reasons(): void
    {
        $this->actingAs($this->primaryAdmin());

        $booked = $this->liveVisit(now()->addDay());
        $this->get(route('visits.show', $booked))->assertOk()
            ->assertSee($booked->reference)->assertSee(__('m03.show.states.booked'))
            ->assertSee(__('m03.show.confirm'))->assertSee(__('m03.show.lead_card'))
            ->assertSee(__('m03.show.reminders'))->assertSee(__('m03.show.history'));

        // سجل التعديلات يقرأ أحداث التدقيق: تأكيد الموعد يظهر فيه.
        $this->patch(route('visits.confirm', $booked))->assertSessionHasNoErrors();
        $this->get(route('visits.show', $booked))->assertOk()->assertSee(__('m03.show.events.confirmed'))->assertSee(__('m03.show.states.confirmed'));

        $ended = $this->liveVisit(now()->subHours(3), ['confirmed_at' => now()->subDay()]);
        $this->get(route('visits.show', $ended))->assertOk()->assertSee(__('m03.show.states.ended'))->assertSee(__('m03.show.attend_outcome'));

        $cancelled = $this->liveVisit(now()->addDay(), ['status' => 'cancelled', 'cancel_reason' => 'تعارض سفر']);
        $this->get(route('visits.show', $cancelled))->assertOk()->assertSee('تعارض سفر')->assertSee(__('m03.show.new_booking'));

        $noShow = $this->liveVisit(now()->subDay(), ['status' => 'completed', 'result' => 'no_show']);
        $this->get(route('visits.show', $noShow))->assertOk()->assertSee(__('m03.show.states.no_show'));
    }

    public function test_list_views_counts_rows_and_reasons(): void
    {
        $this->actingAs($this->primaryAdmin());
        $future = $this->liveVisit(now()->addDays(2)->setTime(10, 0), [], $this->secondBranch());

        $response = $this->get(route('visits.index', ['tab' => 'list', 'branch' => $this->secondBranch()->id]))->assertOk();
        $response->assertSee($future->reference)
            ->assertSee(__('m03.list.views.no_show'))->assertSee(__('m03.list.statuses_title'))
            ->assertSee(__('m03.list.impact_title'))->assertSee(__('m03.list.rules_title'))
            ->assertSee(e(VisitService::actionStates($future)['attend']['why']), false);

        $this->get(route('visits.index', ['tab' => 'list', 'when' => 'cancelled', 'branch' => $this->secondBranch()->id]))->assertOk()->assertDontSee($future->reference);
        $this->get(route('visits.index', ['tab' => 'upcoming']))->assertOk()->assertSee($future->reference);
        $this->get(route('visits.index', ['tab' => 'list', 'period' => 'yesterday']))->assertRedirect();
    }
}
