<?php

namespace Tests\Feature\Fx3Adm;

use App\Models\SeatHold;
use App\Services\M04\AdmissionState;
use App\Services\M04\ApplicationTimeline;
use App\Support\ArabicCount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\m04\M04Fixtures;
use Tests\TestCase;

/** جولة الإصلاح 3 (M04/M05): رقم الحجز من سجلّه الفعلي، خطوات التقييم في «مسار الطلب»، «أثر الخطوتين»، مطابقة العدد. */
class AdmissionHoldsAndStepsTest extends TestCase
{
    use M04Fixtures;
    use RefreshDatabase;

    protected $seed = true;

    public function test_enroll_queue_reads_hold_number_and_status_from_the_seat_hold_record(): void
    {
        $admin = $this->m04Admin();
        // سجلّات حجز سابقة تجعل معرّف السجل يختلف عن معرّف الطلب.
        $this->actingAs($admin)->get('/seats?tab=reservations')->assertOk();

        $app = $this->m04ReadyForDecision(['decision_type' => 'accept', 'decided_at' => now(), 'seat_hold_until' => now()->addDays(10)]);
        $hold = AdmissionState::holdRecord($app);

        $this->assertNotNull($hold);
        $this->assertSame('active', $hold->status);
        $this->assertSame(1, SeatHold::where('application_id', $app->id)->count());
        $this->assertSame($hold->number, AdmissionState::holdNumber($app));
        $derived = 'S-'.now()->year.'-'.str_pad((string) $app->id, 4, '0', STR_PAD_LEFT);
        $this->assertNotSame($derived, $hold->number, 'الرقم لا يُشتق من رقم الطلب');

        $html = $this->get('/applications?tab=enrolled')->assertOk()->getContent();
        $this->assertStringContainsString($hold->number, $html);
        $this->assertStringContainsString('#hold-'.$hold->id, $html);
        $this->assertStringNotContainsString('>'.$derived.'<', $html);

        // الرابط يصل إلى السجل نفسه في شاشة حجوزات المقاعد.
        $this->get('/seats?tab=reservations&year='.$hold->academic_year_id)->assertOk()->assertSee('id="hold-'.$hold->id.'"', false);
    }

    public function test_accepted_then_withdrawn_without_hold_shows_no_cancelled_hold(): void
    {
        $app = $this->m04ReadyForDecision(['decision_type' => 'accept', 'decided_at' => now(), 'hold_started_at' => now(), 'status' => 'withdrawn']);

        $this->assertSame('none', AdmissionState::holdState($app));
        $this->assertNull(AdmissionState::holdNumber($app));
        $this->assertSame(0, SeatHold::where('application_id', $app->id)->count());
        // M05 لا يرى حجزًا لهذا الطلب أيضًا.
        $this->actingAs($this->m04Admin())->get('/seats?tab=reservations')->assertOk();
        $this->assertSame(0, SeatHold::where('application_id', $app->id)->count());
    }

    public function test_m04_release_and_rehold_are_the_same_records_m05_shows(): void
    {
        $app = $this->m04ReadyForDecision(['decision_type' => 'accept', 'decided_at' => now(), 'seat_hold_until' => now()->addDays(3)]);
        $this->actingAs($this->m04Admin());

        $this->post(route('applications.m04.hold.release', $app), ['reason' => 'لا رد'])->assertSessionHasNoErrors();
        $first = SeatHold::where('application_id', $app->id)->orderBy('id')->first();
        $this->assertSame('released', $first->status);
        $this->assertSame('لا رد', $first->release_reason);
        $this->assertSame('released', AdmissionState::holdState($app->fresh()));

        $this->post(route('applications.m04.hold', $app))->assertSessionHasNoErrors();
        $fresh = $app->fresh();
        $this->assertSame('active', AdmissionState::holdState($fresh));
        $this->assertSame(2, SeatHold::where('application_id', $app->id)->count());
        $second = SeatHold::where('application_id', $app->id)->orderByDesc('id')->first();
        $this->assertSame($second->number, AdmissionState::holdNumber($fresh));

        // تمديد من ملف الطلب يمدّ السجل نفسه ولا ينشئ حجزًا آخر.
        $until = now()->addDays(40)->startOfMinute();
        $this->post(route('applications.m04.hold.extend', $app), ['until' => $until->toDateString(), 'reason' => 'سفر'])->assertSessionHasNoErrors();
        AdmissionState::holdState($app->fresh());
        $second->refresh();
        $this->assertSame(1, $second->extension_count);
        $this->assertSame(2, SeatHold::where('application_id', $app->id)->count());

        $this->post(route('applications.m04.enroll', $app))->assertSessionHasNoErrors();
        $this->assertSame('converted', AdmissionState::holdState($app->fresh()));
        $this->assertSame('converted', $second->fresh()->status);
    }

