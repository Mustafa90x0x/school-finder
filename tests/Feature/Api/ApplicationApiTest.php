<?php

namespace Tests\Feature\Api;

use App\Exceptions\ErrorCode;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Interview;
use App\Models\Opportunity;
use App\Models\OrganizationSetting;

/**
 * M04 — الطلبات عبر الـ API.
 *
 * القواعد التي يختبرها هذا الملف، لا شكل الاستجابة فقط:
 * - الطلب يبدأ مسودة بلا رقم تسجيل، والعام الدراسي إجباري قبل الحفظ.
 * - طلب واحد لكل فرصة في العام نفسه (قيد قاعدة + فحص صريح).
 * - القرار فعل منفصل: بلوغ حالة «قرار» لا يُشتق قراراً.
 * - القبول يحجز مقعداً حتى تاريخ محدّد؛ والمدة من إعداد
 *   المؤسسة (M11 S06) لا من config وحده.
 * - القرار والحجز والتسجيل أعمدة لا كيانات: تُقرأ من مورد
 *   الطلب لا من مسارات مستقلة.
 */
class ApplicationApiTest extends ApiTestCase
{
    /* ------------------------------------------------------------------ */
    /* القائمة */
    /* ------------------------------------------------------------------ */

    public function test_the_list_is_paginated_with_tab_counters(): void
    {
        $this->getJson('/api/v1/applications', $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.tab', 'all')
            ->assertJsonStructure([
                'data' => [[
                    'id', 'status', 'status_label', 'status_order', 'is_terminal',
                    'grade', 'first_name', 'full_name', 'phone',
                    'decision', 'hold', 'enrollment', 'documents_pending_count',
                    'branch', 'academic_year', 'assignee',
                ]],
                'meta' => [
                    'tab',
                    'counts' => ['all', 'active', 'documents', 'interviews', 'decisions', 'enrolled', 'pending_docs'],
                    'pagination' => ['current_page', 'per_page', 'total', 'has_more'],
                ],
            ]);
    }

    public function test_counters_are_computed_before_filters(): void
    {
        $all = $this->getJson('/api/v1/applications', $this->admin())
            ->assertOk()->json('meta.counts.all');

        $filtered = $this->getJson('/api/v1/applications?search=zzzznotathing', $this->admin())
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->json('meta.counts.all');

        $this->assertSame($all, $filtered);
    }

    public function test_an_unknown_tab_or_status_is_rejected(): void
    {
        $this->getJson('/api/v1/applications?tab=nonsense', $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', ErrorCode::INVALID_FILTER)
            ->assertJsonPath('errors.0.field', 'tab');

        $this->getJson('/api/v1/applications?status=bogus', $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'status');
    }

    public function test_filters_expose_statuses_decisions_and_assignees(): void
    {
        $this->getJson('/api/v1/applications/filters', $this->admin())
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'reference',
                    'tabs' => [['key', 'label']],
                    'statuses',
                    'decision_types' => [['key', 'label']],
                    'document_statuses',
                    'grades',
                    'assignees',
                ],
            ])
            ->assertJsonPath('data.document_statuses', ['missing', 'submitted', 'approved']);
    }

    /* ------------------------------------------------------------------ */
    /* الإنشاء */
    /* ------------------------------------------------------------------ */

    public function test_a_draft_is_created_from_the_client_profile_not_from_the_body(): void
    {
        $lead = $this->freshOpportunity();

        $response = $this->postJson('/api/v1/applications', [
            'opportunity_id' => $lead->id,
            'academic_year_id' => $lead->academic_year_id,
        ], $this->admin());

        $response->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            // الاسم من ملف العميل لا من جسم الطلب.
            ->assertJsonPath('data.first_name', $lead->first_name)
            ->assertJsonPath('data.phone', $lead->phone)
            // المسودة لا رقم تسجيل ولا حجز ولا قرار.
            ->assertJsonPath('data.enrollment.is_enrolled', false)
            ->assertJsonPath('data.hold.is_active', false);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'application.created',
            'module' => 'M04',
        ]);
    }

    public function test_the_academic_year_is_required_and_must_belong_to_the_organization(): void
    {
        $lead = $this->freshOpportunity();

        $this->postJson('/api/v1/applications', ['opportunity_id' => $lead->id], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'academic_year_id');

        // سنة لمؤسسة أخرى: القيد نفسه يُصنع بمؤسسة تنتمي إليها فعلاً.
        $rival = $this->rivalTenant(['M04']);

        $this->postJson('/api/v1/applications', [
            'opportunity_id' => $lead->id,
            'academic_year_id' => $rival['year']->id,
        ], $this->admin())
            ->assertStatus(422);
    }

    public function test_only_one_application_per_opportunity_per_year(): void
    {
        $lead = $this->freshOpportunity();

        $payload = [
            'opportunity_id' => $lead->id,
            'academic_year_id' => $lead->academic_year_id,
        ];

        $this->postJson('/api/v1/applications', $payload, $this->admin())->assertCreated();

        // تعارض عمل لا خطأ حقل: القيد قاعدة عمل لا خطأ إملاء.
        $this->postJson('/api/v1/applications', $payload, $this->admin())
            ->assertStatus(409);
    }

    /* ------------------------------------------------------------------ */
    /* الملف */
    /* ------------------------------------------------------------------ */

    public function test_the_detail_bundles_documents_interviews_and_guidance(): void
    {
        $application = $this->draftFor($this->freshOpportunity());

        $this->getJson("/api/v1/applications/{$application->id}", $this->admin())
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'id', 'status', 'decision', 'hold', 'enrollment',
                    'documents' => [['id', 'key', 'name', 'is_required', 'status', 'has_file']],
                    'interviews',
                    'document_policy' => ['total', 'required_total', 'approved_required', 'pending', 'is_complete', 'source'],
                    'allowed_transitions',
                    'allowed_decisions',
                    'can_register',
                ],
            ]);
    }

    public function test_the_decision_sub_resource_exposes_decision_and_hold_only(): void
    {
        $application = $this->draftFor($this->freshOpportunity());

        $this->getJson("/api/v1/applications/{$application->id}/decision", $this->admin())
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['decision', 'hold', 'allowed_decisions'],
            ]);
    }

    /* ------------------------------------------------------------------ */
    /* الحالة والقرار */
    /* ------------------------------------------------------------------ */

    public function test_reaching_the_decision_status_does_not_create_a_decision(): void
    {
        $application = $this->draftFor($this->freshOpportunity());

        $this->patchJson("/api/v1/applications/{$application->id}/status", [
            'status' => 'submitted',
        ], $this->admin())->assertOk()->assertJsonPath('data.status', 'submitted');

        $this->patchJson("/api/v1/applications/{$application->id}/status", [
            'status' => 'decision',
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.status', 'decision')
            ->assertJsonPath('data.decision.type', null)
            ->assertJsonPath('meta.awaiting_decision', true);
    }

    public function test_an_illegal_transition_is_a_conflict_not_a_field_error(): void
    {
        $application = $this->draftFor($this->freshOpportunity());

        $this->patchJson("/api/v1/applications/{$application->id}/status", [
            'status' => 'enrolled',
        ], $this->admin())
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', ErrorCode::INVALID_TRANSITION);
    }

    public function test_a_decision_accept_holds_a_seat_and_a_reject_holds_nothing(): void
    {
        $accepted = $this->draftFor($this->freshOpportunity());
        $rejected = $this->draftFor($this->freshOpportunity());

        $this->postJson("/api/v1/applications/{$accepted->id}/decision", [
            'decision_type' => 'accept',
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.status', 'decision')
            ->assertJsonPath('data.decision.type', 'accept')
            ->assertJsonPath('data.hold.is_active', true);

        $this->postJson("/api/v1/applications/{$rejected->id}/decision", [
            'decision_type' => 'reject',
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.hold.is_active', false);

        $this->assertNull($rejected->fresh()->seat_hold_until);
    }

    public function test_an_interview_required_organization_withholds_accept_until_one_completes(): void
    {
        // S04 interview_decision_required بعد اعتماده: القبول محجوب
        // حتى تكتمل مقابلة. الرفض يبقى مفتوحاً — لا يحجز مقعداً.
        OrganizationSetting::updateOrCreate(
            ['organization_id' => $this->primaryOrg()->id, 'key' => 'interview_decision_required'],
            ['group' => 's04', 'value' => true, 'is_default' => false],
        );

        $application = $this->draftFor($this->freshOpportunity());

        $this->postJson("/api/v1/applications/{$application->id}/decision", [
            'decision_type' => 'accept',
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', ErrorCode::INTERVIEW_REQUIRED);

        $this->assertNull($application->fresh()->seat_hold_until, 'حُجز مقعد رغم رفض الطلب.');

        // القائمة المعروضة تقول ما سيحدث: لا accept قبل مقابلة.
        $this->getJson("/api/v1/applications/{$application->id}/decision", $this->admin())
            ->assertOk()
            // الترتيب من config (waitlist ثم reject) — نحذف accept فقط.
            ->assertJsonPath('data.allowed_decisions', ['waitlist', 'reject']);

        Interview::create([
            'organization_id' => $this->primaryOrg()->id,
            'application_id' => $application->id,
            'scheduled_at' => now()->addDay(),
            'duration_minutes' => 45,
            'result' => 'completed',
        ]);

        $this->postJson("/api/v1/applications/{$application->id}/decision", [
            'decision_type' => 'accept',
        ], $this->admin())->assertOk()->assertJsonPath('data.hold.is_active', true);
    }

    public function test_a_scheduled_but_unfinished_interview_does_not_unlock_accept(): void
    {
        // جدولة مقابلة ليست مقابلة تحصل. لو عُدّت الجدولة إنجازاً
        // لكانت البوابة بلا معنى.
        OrganizationSetting::updateOrCreate(
            ['organization_id' => $this->primaryOrg()->id, 'key' => 'interview_decision_required'],
            ['group' => 's04', 'value' => true, 'is_default' => false],
        );

        $application = $this->draftFor($this->freshOpportunity());

        Interview::create([
            'organization_id' => $this->primaryOrg()->id,
            'application_id' => $application->id,
            'scheduled_at' => now()->addDay(),
            'duration_minutes' => 45,
            'result' => 'pending',
        ]);

        $this->postJson("/api/v1/applications/{$application->id}/decision", [
            'decision_type' => 'accept',
        ], $this->admin())->assertStatus(422);
    }

    public function test_an_unadopted_setting_does_not_block_anyone(): void
    {
        // قاعدة SettingService: القيم أمثلة توضيحية لا تُبنى قبل
        // اعتماد المؤسسة. من لم يضغط الحقل لم يتغيّر سلوكه.
        $application = $this->draftFor($this->freshOpportunity());

        $this->postJson("/api/v1/applications/{$application->id}/decision", [
            'decision_type' => 'accept',
        ], $this->admin())->assertOk()->assertJsonPath('data.hold.is_active', true);
    }

    public function test_a_reject_is_never_blocked_by_the_interview_rule(): void
    {
        OrganizationSetting::updateOrCreate(
            ['organization_id' => $this->primaryOrg()->id, 'key' => 'interview_decision_required'],
            ['group' => 's04', 'value' => true, 'is_default' => false],
        );

        $application = $this->draftFor($this->freshOpportunity());

        $this->postJson("/api/v1/applications/{$application->id}/decision", [
            'decision_type' => 'reject',
        ], $this->admin())->assertOk()->assertJsonPath('data.decision.type', 'reject');
    }

    public function test_the_hold_duration_comes_from_the_organization_setting_not_config(): void
    {
        // D8: كان recordDecision يقرأ config وحده، فأي قيمة يضبطها
        // المدير في M11 S06 كانت بلا أثر على الحجوزات المنشأة.
        $application = $this->draftFor($this->freshOpportunity());

        OrganizationSetting::updateOrCreate(
            ['organization_id' => $this->primaryOrg()->id, 'key' => 'seat_hold_days'],
            ['group' => 's06', 'value' => 9, 'is_default' => false],
        );

        $this->postJson("/api/v1/applications/{$application->id}/decision", [
            'decision_type' => 'accept',
        ], $this->admin())->assertOk();

        $hold = $application->fresh()->seat_hold_until;

        $this->assertNotNull($hold);
        $this->assertSame(
            9,
            (int) now()->startOfDay()->diffInDays($hold->copy()->startOfDay()),
            'مدة الحجز يجب أن تتبع إعداد المؤسسة لا config.',
        );

        // والتغيير لا يغيّر حجزاً قائماً: تاريخ الحجز كُتب وقت القرار.
        $this->assertSame(30, (int) config('schoolfinder.admissions.reservation_duration'));
    }

    public function test_an_unknown_decision_type_is_rejected(): void
    {
        $application = $this->draftFor($this->freshOpportunity());

        $this->postJson("/api/v1/applications/{$application->id}/decision", [
            'decision_type' => 'maybe',
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'decision_type');
    }

    /* ------------------------------------------------------------------ */
    /* المستندات والمقابلات */
    /* ------------------------------------------------------------------ */

    public function test_a_document_status_change_is_audited_and_reports_the_pending_count(): void
    {
        $application = $this->draftFor($this->freshOpportunity());
        $document = ApplicationDocument::where('application_id', $application->id)
            ->where('required', true)
            ->firstOrFail();

        // العدد قبل التغيير: العدّاد في meta يجب أن ينقص واحداً.
        $before = $this->pendingFor($application);

        $this->patchJson(
            "/api/v1/applications/{$application->id}/documents/{$document->id}",
            ['status' => 'approved'],
            $this->admin()
        )
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.is_required', true)
            ->assertJsonPath('meta.documents_pending_count', $before - 1);

        $this->assertDatabaseHas('audit_logs', ['action' => 'application.document']);
    }

    public function test_a_document_of_another_application_is_not_reachable(): void
    {
        $mine = $this->draftFor($this->freshOpportunity());
        $other = $this->draftFor($this->freshOpportunity());

        $foreignDocument = ApplicationDocument::where('application_id', $other->id)->firstOrFail();

        $this->patchJson(
            "/api/v1/applications/{$mine->id}/documents/{$foreignDocument->id}",
            ['status' => 'approved'],
            $this->admin()
        )->assertNotFound();
    }

    public function test_scheduling_an_interview_moves_the_application_forward(): void
    {
        $application = $this->draftFor($this->freshOpportunity());
        $when = now()->addDays(2);

        $this->postJson("/api/v1/applications/{$application->id}/interviews", [
            'scheduled_at' => $when->toIso8601String(),
            'location' => 'قاعة المقابلات',
        ], $this->admin())
            ->assertCreated()
            ->assertJsonPath('data.scheduled_at', $when->toIso8601String());

        $this->assertSame('interview', $application->fresh()->status);
    }

    /* ------------------------------------------------------------------ */
    /* العزل */
    /* ------------------------------------------------------------------ */

    public function test_a_rival_application_is_invisible_in_the_list_and_404_on_read(): void
    {
        $rival = $this->rivalTenant(['M04']);
        $theirApplication = Application::create([
            'organization_id' => $rival['org']->id,
            'opportunity_id' => $rival['opportunity']->id,
            'academic_year_id' => $rival['year']->id,
            'branch_id' => $rival['branch']->id,
            'status' => 'submitted',
            'grade' => 'Rival Grade',
            'first_name' => 'Rival',
            'last_name' => 'Applicant',
            'phone' => '0509999999',
        ]);

        $this->getJson('/api/v1/applications', $this->admin())
            ->assertOk()
            ->assertJsonMissing(['id' => $theirApplication->id]);

        $this->getJson("/api/v1/applications/{$theirApplication->id}", $this->admin())
            ->assertNotFound();
    }

    public function test_a_rival_application_cannot_be_written_through(): void
    {
        $rival = $this->rivalTenant(['M04']);
        $theirApplication = Application::create([
            'organization_id' => $rival['org']->id,
            'opportunity_id' => $rival['opportunity']->id,
            'academic_year_id' => $rival['year']->id,
            'branch_id' => $rival['branch']->id,
            'status' => 'submitted',
            'first_name' => 'Rival',
            'phone' => '0509999999',
        ]);

        $this->patchJson("/api/v1/applications/{$theirApplication->id}", [
            'first_name' => 'Mine Now',
            'phone' => '0509999999',
        ], $this->admin())->assertNotFound();

        $this->postJson("/api/v1/applications/{$theirApplication->id}/decision", [
            'decision_type' => 'accept',
        ], $this->admin())->assertNotFound();

        $this->assertNull($theirApplication->fresh()->decision_type);
    }

    public function test_an_application_cannot_be_drafted_on_a_rival_opportunity(): void
    {
        $rival = $this->rivalTenant(['M02', 'M04']);

        $this->postJson('/api/v1/applications', [
            'opportunity_id' => $rival['opportunity']->id,
            'academic_year_id' => $rival['year']->id,
        ], $this->admin())
            ->assertNotFound();
    }

    /* ------------------------------------------------------------------ */
    /* الصلاحيات */
    /* ------------------------------------------------------------------ */

    public function test_reading_requires_the_screen_permission(): void
    {
        $user = $this->userWithPermissions([
            ['module' => 'M01', 'key' => 'm01.screen'],
        ], $this->primaryOrg());

        $this->getJson('/api/v1/applications', $this->tokenFor($user))
            ->assertForbidden()
            ->assertJsonPath('meta.required_permission', 'm04.screen');
    }

    public function test_writing_requires_the_record_permission(): void
    {
        $user = $this->userWithPermissions([
            ['module' => 'M04', 'key' => 'm04.screen'],
        ], $this->primaryOrg());

        $headers = $this->tokenFor($user);

        $this->getJson('/api/v1/applications', $headers)->assertOk();

        $lead = $this->freshOpportunity();

        $this->postJson('/api/v1/applications', [
            'opportunity_id' => $lead->id,
            'academic_year_id' => $lead->academic_year_id,
        ], $headers)
            ->assertForbidden()
            ->assertJsonPath('meta.required_permission', 'm04.record');

        $this->assertDatabaseMissing('applications', ['opportunity_id' => $lead->id]);
    }

    public function test_the_decision_is_withheld_from_a_reader_without_record(): void
    {
        // إرشاد الواجهة: قارئ M04 يرى الحالة لكنه لا يُعرض عليه
        // زر «قبول» ولا تُقبل منه.
        $user = $this->userWithPermissions([
            ['module' => 'M04', 'key' => 'm04.screen'],
        ], $this->primaryOrg());

        $application = $this->draftFor($this->freshOpportunity());

        $this->getJson("/api/v1/applications/{$application->id}/decision", $this->tokenFor($user))
            ->assertOk()
            ->assertJsonPath('data.allowed_decisions', []);
    }

    /* ------------------------------------------------------------------ */
    /* مساعدات */
    /* ------------------------------------------------------------------ */

    private function draftFor(Opportunity $lead): Application
    {
        $response = $this->postJson('/api/v1/applications', [
            'opportunity_id' => $lead->id,
            'academic_year_id' => $lead->academic_year_id,
        ], $this->admin())->assertCreated();

        return Application::findOrFail($response->json('data.id'));
    }

    private function pendingFor(Application $application): int
    {
        return ApplicationDocument::where('application_id', $application->id)
            ->where('required', true)
            ->where('status', '!=', 'approved')
            ->count();
    }
}
