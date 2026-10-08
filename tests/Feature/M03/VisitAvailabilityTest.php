<?php

namespace Tests\Feature\M03;

use App\Models\Opportunity;
use App\Models\VisitAvailabilityException;
use App\Models\VisitBranchSetting;
use App\Models\VisitCoordinator;
use App\Models\VisitWeeklyHour;
use App\Services\VisitAvailabilityService;

/** M03 S04 — توافر الفرع: ضبط الأسبوع، إغلاق اليوم، الاستثناءات، السعة، الإيقاف، المنسقون، وأثرها على الحجز. */
class VisitAvailabilityTest extends M03TestCase
{
    private function book(Opportunity $lead, string $at, array $extra = [])
    {
        return $this->post(route('visits.store'), array_merge(['opportunity_id' => $lead->id, 'scheduled_at' => $at, 'duration_minutes' => 45], $extra));
    }

    public function test_empty_state_then_setup_week_from_general_settings(): void
    {
        $admin = $this->primaryAdmin();
        $branch = $this->branch();

        $this->actingAs($admin)->get(route('visits.index', ['tab' => 'availability', 'branch' => $branch->id]))
            ->assertOk()->assertSee(__('m03.availability.empty_title'))->assertSee(__('m03.availability.setup'));

        $this->post(route('visits.availability.setup'), ['branch_id' => $branch->id])->assertRedirect()->assertSessionHasNoErrors();

        $rows = VisitWeeklyHour::where('branch_id', $branch->id)->get()->keyBy('weekday');
        $this->assertCount(7, $rows);
        $this->assertTrue($rows['sun']->is_open);
        $hours = (string) app(\App\Services\SettingService::class)->get($this->primaryOrg(), 'working_hours');
        $this->assertSame(str_pad(explode('-', $hours)[0], 5, '0', STR_PAD_LEFT), $rows['sun']->opens_at);
        $this->assertFalse($rows['fri']->is_open);

        $this->get(route('visits.index', ['tab' => 'availability', 'branch' => $branch->id]))->assertOk()
            ->assertSee(__('m03.availability.hours_title'))->assertSee(__('m03.availability.exceptions_title'))
            ->assertSee(__('m03.availability.coord_title'))->assertSee(__('m03.availability.pause_title'))
            ->assertSee(__('m03.availability.conf_title'))->assertSee(__('m03.availability.duration_pending'));
    }

    public function test_closing_a_day_with_live_visits_is_blocked_with_times(): void
    {
        $this->actingAs($this->primaryAdmin());
        $branch = $this->branch();
        // مواعيد العرض التجريبية خارج سيناريو الاختبار.
        \App\Models\Visit::where('branch_id', $branch->id)->update(['status' => 'cancelled']);
        $this->openWeek($branch);
        $this->liveVisit($this->futureMonday(10));

        $why = app(VisitAvailabilityService::class)->closeDayBlocker($branch, 'mon');
        $this->assertStringContainsString('10:00', $why);

        $this->post(route('visits.availability.day', 'mon'), ['branch_id' => $branch->id])->assertSessionHasErrors('weekday', null, 'm03');
        $this->assertTrue(VisitWeeklyHour::where('branch_id', $branch->id)->where('weekday', 'mon')->value('is_open'));

        $this->post(route('visits.availability.day', 'tue'), ['branch_id' => $branch->id])->assertSessionHasNoErrors();
        $this->assertFalse((bool) VisitWeeklyHour::where('branch_id', $branch->id)->where('weekday', 'tue')->value('is_open'));
        $this->post(route('visits.availability.day', 'tue'), ['branch_id' => $branch->id])->assertSessionHasNoErrors();
        $this->assertTrue((bool) VisitWeeklyHour::where('branch_id', $branch->id)->where('weekday', 'tue')->value('is_open'));

        // تعديل الأسبوع لا يضيّق ساعات يوم فيُخرج موعداً قائماً.
        $days = collect(VisitAvailabilityService::WEEKDAYS)->mapWithKeys(fn ($d) => [$d => ['is_open' => 1, 'opens_at' => '11:00', 'closes_at' => '15:00']])->all();
        $this->put(route('visits.availability.week'), ['branch_id' => $branch->id, 'days' => $days])->assertSessionHasErrors('days.mon', null, 'm03');
        $days['mon'] = ['is_open' => 1, 'opens_at' => '09:00', 'closes_at' => '15:00'];
        $this->put(route('visits.availability.week'), ['branch_id' => $branch->id, 'days' => $days])->assertSessionHasNoErrors();
        $this->assertSame('11:00', VisitWeeklyHour::where('branch_id', $branch->id)->where('weekday', 'sun')->value('opens_at'));
    }

