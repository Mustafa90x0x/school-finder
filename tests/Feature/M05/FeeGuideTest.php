<?php

namespace Tests\Feature\M05;

use App\Models\Application;
use App\Models\FeeSchedule;
use App\Models\FeeScheduleItem;
use App\Services\FeeScheduleService;

/** M05 S03 دليل الرسوم: مسودة ← اعتماد ← نشر، «لا صفّ بلا بند»، الإصدار المحفوظ في الطلب، الصلاحية المالية، التعارض، الـ API. */
class FeeGuideTest extends M05TestCase
{
    private function freshYear(): \App\Models\AcademicYear
    {
        return \App\Models\AcademicYear::create([
            'organization_id' => $this->primaryOrg()->id, 'name' => '2027 - 2028', 'code' => '2027-28', 'sort' => 9, 'is_current' => false,
        ]);
    }

    public function test_full_draft_approve_publish_cycle_with_grade_coverage(): void
    {
        $year = $this->freshYear();
        $cap = $this->capacity(['academic_year_id' => $year->id, 'grade' => 'Grade-Probe']);
        $admin = $this->primaryAdmin();
        $this->actingAs($admin);

        $this->post(route('seats.fee_schedules.store'), ['academic_year_id' => $year->id])->assertRedirect()->assertSessionHasNoErrors('m05');
        $draft = FeeSchedule::where('academic_year_id', $year->id)->firstOrFail();
        $this->assertSame('draft', $draft->status);

        // مسودة ثانية لنفس العام ممنوعة.
        $this->post(route('seats.fee_schedules.store'), ['academic_year_id' => $year->id])->assertSessionHasErrors(['schedule'], null, 'm05');

        $this->post(route('seats.fee_schedules.items.store', $draft), [
            'name' => 'رسوم التقديم', 'amount' => 500, 'periodicity' => 'once', 'mandatory' => 1, 'scope' => 'all_grades', 'collect_online' => 1,
        ])->assertSessionHasNoErrors('m05');
        $this->post(route('seats.fee_schedules.items.store', $draft), [
            'name' => 'المصروفات الدراسية', 'periodicity' => 'annual', 'mandatory' => 1, 'scope' => 'per_branch_grade',
        ])->assertSessionHasNoErrors('m05');
        $tuition = FeeScheduleItem::where('fee_schedule_id', $draft->id)->where('scope', 'per_branch_grade')->firstOrFail();

        // «لا صفّ بلا بند»: الاعتماد ممنوع والسطر ناقص.
        $this->assertNotEmpty(FeeScheduleService::approvalGaps($draft->fresh()));
        $this->post(route('seats.fee_schedules.approve', $draft))->assertSessionHasErrors(['schedule'], null, 'm05');

        $this->put(route('seats.fee_schedules.items.amounts', [$draft, $tuition]), [
            'amounts' => [$cap->branch_id => ['Grade-Probe' => 42000]],
        ])->assertSessionHasNoErrors('m05');
        $this->assertSame([], FeeScheduleService::approvalGaps($draft->fresh()));

        $this->post(route('seats.fee_schedules.approve', $draft), ['lock_version' => $draft->fresh()->lock_version])->assertSessionHasNoErrors('m05');
        $this->assertSame('approved', $draft->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'fee_schedule.approved', 'entity_id' => (string) $draft->id]);

        // المعتمد لا يُعدَّل في مكانه.
        $this->patch(route('seats.fee_schedules.items.update', [$draft, $tuition]), [
            'name' => 'x', 'periodicity' => 'annual', 'mandatory' => 1, 'scope' => 'per_branch_grade',
        ])->assertSessionHasErrors(['schedule'], null, 'm05');

        $this->post(route('seats.fee_schedules.publish', $draft))->assertSessionHasNoErrors('m05');
        $this->assertNotNull($draft->fresh()->published_at);
        $this->post(route('seats.fee_schedules.publish', $draft))->assertSessionHasErrors(['schedule'], null, 'm05');

        // نسخ إلى مسودة → اعتماد الجديد يجعل السابق «سابقاً» ويسقط نشره.
        $this->post(route('seats.fee_schedules.copy', $draft))->assertSessionHasNoErrors('m05');
        $copy = FeeSchedule::where('academic_year_id', $year->id)->where('status', 'draft')->firstOrFail();
        $this->assertSame(2, $copy->version);
        $this->assertSame(2, $copy->items()->count());
        $this->post(route('seats.fee_schedules.approve', $copy))->assertSessionHasNoErrors('m05');
        $this->assertSame('superseded', $draft->fresh()->status);
        $this->assertNull($draft->fresh()->published_at);

