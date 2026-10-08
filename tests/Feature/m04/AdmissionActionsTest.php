<?php

namespace Tests\Feature\m04;

use App\Models\ApplicationDecision;
use App\Models\ApplicationDocumentVersion;
use App\Services\DocumentScanResult;
use App\Services\M04\AdmissionState;
use App\Models\Branch;
use App\Models\Capacity;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M04 — إجراءات الويب: القواعد، التدقيق، الصلاحية، النطاق، والتحقق من المدخلات. */
class AdmissionActionsTest extends TestCase
{
    use M04Fixtures;
    use RefreshDatabase;

    protected $seed = true;

    /* ---------------- المستندات ---------------- */

    public function test_document_approve_reject_and_completion_follow_the_matrix(): void
    {
        $app = $this->m04App(['status' => 'docs_review'], [[true, 'submitted'], [true, 'missing']]);
        [$pending, $missing] = $app->documents->values()->all();
        ApplicationDocumentVersion::recordUpload($pending, null);
        $this->actingAs($this->m04Admin());

        // اعتماد مستند لم يُرفع ممنوع بالسبب.
        $this->post(route('applications.m04.documents.approve', [$app, $missing]))->assertRedirect()->assertSessionHasErrors(['status'], null, 'm04');
        $this->assertSame('missing', $missing->fresh()->status);

        // رفض بلا سبب = تحقق.
        $this->post(route('applications.m04.documents.reject', [$app, $pending]), [])->assertSessionHasErrors(['reason'], null, 'm04');

        $this->post(route('applications.m04.documents.reject', [$app, $pending]), ['reason' => 'الصورة غير واضحة'])->assertRedirect();
        $pending->refresh();
        $this->assertSame('rejected', $pending->status);
        $this->assertSame('الصورة غير واضحة', $pending->rejection_reason);
        $this->assertDatabaseHas('application_document_versions', ['application_document_id' => $pending->id, 'review_status' => 'rejected']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'application.document_rejected']);

        // المرفوض يقبل «طلب استكمال»، والمعتمد لا.
        $this->post(route('applications.m04.documents.completion', [$app, $pending]), ['note' => 'نسخة أوضح'])->assertRedirect();
        $this->assertDatabaseHas('application_completion_requests', ['application_document_id' => $pending->id, 'note' => 'نسخة أوضح', 'fulfilled_at' => null]);