    public function test_bookings_follow_hours_exceptions_capacity_and_pause(): void
    {
        $this->actingAs($this->primaryAdmin());
        $branch = $this->branch();
        $this->openWeek($branch, '09:00', '15:00');
        $lead = $this->freshOpportunity();
        $monday = $this->futureMonday();

        // خارج الساعات.
        $this->book($lead, $monday->copy()->setTime(16, 0)->format('Y-m-d H:i'))->assertSessionHasErrors('scheduled_at');

        // فترة مستثناة (سبب مطلوب، ولا تاريخ ماضٍ).
        $this->post(route('visits.availability.exceptions.store'), ['branch_id' => $branch->id, 'date' => $monday->format('Y-m-d'), 'full_day' => 0, 'starts_at' => '09:00', 'ends_at' => '12:00', 'reason' => ''])
            ->assertSessionHasErrors('reason', null, 'm03');
        $this->post(route('visits.availability.exceptions.store'), ['branch_id' => $branch->id, 'date' => now()->subDay()->format('Y-m-d'), 'full_day' => 1, 'reason' => 'x'])
            ->assertSessionHasErrors('date', null, 'm03');
        $this->post(route('visits.availability.exceptions.store'), ['branch_id' => $branch->id, 'date' => $monday->format('Y-m-d'), 'full_day' => 0, 'starts_at' => '09:00', 'ends_at' => '12:00', 'reason' => 'صيانة المبنى'])
            ->assertSessionHasNoErrors();
        $this->book($lead, $monday->copy()->setTime(10, 0)->format('Y-m-d H:i'))->assertSessionHasErrors('scheduled_at');
        $this->book($lead, $monday->copy()->setTime(13, 0)->format('Y-m-d H:i'))->assertSessionHasNoErrors();

        // السعة المتزامنة: 1 ⇒ الموعد المتداخل الثاني يُرفض.
        $this->patch(route('visits.availability.capacity'), ['branch_id' => $branch->id, 'capacity' => 0])->assertSessionHasErrors('capacity', null, 'm03');
        $this->patch(route('visits.availability.capacity'), ['branch_id' => $branch->id, 'capacity' => 1])->assertSessionHasNoErrors();
        $this->book($this->freshOpportunity(), $monday->copy()->setTime(13, 15)->format('Y-m-d H:i'))->assertSessionHasErrors('scheduled_at');

        // الإيقاف يمنع الجديد ولا يلغي القائم.
        $live = app(VisitAvailabilityService::class)->upcomingLive($branch)->count();
        $this->patch(route('visits.availability.pause'), ['branch_id' => $branch->id, 'paused' => 1])->assertSessionHasNoErrors();
        $this->book($this->freshOpportunity(), $monday->copy()->setTime(14, 0)->format('Y-m-d H:i'))->assertSessionHasErrors('scheduled_at');
        $this->assertSame($live, app(VisitAvailabilityService::class)->upcomingLive($branch)->count());
        $this->patch(route('visits.availability.pause'), ['branch_id' => $branch->id, 'paused' => 0])->assertSessionHasNoErrors();
        $this->assertFalse(VisitBranchSetting::where('branch_id', $branch->id)->first()->isPaused());

        // حذف الاستثناء يعيد الفترة.
        $exception = VisitAvailabilityException::where('branch_id', $branch->id)->firstOrFail();
        $this->delete(route('visits.availability.exceptions.destroy', $exception))->assertSessionHasNoErrors();
        $this->assertModelMissing($exception);
    }

