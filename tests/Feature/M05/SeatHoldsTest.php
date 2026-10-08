<?php

namespace Tests\Feature\M05;

use App\Models\SeatHold;
use App\Services\SeatHoldService;
use App\Services\SeatService;

/** M05 S02 حجوزات المقاعد: الإسقاط من الطلبات، التمديد مرة، التحرير، إتمام التسجيل، حجز جديد، الصلاحية والنطاق، الـ API. */
class SeatHoldsTest extends M05TestCase
{
    private function holdFor($application): SeatHold
    {
        app(SeatHoldService::class)->sync($application->organization_id, [$application->branch_id]);

        return SeatHold::where('application_id', $application->id)->latest('id')->firstOrFail();
    }

    public function test_hold_rows_are_projected_from_accepted_applications_once(): void
    {
        $cap = $this->capacity();
        $active = $this->application($cap);
        $expired = $this->application($cap, ['seat_hold_until' => now()->subDay()]);
        $enrolled = $this->application($cap, ['status' => 'enrolled', 'registration_number' => 'R-1', 'registered_at' => now()]);

        $this->actingAs($this->primaryAdmin())
            ->get(route('seats.index', ['tab' => 'reservations', 'year' => $cap->academic_year_id]))
            ->assertOk()
            ->assertSee(__('m05.holds.views.expiring'));

        $this->assertSame('active', SeatHold::where('application_id', $active->id)->value('status'));
        $this->assertSame('expired', SeatHold::where('application_id', $expired->id)->value('status'));
        $this->assertSame('converted', SeatHold::where('application_id', $enrolled->id)->value('status'));
        $this->assertStringStartsWith('S-', SeatHold::where('application_id', $active->id)->value('number'));

        // idempotent
        app(SeatHoldService::class)->sync($cap->organization_id, [$cap->branch_id]);
        $this->assertSame(1, SeatHold::where('application_id', $active->id)->count());
    }

    public function test_extend_once_with_reason_keeps_availability(): void
    {
        $cap = $this->capacity();
        $app = $this->application($cap);
        $hold = $this->holdFor($app);
        $before = SeatService::availableFor($cap);
        $ends = $hold->ends_at->copy();

        $this->actingAs($this->primaryAdmin())
            ->post(route('seats.holds.extend', $hold), ['reason' => ''])
            ->assertSessionHasErrors(['reason'], null, 'm05');

        $this->post(route('seats.holds.extend', $hold), ['reason' => 'ولي الأمر مسافر'])->assertRedirect()->assertSessionHasNoErrors('m05');

        $hold->refresh();
        $this->assertSame(1, $hold->extension_count);
        $this->assertTrue($hold->ends_at->equalTo($ends->copy()->addDays(SeatHoldService::extensionDays())));
        $this->assertTrue($app->fresh()->seat_hold_until->equalTo($hold->ends_at));
        $this->assertSame($before, SeatService::availableFor($cap));
        $this->assertDatabaseHas('audit_logs', ['action' => 'seat.hold_extended', 'entity_id' => (string) $hold->id]);

        // مرة واحدة فقط.
        $this->post(route('seats.holds.extend', $hold), ['reason' => 'مرة ثانية'])->assertSessionHasErrors(['extend'], null, 'm05');
        $this->assertSame(1, $hold->fresh()->extension_count);
        $this->assertFalse(SeatHoldService::actionStates($hold->fresh())['extend']['allowed']);
    }

    public function test_release_returns_the_seat_without_cancelling_the_decision(): void
    {
        $cap = $this->capacity();
        $app = $this->application($cap);
        $hold = $this->holdFor($app);
        $this->assertSame(9, SeatService::availableFor($cap));

        $this->actingAs($this->primaryAdmin())
            ->post(route('seats.holds.release', $hold), ['reason' => 'اعتذار ولي الأمر'])
            ->assertRedirect()->assertSessionHasNoErrors('m05');

        $this->assertSame('released', $hold->fresh()->status);
        $this->assertSame(10, SeatService::availableFor($cap));
        $this->assertSame('accept', $app->fresh()->decision_type);
        $this->assertDatabaseHas('audit_logs', ['action' => 'seat.hold_released']);

        // لا تحرير ثانٍ ولا تمديد لحجز مُلغى.
        $this->post(route('seats.holds.release', $hold), ['reason' => 'x x x'])->assertSessionHasErrors(['hold'], null, 'm05');

        // ولا يعود الإسقاط فينشئ حجزاً جديداً لنفس القرار.
        app(SeatHoldService::class)->sync($cap->organization_id, [$cap->branch_id]);
        $this->assertSame(1, SeatHold::where('application_id', $app->id)->count());
    }