        $this->post(route('applications.m04.documents.completion', [$app, $missing]))->assertRedirect();
        $missing->update(['status' => 'submitted', 'disk' => 'local', 'path' => 'documents/test/m.pdf', 'scan_result' => DocumentScanResult::CLEAN]);
        $this->post(route('applications.m04.documents.approve', [$app, $missing]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('approved', $missing->fresh()->status);
        $this->post(route('applications.m04.documents.completion', [$app, $missing]))->assertSessionHasErrors(['status'], null, 'm04');
    }

    public function test_document_of_another_application_is_404(): void
    {
        $a = $this->m04App();
        $b = $this->m04App();

        $this->actingAs($this->m04Admin())
            ->post(route('applications.m04.documents.approve', [$a, $b->documents->first()]))->assertNotFound();
    }

    public function test_preview_without_stored_file_returns_with_reason(): void
    {
        $app = $this->m04App(['status' => 'docs_review'], [[true, 'submitted']]);
        $app->documents->first()->update(['disk' => null, 'path' => null]);

        $this->actingAs($this->m04Admin())
            ->from(route('applications.show', $app))
            ->get(route('applications.m04.documents.preview', [$app, $app->documents->first()]))
            ->assertRedirect(route('applications.show', $app))
            ->assertSessionHas('sf_toast');
    }

    public function test_approve_requires_a_stored_readable_file(): void
    {
        $app = $this->m04App(['status' => 'docs_review'], [[true, 'submitted'], [true, 'submitted']]);
        [$noFile, $unscanned] = $app->documents->values()->all();
        $noFile->update(['disk' => null, 'path' => null]);
        $unscanned->update(['scan_result' => DocumentScanResult::UNAVAILABLE]);
        $this->actingAs($this->m04Admin());

        // بلا ملف مخزَّن: «معاينة» و«اعتماد» معطّلان معًا بسبب ظاهر.
        $actions = AdmissionState::documentActions($noFile->fresh(), true, true);
        $this->assertFalse($actions['view']['ok']);
        $this->assertFalse($actions['approve']['ok']);
        $this->assertSame(__('m04.why.doc_no_file_to_approve'), $actions['approve']['why']);
        $this->assertTrue($actions['reject']['ok'], 'الرفض مع سبب يبقى متاحًا');

        $this->post(route('applications.m04.documents.approve', [$app, $noFile]))->assertSessionHasErrors(['status'], null, 'm04');
        $this->assertSame('submitted', $noFile->fresh()->status);

        $this->post(route('applications.m04.documents.approve', [$app, $unscanned]))->assertSessionHasErrors(['status'], null, 'm04');
        $this->assertSame('submitted', $unscanned->fresh()->status);

        $unscanned->update(['scan_result' => DocumentScanResult::CLEAN]);
        $this->post(route('applications.m04.documents.approve', [$app, $unscanned]))->assertSessionHasNoErrors();
        $this->assertSame('approved', $unscanned->fresh()->status);
    }

    public function test_attendance_is_refused_before_the_appointment_time(): void
    {
        $app = $this->m04App(['status' => 'evaluation']);
        $future = $this->m04Record($app, 'readiness', ['scheduled_at' => now()->addDays(4)]);
        $this->actingAs($this->m04Admin());

        $actions = AdmissionState::assessmentActions($future, $app->fresh(), true);
        $this->assertFalse($actions['attend']['ok']);
        $this->assertSame(__('m04.why.assess_not_due_yet'), $actions['attend']['why']);

        foreach ([1, 0] as $attended) {
            $this->post(route('applications.m04.assessments.attendance', [$app, $future]), ['attended' => $attended])
                ->assertSessionHasErrors(['action'], null, 'm04');
        }
        $this->assertNull($future->fresh()->attended_at);
        $this->assertSame('pending', $future->fresh()->result);

        // الصفحة تعرض الزر معطّلًا مع السبب.
        $this->get(route('applications.show', ['application' => $app, 'tab' => 'evaluation']))
            ->assertOk()->assertSee(__('m04.why.assess_not_due_yet'));

        $this->travel(5)->days();
        $this->post(route('applications.m04.assessments.attendance', [$app, $future]), ['attended' => 1])->assertSessionHasNoErrors();
        $this->assertNotNull($future->fresh()->attended_at);
    }

    /* ---------------- التقييم ---------------- */

    public function test_send_to_evaluation_requires_ready_stage(): void
    {
        $notReady = $this->m04App(['status' => 'submitted'], [[true, 'missing']]);
        $ready = $this->m04App(['status' => 'docs_review']);
        $this->actingAs($this->m04Admin());

        $this->post(route('applications.m04.send_eval', $notReady))->assertSessionHasErrors(['status'], null, 'm04');
        $this->assertSame('submitted', $notReady->fresh()->status);

        $this->post(route('applications.m04.send_eval', $ready))->assertSessionHasNoErrors();
        $this->assertSame('evaluation', $ready->fresh()->status);
    }

    public function test_assessment_lifecycle_and_send_to_decision(): void
    {
        $app = $this->m04App(['status' => 'docs_review']);
        $this->actingAs($this->m04Admin());
        $when = now()->addDays(2)->format('Y-m-d\TH:i');

        $this->post(route('applications.m04.assessments.schedule', $app), ['kind' => 'nope', 'scheduled_at' => $when])->assertSessionHasErrors(['kind'], null, 'm04');
        $this->post(route('applications.m04.assessments.schedule', $app), ['kind' => 'readiness', 'scheduled_at' => now()->subDay()->format('Y-m-d\TH:i')])->assertSessionHasErrors(['scheduled_at'], null, 'm04');

        $this->post(route('applications.m04.assessments.schedule', $app), ['kind' => 'readiness', 'scheduled_at' => $when])->assertSessionHasNoErrors();
        $this->assertSame('evaluation', $app->fresh()->status);
        $rec = $app->interviews()->firstOrFail();

        // النتيجة قبل الحضور ممنوعة.
        $this->post(route('applications.m04.assessments.result', [$app, $rec]), ['outcome' => 'مستوفٍ', 'recommendation' => 'recommended'])
            ->assertSessionHasErrors(['action'], null, 'm04');
        // الرفع للقرار ممنوع والتقييم لم يكتمل.
        $this->post(route('applications.m04.send_decision', $app))->assertSessionHasErrors(['status'], null, 'm04');

        // الحضور لا يُسجَّل قبل أن يحين الموعد.
        $this->post(route('applications.m04.assessments.attendance', [$app, $rec]), ['attended' => 1])->assertSessionHasErrors(['action'], null, 'm04');
        $this->travel(3)->days();
        $this->post(route('applications.m04.assessments.attendance', [$app, $rec]), ['attended' => 1])->assertSessionHasNoErrors();
        $this->travelBack();
        $this->post(route('applications.m04.assessments.result', [$app, $rec]), ['outcome' => 'مستوفٍ', 'recommendation' => 'bad'])->assertSessionHasErrors(['recommendation'], null, 'm04');
        $this->post(route('applications.m04.assessments.result', [$app, $rec]), ['outcome' => 'مستوفٍ', 'recommendation' => 'recommended', 'internal_note' => 'متابعة لغوية'])->assertSessionHasNoErrors();
        $this->post(route('applications.m04.assessments.approve', [$app, $rec]))->assertSessionHasNoErrors();
        $this->assertNotNull($rec->fresh()->outcome_approved_at);
        $this->post(route('applications.m04.assessments.approve', [$app, $rec]))->assertSessionHasErrors(['action'], null, 'm04');

        // المكوّن المُفعَّل الثاني (مقابلة ولي الأمر) لم يُجدول بعد.
        $this->post(route('applications.m04.send_decision', $app))->assertSessionHasErrors(['status'], null, 'm04');

        $this->post(route('applications.m04.assessments.schedule', $app), ['kind' => 'parent_interview', 'scheduled_at' => $when])->assertSessionHasNoErrors();
        $second = $app->interviews()->where('kind', 'parent_interview')->firstOrFail();
        $this->travel(3)->days();
        $this->post(route('applications.m04.assessments.attendance', [$app, $second]), ['attended' => 0])->assertSessionHasNoErrors();
        $this->travelBack();
        $this->assertSame('no_show', $second->fresh()->result);
        $this->post(route('applications.m04.assessments.reschedule', [$app, $second]), ['scheduled_at' => $when])->assertSessionHasNoErrors();
        $this->assertSame('pending', $second->fresh()->result);
        $this->travel(3)->days();
        $this->post(route('applications.m04.assessments.attendance', [$app, $second]), ['attended' => 1]);
        $this->post(route('applications.m04.assessments.result', [$app, $second]), ['outcome' => 'موصى بالقبول', 'recommendation' => 'recommended']);

        $this->post(route('applications.m04.send_decision', $app))->assertSessionHasNoErrors();
        $this->assertSame('decision', $app->fresh()->status);
        $this->assertNull($app->fresh()->decision_type, 'المُقيّم يوصي ولا يقرّر');
    }

    /* ---------------- القرار ---------------- */

    public function test_decision_requires_reason_complete_processing_and_versions_on_revise(): void
    {
        $incomplete = $this->m04App(['status' => 'decision'], [[true, 'submitted']]);
        $app = $this->m04ReadyForDecision();
        $this->actingAs($this->m04Admin());

        $this->post(route('applications.m04.decisions.issue', $app), ['decision_type' => 'accept'])->assertSessionHasErrors(['reason'], null, 'm04');
        $this->post(route('applications.m04.decisions.issue', $incomplete), ['decision_type' => 'accept', 'reason' => 'x'])->assertSessionHasErrors(['decision_type'], null, 'm04');
        $this->assertNull($incomplete->fresh()->decision_type);

        $this->post(route('applications.m04.decisions.issue', $app), ['decision_type' => 'accept', 'reason' => 'استوفى المتطلبات'])->assertSessionHasNoErrors();
        $app->refresh();
        $this->assertSame('accept', $app->decision_type);
        $this->assertTrue($app->seat_hold_until->isFuture());
        $this->assertDatabaseHas('application_decisions', ['application_id' => $app->id, 'version' => 1, 'reason' => 'استوفى المتطلبات', 'source' => 'manual']);

        // الإصدار الثاني لا يُصدر قراراً أول ثانياً.
        $this->post(route('applications.m04.decisions.issue', $app), ['decision_type' => 'reject', 'reason' => 'x'])->assertSessionHasErrors(['decision_type'], null, 'm04');

        $this->post(route('applications.m04.decisions.revise', $app), ['decision_type' => 'reject', 'reason' => 'إعادة نظر'])->assertSessionHasNoErrors();
        $app->refresh();
        $this->assertSame('reject', $app->decision_type);
        $this->assertNull($app->seat_hold_until, 'تحويل القبول إلى رفض يحرّر الحجز');
        $this->assertSame(2, ApplicationDecision::where('application_id', $app->id)->count());
        $this->assertNotNull(ApplicationDecision::where('application_id', $app->id)->where('version', 1)->value('superseded_at'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'application.decision_revised']);
    }

    public function test_legacy_decision_endpoint_also_writes_a_version(): void
    {
        $app = $this->m04ReadyForDecision();
        $this->actingAs($this->m04Admin())->post(route('applications.decision', $app), ['decision_type' => 'waitlist'])->assertRedirect();
        $this->assertDatabaseHas('application_decisions', ['application_id' => $app->id, 'version' => 1, 'decision_type' => 'waitlist', 'source' => 'legacy']);
    }

    /* ---------------- الحجز والتسجيل والاستثناءات ---------------- */

    public function test_hold_release_rehold_extend_enroll_once(): void
    {
        $app = $this->m04ReadyForDecision(['decision_type' => 'accept', 'decided_at' => now(), 'seat_hold_until' => now()->addDays(3), 'hold_started_at' => now()]);
        $this->actingAs($this->m04Admin());

        $this->post(route('applications.m04.hold', $app))->assertSessionHasErrors(['action'], null, 'm04');

        $this->post(route('applications.m04.hold.extend', $app), ['until' => now()->addDay()->toDateString(), 'reason' => 'x'])->assertSessionHasErrors(['until'], null, 'm04');
        $this->post(route('applications.m04.hold.extend', $app), ['until' => now()->addDays(10)->toDateString()])->assertSessionHasErrors(['reason'], null, 'm04');
        $this->post(route('applications.m04.hold.extend', $app), ['until' => now()->addDays(10)->toDateString(), 'reason' => 'طلب ولي الأمر'])->assertSessionHasNoErrors();
        $this->assertSame(now()->addDays(10)->toDateString(), $app->fresh()->seat_hold_until->toDateString());

        $this->post(route('applications.m04.hold.release', $app), ['reason' => 'لا رد'])->assertSessionHasNoErrors();
        $this->assertNull($app->fresh()->seat_hold_until);
        $this->post(route('applications.m04.enroll', $app))->assertSessionHasErrors(['action'], null, 'm04');

        $this->post(route('applications.m04.hold', $app))->assertSessionHasNoErrors();
        $this->assertTrue($app->fresh()->seat_hold_until->isFuture());

        $this->post(route('applications.m04.enroll', $app), ['registration_number' => 'R-2026-0001'])->assertSessionHasNoErrors();
        $app->refresh();
        $this->assertSame('enrolled', $app->status);
        $this->assertSame('R-2026-0001', $app->registration_number);
        $this->assertSame(1, \App\Services\M04\AdmissionState::seatsConsumed($app->load('exceptionRecords')));

        // تكرار الضغط لا يُنتج تسجيلاً ثانياً.
        $this->post(route('applications.m04.enroll', $app))->assertSessionHasErrors(['action'], null, 'm04');
        $this->assertSame('R-2026-0001', $app->fresh()->registration_number);
    }

    public function test_hold_refused_when_no_seat_available(): void
    {
        $app = $this->m04ReadyForDecision(['decision_type' => 'accept', 'decided_at' => now(), 'hold_released_at' => now()]);
        Capacity::create(['organization_id' => $app->organization_id, 'branch_id' => $app->branch_id, 'academic_year_id' => $app->academic_year_id, 'grade' => 'KG2', 'approved' => 0, 'status' => 'active']);

        $this->actingAs($this->m04Admin())->post(route('applications.m04.hold', $app))->assertSessionHasErrors(['action'], null, 'm04');
        $this->assertNull($app->fresh()->seat_hold_until);
    }

    public function test_exceptions_record_reason_and_effect(): void
    {
        $app = $this->m04ReadyForDecision(['decision_type' => 'accept', 'decided_at' => now(), 'seat_hold_until' => now()->addDays(3)]);
        $this->actingAs($this->m04Admin());

        $this->post(route('applications.m04.exceptions', $app), ['kind' => 'withdrawal'])->assertSessionHasErrors(['reason'], null, 'm04');
        $this->post(route('applications.m04.exceptions', $app), ['kind' => 'enrollment_cancelled', 'reason' => 'x'])->assertSessionHasErrors(['kind'], null, 'm04');

        $this->post(route('applications.m04.exceptions', $app), ['kind' => 'withdrawal', 'reason' => 'اختار مدرسة أخرى'])->assertSessionHasNoErrors();
        $app->refresh()->load('exceptionRecords');
        $this->assertSame('withdrawn', $app->status);
        $this->assertNull($app->seat_hold_until);
        $this->assertSame('cancelled', \App\Services\M04\AdmissionState::enrollmentState($app));
        $this->assertDatabaseHas('application_exceptions', ['application_id' => $app->id, 'kind' => 'withdrawal', 'effect' => 'withdrawn']);

        $this->post(route('applications.m04.exceptions', $app), ['kind' => 'withdrawal', 'reason' => 'مكرر'])->assertSessionHasErrors(['action'], null, 'm04');
    }

    public function test_assign_validates_member_of_same_org(): void
    {
        $app = $this->m04App();
        $admin = $this->m04Admin();
        $other = User::factory()->create(['organization_id' => Organization::create(['name' => 'X', 'slug' => 'x-org', 'status' => 'active'])->id]);

        $this->actingAs($admin)->post(route('applications.m04.assign', $app), ['assigned_to' => $other->id])->assertSessionHasErrors(['assigned_to'], null, 'm04');
        $this->post(route('applications.m04.assign', $app), ['assigned_to' => $admin->id])->assertSessionHasNoErrors();
        $this->assertSame($admin->id, $app->fresh()->assigned_to);
        $this->post(route('applications.m04.assign', $app), ['assigned_to' => ''])->assertSessionHasNoErrors();
        $this->assertNull($app->fresh()->assigned_to);
    }

    /* ---------------- الصلاحيات والنطاق ---------------- */

    public function test_actions_require_record_permission_and_branch_scope(): void
    {
        $admin = $this->m04Admin();
        $branches = Branch::where('organization_id', $admin->organization_id)->orderBy('id')->get();
        $app = $this->m04ReadyForDecision();
        $doc = $app->documents->first();

        $viewer = $this->m04User(['m04.screen']);
        $this->actingAs($viewer)->post(route('applications.m04.decisions.issue', $app), ['decision_type' => 'accept', 'reason' => 'x'])->assertStatus(403);
        $this->post(route('applications.m04.documents.approve', [$app, $doc]))->assertStatus(403);
        $this->post(route('applications.m04.hold', $app))->assertStatus(403);
        $this->assertNull($app->fresh()->decision_type);

        $outOfScope = $this->m04User(['m04.screen', 'm04.record'], [$branches[1]->id]);
        $this->actingAs($outOfScope)->post(route('applications.m04.decisions.issue', $app), ['decision_type' => 'accept', 'reason' => 'x'])->assertStatus(403);

        $recordOnly = $this->m04User(['m04.screen', 'm04.record']);
        $this->actingAs($recordOnly)->get(route('applications.m04.documents.preview', [$app, $doc]))->assertStatus(403);

        // نقص الصلاحية يظهر زرًا معطّلًا بسببه، لا يختفي.
        $this->actingAs($viewer)->get(route('applications.show', ['application' => $app, 'tab' => 'decision']))
            ->assertOk()->assertSee(__('m04.why.no_record_permission'));
    }

    public function test_other_organization_cannot_act(): void
    {
        $app = $this->m04ReadyForDecision();
        $org = Organization::create(['name' => 'Other', 'slug' => 'other-m04', 'status' => 'active']);
        $user = User::factory()->create(['organization_id' => $org->id, 'is_active' => true]);

        $this->actingAs($user)->post(route('applications.m04.decisions.issue', $app), ['decision_type' => 'accept', 'reason' => 'x'])->assertStatus(403);
    }

    public function test_single_row_export_requires_permission(): void
    {
        $app = $this->m04App();
        $res = $this->actingAs($this->m04Admin())->get(route('applications.export', ['application' => $app->id]));
        $res->assertOk();
        $csv = $res->streamedContent();
        $this->assertStringContainsString($app->reference, $csv);
        $this->assertSame(2, substr_count(trim($csv), "\n") + 1);

        $this->actingAs($this->m04User(['m04.screen', 'm04.record']))->get(route('applications.export', ['application' => $app->id]))->assertStatus(403);
    }
}