        $this->get(route('seats.index', ['tab' => 'fees', 'fee_version' => $copy->id]))
            ->assertOk()
            ->assertSee(__('m05.fees.label', ['year' => $year->name, 'version' => 2]))
            ->assertSee('Grade-Probe')
            ->assertSee(__('m05.fees.online_bracket'))
            ->assertSee(__('m05.fees.policy_bracket'));
    }

    public function test_application_stores_the_approved_version_on_submission_only(): void
    {
        $cap = $this->capacity();
        $schedule = FeeSchedule::create(['organization_id' => $cap->organization_id, 'academic_year_id' => $cap->academic_year_id, 'version' => 7, 'status' => 'approved', 'approved_at' => now()]);

        $draft = $this->application($cap, ['status' => 'draft', 'decision_type' => null, 'seat_hold_until' => null]);
        $this->assertNull($draft->fresh()->fee_schedule_id);

        $draft->update(['status' => 'submitted']);
        $this->assertSame($schedule->id, $draft->fresh()->fee_schedule_id);

        // إصدار أحدث لا يغيّر ما حفظه الطلب.
        $schedule->update(['status' => 'superseded']);
        FeeSchedule::create(['organization_id' => $cap->organization_id, 'academic_year_id' => $cap->academic_year_id, 'version' => 8, 'status' => 'approved', 'approved_at' => now()]);
        $draft->update(['status' => 'docs_review']);
        $this->assertSame($schedule->id, $draft->fresh()->fee_schedule_id);

        // طلب قديم (أُرسل قبل الدليل) لا يُختم بأثر رجعي.
        $old = $this->application($cap, ['status' => 'submitted', 'decision_type' => null, 'seat_hold_until' => null]);
        Application::whereKey($old->id)->update(['fee_schedule_id' => null]);
        $old->fresh()->update(['status' => 'docs_review']);
        $this->assertNull($old->fresh()->fee_schedule_id);
    }

    public function test_approval_and_publishing_need_finance_permission(): void
    {
        $year = $this->freshYear();
        $draft = FeeSchedule::create(['organization_id' => $this->primaryOrg()->id, 'academic_year_id' => $year->id, 'version' => 1, 'status' => 'draft']);
        $draft->items()->create(['organization_id' => $draft->organization_id, 'name' => 'x', 'amount' => 1, 'periodicity' => 'once', 'scope' => 'all_grades']);

        $editor = $this->member(['m05.screen', 'm05.record']);
        $this->actingAs($editor)->post(route('seats.fee_schedules.approve', $draft))->assertForbidden();
        $this->assertSame('draft', $draft->fresh()->status);

        $finance = $this->member(['m05.screen', 'm05.finance.manage']);
        $this->actingAs($finance)->post(route('seats.fee_schedules.approve', $draft))->assertSessionHasNoErrors('m05');
        $this->assertSame('approved', $draft->fresh()->status);

        // المحرر بلا m05.record لا يضيف بنوداً.
        $this->actingAs($this->member(['m05.screen']))->post(route('seats.fee_schedules.store'), ['academic_year_id' => $year->id])->assertForbidden();
    }

    public function test_stale_lock_version_is_a_conflict_not_an_overwrite(): void
    {
        $year = $this->freshYear();
        $draft = FeeSchedule::create(['organization_id' => $this->primaryOrg()->id, 'academic_year_id' => $year->id, 'version' => 1, 'status' => 'draft', 'lock_version' => 3]);

        $this->actingAs($this->primaryAdmin())
            ->post(route('seats.fee_schedules.items.store', $draft), [
                'name' => 'متأخر', 'amount' => 10, 'periodicity' => 'once', 'mandatory' => 1, 'scope' => 'all_grades', 'lock_version' => 2,
            ])->assertSessionHasErrors(['conflict'], null, 'm05');
        $this->assertSame(0, $draft->items()->count());

        $this->get(route('seats.index', ['tab' => 'fees', 'fee_version' => $draft->id]))->assertOk();
    }

    public function test_item_validation(): void
    {
        $draft = FeeSchedule::create(['organization_id' => $this->primaryOrg()->id, 'academic_year_id' => $this->freshYear()->id, 'version' => 1, 'status' => 'draft']);

        $this->actingAs($this->primaryAdmin())
            ->post(route('seats.fee_schedules.items.store', $draft), ['name' => '', 'periodicity' => 'weekly', 'scope' => 'all_grades', 'mandatory' => 1])
            ->assertSessionHasErrors(['name', 'periodicity', 'amount'], null, 'm05');
    }

    public function test_api_fee_schedules(): void
    {
        $year = $this->freshYear();
        $h = $this->admin();

        $id = $this->postJson('/api/v1/seats/fee-schedules', ['academic_year_id' => $year->id], $h)->assertCreated()->json('data.id');
        $this->postJson("/api/v1/seats/fee-schedules/{$id}/items", ['name' => 'زي', 'amount' => 1800, 'periodicity' => 'once', 'mandatory' => false, 'scope' => 'all_grades'], $h)
            ->assertCreated()->assertJsonPath('data.amount', 1800);
        $this->postJson("/api/v1/seats/fee-schedules/{$id}/publish", [], $h)->assertStatus(409)->assertJsonPath('errors.0.code', FeeScheduleService::NOT_APPROVED);
        $this->postJson("/api/v1/seats/fee-schedules/{$id}/approve", [], $h)->assertOk()->assertJsonPath('data.status', 'approved');
        $this->postJson("/api/v1/seats/fee-schedules/{$id}/publish", [], $h)->assertOk()->assertJsonPath('data.published', true);
        $this->getJson("/api/v1/seats/fee-schedules/{$id}", $h)->assertOk()->assertJsonPath('data.items.0.name', 'زي');
        $this->getJson('/api/v1/seats/fee-schedules?academic_year_id='.$year->id, $h)->assertOk()->assertJsonCount(1, 'data');

        $rival = $this->rivalTenant();
        $theirs = FeeSchedule::create(['organization_id' => $rival['org']->id, 'academic_year_id' => $rival['year']->id, 'version' => 1, 'status' => 'draft']);
        $this->getJson("/api/v1/seats/fee-schedules/{$theirs->id}", $h)->assertNotFound();
    }
}