    public function test_convert_registers_once(): void
    {
        $cap = $this->capacity();
        $app = $this->application($cap);
        $hold = $this->holdFor($app);

        $this->actingAs($this->primaryAdmin())
            ->post(route('seats.holds.convert', $hold), ['registration_number' => 'R-2026-9001'])
            ->assertRedirect()->assertSessionHasNoErrors('m05');

        $this->assertSame('converted', $hold->fresh()->status);
        $this->assertSame('R-2026-9001', $hold->fresh()->registration_number);
        $this->assertSame('enrolled', $app->fresh()->status);
        // المقعد مستهلك مرة واحدة: 1 مسجل، 0 حجوزات.
        $this->assertSame(1, SeatService::registeredFor($cap));
        $this->assertSame(0, SeatService::activeHoldsFor($cap));
        $this->assertSame(9, SeatService::availableFor($cap));
    }

    public function test_new_hold_for_released_application_respects_capacity(): void
    {
        $cap = $this->capacity(['approved' => 1]);
        $app = $this->application($cap, ['seat_hold_until' => null]);
        $other = $this->application($cap); // يأخذ المقعد الوحيد

        $this->actingAs($this->primaryAdmin())
            ->post(route('seats.holds.store'), ['application_id' => $app->id])
            ->assertSessionHasErrors(['application_id'], null, 'm05');
        $this->assertSame(0, SeatHold::where('application_id', $app->id)->count());

        $other->update(['seat_hold_until' => null]);
        $this->post(route('seats.holds.store'), ['application_id' => $app->id])->assertRedirect()->assertSessionHasNoErrors('m05');
        $this->assertSame('active', SeatHold::where('application_id', $app->id)->value('status'));
        $this->assertTrue($app->fresh()->seat_hold_until->isFuture());

        // لا حجز ثانٍ لطلب له حجز فعّال.
        $this->post(route('seats.holds.store'), ['application_id' => $app->id])->assertSessionHasErrors(['application_id'], null, 'm05');
    }

    public function test_hold_actions_need_record_permission_and_scope(): void
    {
        $cap = $this->capacity(['branch_id' => $this->secondBranch()->id]);
        $hold = $this->holdFor($this->application($cap));

        $this->actingAs($this->member(['m05.screen']))
            ->post(route('seats.holds.extend', $hold), ['reason' => 'سبب كافٍ'])->assertForbidden();

        $this->actingAs($this->member(['m05.screen', 'm05.record'], [$this->branch()->id]))
            ->post(route('seats.holds.release', $hold), ['reason' => 'سبب كافٍ'])->assertForbidden();

        $this->assertSame('active', $hold->fresh()->status);
    }

    public function test_api_holds_list_and_actions(): void
    {
        $cap = $this->capacity();
        $app = $this->application($cap);
        $h = $this->admin();

        $list = $this->getJson('/api/v1/seats/holds?academic_year_id='.$cap->academic_year_id.'&view=active', $h)->assertOk();
        $row = collect($list->json('data'))->firstWhere('application_id', $app->id);
        $this->assertNotNull($row);
        $this->assertTrue($row['actions']['extend']['allowed']);

        $this->postJson("/api/v1/seats/holds/{$row['id']}/extend", [], $h)->assertStatus(422);
        $this->postJson("/api/v1/seats/holds/{$row['id']}/extend", ['reason' => 'سبب مكتوب'], $h)
            ->assertOk()->assertJsonPath('data.extension_count', 1);
        $this->postJson("/api/v1/seats/holds/{$row['id']}/extend", ['reason' => 'مرة ثانية'], $h)
            ->assertStatus(409)->assertJsonPath('errors.0.code', SeatHoldService::EXTENSION_LIMIT);
        $this->postJson("/api/v1/seats/holds/{$row['id']}/release", ['reason' => 'اعتذار'], $h)
            ->assertOk()->assertJsonPath('data.status', 'released');
        $this->postJson('/api/v1/seats/holds', ['application_id' => $app->id], $h)
            ->assertCreated()->assertJsonPath('data.status', 'active');
    }

    public function test_api_hold_of_rival_tenant_is_not_found(): void
    {
        $rival = $this->rivalTenant();
        $cap = \App\Models\Capacity::create(['organization_id' => $rival['org']->id, 'branch_id' => $rival['branch']->id, 'academic_year_id' => $rival['year']->id, 'grade' => 'R', 'approved' => 5]);
        $app = \App\Models\Application::create([
            'organization_id' => $rival['org']->id, 'opportunity_id' => $rival['opportunity']->id, 'academic_year_id' => $rival['year']->id,
            'branch_id' => $rival['branch']->id, 'status' => 'decision', 'grade' => 'R', 'decision_type' => 'accept',
            'decided_at' => now()->subDay(), 'seat_hold_until' => now()->addDays(3),
        ]);
        $hold = $this->holdFor($app);

        $this->postJson("/api/v1/seats/holds/{$hold->id}/release", ['reason' => 'abc'], $this->admin())->assertNotFound();
        $this->assertSame('active', $hold->fresh()->status);
    }
}