    public function test_capacity_cannot_drop_below_live_overlap(): void
    {
        $this->actingAs($this->primaryAdmin());
        $branch = $this->branch();
        $this->openWeek($branch);
        $this->liveVisit($this->futureMonday(10));
        $this->liveVisit($this->futureMonday(10, 15));

        $this->assertSame(2, app(VisitAvailabilityService::class)->capacityFloor($branch));
        $this->patch(route('visits.availability.capacity'), ['branch_id' => $branch->id, 'capacity' => 1])->assertSessionHasErrors('capacity', null, 'm03');
        $this->patch(route('visits.availability.capacity'), ['branch_id' => $branch->id, 'capacity' => 2])->assertSessionHasNoErrors();
    }

    public function test_coordinators_accepting_and_capacity(): void
    {
        $admin = $this->primaryAdmin();
        $this->actingAs($admin);
        $branch = $this->branch();
        $this->openWeek($branch);
        $monday = $this->futureMonday(10);

        $this->post(route('visits.availability.coordinators.store'), ['branch_id' => $branch->id, 'user_id' => $admin->id, 'concurrent_capacity' => 1])->assertSessionHasNoErrors();
        $row = VisitCoordinator::where('branch_id', $branch->id)->where('user_id', $admin->id)->firstOrFail();

        $this->book($this->freshOpportunity(), $monday->format('Y-m-d H:i'), ['responsible_id' => $admin->id])->assertSessionHasNoErrors();
        $this->book($this->freshOpportunity(), $monday->copy()->addMinutes(15)->format('Y-m-d H:i'), ['responsible_id' => $admin->id])->assertSessionHasErrors('scheduled_at');

        $this->patch(route('visits.availability.coordinators.update', $row), ['accepting_new' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($row->fresh()->accepting_new);
        $this->book($this->freshOpportunity(), $monday->copy()->setTime(13, 0)->format('Y-m-d H:i'), ['responsible_id' => $admin->id])->assertSessionHasErrors('scheduled_at');

        $this->get(route('visits.index', ['tab' => 'availability', 'branch' => $branch->id]))->assertOk()
            ->assertSee($admin->name)->assertSee(__('m03.availability.coord_not_accepting'));

        $this->post(route('visits.availability.coordinators.store'), ['branch_id' => $branch->id, 'user_id' => 999999, 'concurrent_capacity' => 1])->assertSessionHasErrors('user_id', null, 'm03');
    }

    public function test_availability_actions_need_permission_and_scope(): void
    {
        $branch = $this->branch();

        $this->actingAs($this->screenOnlyUser())->post(route('visits.availability.setup'), ['branch_id' => $branch->id])->assertForbidden();
        $this->get(route('visits.index', ['tab' => 'availability', 'branch' => $branch->id]))->assertOk()->assertSee(__('m03.availability.no_permission'));

        $this->actingAs($this->secondBranchUser())->post(route('visits.availability.setup'), ['branch_id' => $branch->id])->assertForbidden();
        $this->patch(route('visits.availability.pause'), ['branch_id' => $branch->id, 'paused' => 1])->assertForbidden();
        $this->assertFalse(VisitWeeklyHour::where('branch_id', $branch->id)->exists());

        $this->post(route('visits.availability.setup'), ['branch_id' => $this->secondBranch()->id])->assertSessionHasNoErrors();
        $this->assertTrue(VisitWeeklyHour::where('branch_id', $this->secondBranch()->id)->exists());
    }
}