    public function test_application_path_lists_enabled_assessment_steps_with_their_real_status(): void
    {
        $app = $this->m04App(['status' => 'docs_review']);
        $labels = collect(ApplicationTimeline::build($app))->pluck('value', 'label');

        $this->assertSame(__('m04.appointment.awaiting'), $labels[__('m04.components.readiness')]);
        $this->assertSame(__('m04.appointment.awaiting'), $labels[__('m04.components.parent_interview')]);

        $this->m04Record($app, 'readiness', ['result' => 'completed', 'attended_at' => now(), 'outcome' => 'مستوفٍ', 'outcome_recorded_at' => now()]);
        $rows = collect(ApplicationTimeline::build($app->fresh()));
        $readiness = $rows->firstWhere('label', __('m04.components.readiness'));
        $this->assertSame(__('m04.appointment.held').' · مستوفٍ', $readiness['value']);
        $this->assertTrue($readiness['done']);
        // الترتيب: بعد المستندات وقبل اكتمال المعالجة.
        $order = $rows->pluck('label')->all();
        $this->assertLessThan(array_search(__('m04.file.p_processing'), $order, true), array_search(__('m04.components.parent_interview'), $order, true));
        $this->assertGreaterThan(array_search(__('m04.file.p_docs'), $order, true), array_search(__('m04.components.readiness'), $order, true));

        $this->actingAs($this->m04Admin())->get(route('applications.show', ['application' => $app, 'tab' => 'overview']))
            ->assertOk()->assertSee(__('m04.components.readiness'))->assertSee(__('m04.components.parent_interview'));
    }

    public function test_steps_impact_counts_steps_without_a_result(): void
    {
        $app = $this->m04App(['status' => 'docs_review']);
        $this->assertSame(2, AdmissionState::stepsWithoutResult($app));

        $this->actingAs($this->m04Admin())->get(route('applications.show', ['application' => $app, 'tab' => 'evaluation']))
            ->assertOk()->assertDontSee(__('m04.file.impact_all_done'))
            ->assertSee(trans_choice('m04.file.impact_pending', 2, ['count' => 2]))->assertSee('خطوتان بلا نتيجة');

        $done = ['result' => 'completed', 'attended_at' => now(), 'outcome' => 'مستوفٍ', 'outcome_recorded_at' => now()];
        $this->m04Record($app, 'readiness', $done);
        $this->assertSame(1, AdmissionState::stepsWithoutResult($app->fresh()));
        $this->m04Record($app, 'parent_interview', $done);
        $this->assertSame(0, AdmissionState::stepsWithoutResult($app->fresh()));
        $this->get(route('applications.show', ['application' => $app, 'tab' => 'evaluation']))->assertSee(__('m04.file.impact_all_done'));
    }

    public function test_day_and_time_counts_agree_in_arabic(): void
    {
        app()->setLocale('ar');
        $this->assertSame('يوم واحد', ArabicCount::days(1));
        $this->assertSame('يومان', ArabicCount::days(2));
        $this->assertSame('5 أيام', ArabicCount::days(5));
        $this->assertSame('30 يومًا', ArabicCount::days(30));
        $this->assertSame('100 يوم', ArabicCount::days(100));
        $this->assertSame('103 أيام', ArabicCount::days(103));
        $this->assertSame('مرة واحدة', ArabicCount::times(1));
        $this->assertSame('3 مرات', ArabicCount::times(3));

        $html = $this->actingAs($this->m04Admin())->get('/seats?tab=reservations')->assertOk()->getContent();
        $this->assertStringNotContainsString('30 أيام', $html);
        $this->assertStringContainsString('30 يومًا من تاريخ القرار', $html);
        $this->assertStringContainsString('مرة واحدة · 5 أيام', $html);
    }
}
