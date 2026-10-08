<?php

namespace Tests\Feature\M02;

use App\Models\Application;
use App\Models\Branch;
use App\Models\Inquiry;
use App\Models\Opportunity;
use App\Services\ApplicationService;
use App\Services\DashboardService;
use App\Services\OpportunityService;
use App\Services\ReportService;
use App\Services\TaskService;
use App\Support\ReportFilter;
use Tests\Feature\Api\ApiTestCase;

/** M02 Phase 2 — إجراءات الويب وصفحاتها: القواعد، النطاق، الصلاحية، ومسار C-2. */
class LeadWebActionsTest extends ApiTestCase
{
    private function secondBranch(): Branch
    {
        return Branch::where('organization_id', $this->primaryOrg()->id)->orderBy('id')->skip(1)->firstOrFail();
    }

    /* ---------------- C-2 ---------------- */

    public function test_web_creates_incomplete_leads_and_shows_them(): void
    {
        $admin = $this->primaryAdmin();

        foreach ([[], ['academic_year_id' => $this->year()->id], ['grade' => 'KG1']] as $i => $extra) {
            $this->actingAs($admin)->post(route('leads.store'), [
                'branch_id' => $this->branch()->id, 'first_name' => 'ناقص'.$i, 'phone' => '050888000'.$i, 'source' => 'phone',
            ] + $extra)->assertRedirect()->assertSessionHasNoErrors();
        }

        $lead = Opportunity::where('phone', '0508880000')->firstOrFail();
        $this->assertNull($lead->academic_year_id);
        $this->assertNull($lead->grade);

        $this->get(route('leads.show', $lead))->assertOk()->assertSee(__('m02.completeness.incomplete'));
        $this->get(route('leads.index', ['tab' => 'all', 'complete' => 'no']))->assertOk()->assertSee('ناقص0');
        $this->get(route('leads.index', ['tab' => 'all', 'cols' => 'all']))->assertOk();

        // استكمال الفرصة الناقصة من الويب.
        $this->patch(route('leads.update', $lead), [
            'first_name' => 'ناقص0', 'phone' => '0508880000', 'grade' => 'KG2', 'academic_year_id' => $this->year()->id,
        ])->assertRedirect();
        $this->assertTrue(OpportunityService::completeness($lead->fresh())['complete']);
    }

    public function test_first_application_save_requires_year_and_existing_complete_leads_work(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->freshOpportunity();
        $lead->forceFill(['academic_year_id' => null])->save();

        try {
            app(ApplicationService::class)->createDraft($admin, ['opportunity_id' => $lead->id, 'academic_year_id' => null]);
            $this->fail('CHOOSE_YEAR_FIRST expected');
        } catch (\App\Exceptions\DomainRuleViolation $e) {
            $this->assertSame(\App\Exceptions\ErrorCode::CHOOSE_YEAR_FIRST, $e->ruleCode);
        }

        $app = app(ApplicationService::class)->createDraft($admin, ['opportunity_id' => $lead->id, 'academic_year_id' => $this->year()->id]);
        $this->assertInstanceOf(Application::class, $app);

        // فرصة مكتملة قائمة: الملف والقائمة كما كانا.
        $existing = Opportunity::whereNotNull('academic_year_id')->whereNotNull('grade')->firstOrFail();
        $this->actingAs($admin)->get(route('leads.show', $existing))->assertOk();
    }

    public function test_reports_and_dashboard_handle_null_year_safely(): void
    {
        $admin = $this->primaryAdmin();
        $orgId = $admin->organization_id;
        $before = app(ReportService::class)->overview(ReportFilter::everything($orgId));

        $lead = $this->freshOpportunity();
        $lead->forceFill(['academic_year_id' => null, 'grade' => null])->save();

        $after = app(ReportService::class)->overview(ReportFilter::everything($orgId));
        $this->assertSame(json_encode(array_keys($before)), json_encode(array_keys($after)));

        $withYear = ReportFilter::make($orgId, null, null, null, $this->year()->id);
        foreach (['overview', 'funnel', 'sources', 'opportunities', 'campaigns'] as $tab) {
            $this->assertIsArray(app(ReportService::class)->{$tab}($withYear));
            $this->assertIsArray(app(ReportService::class)->{$tab}(ReportFilter::everything($orgId)));
        }
        $this->assertIsArray(app(ReportService::class)->campaignResults(ReportFilter::everything($orgId)));
        $this->assertIsArray(app(DashboardService::class)->build($admin, $this->year()));
        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
        $this->getJson("/api/v1/leads/{$lead->id}", $this->admin())->assertOk()->assertJsonPath('data.academic_year', null);
    }

    /* ---------------- إجراءات CRM ---------------- */

    public function test_crm_actions_from_the_lead_file(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->freshOpportunity();
        $this->actingAs($admin);

        $this->patch(route('leads.stage', $lead), ['crm_stage' => 'visit_booked'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('visit_booked', $lead->fresh()->crm_stage);

        $this->post(route('leads.ready', $lead))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('ready', $lead->fresh()->crm_stage);

        $this->post(route('leads.assign_me', $lead))->assertRedirect();
        $this->assertSame($admin->id, (int) $lead->fresh()->assigned_to);

        $this->post(route('leads.notes.store', $lead), ['body' => 'تسأل عن المواصلات'])->assertRedirect();
        $this->post(route('leads.tasks.store', $lead), ['title' => 'اتصال', 'due_at' => now()->addDay()->format('Y-m-d\TH:i')])->assertRedirect()->assertSessionHasNoErrors();

        // الإغلاق ممنوع مع مهام مفتوحة — الخطأ في حقيبة m02 ولا تغيير.
        $this->post(route('leads.close', $lead), ['close_reason' => 'x'])->assertRedirect()->assertSessionHasErrors(['outcome'], null, 'm02');
        $this->assertSame('open', $lead->fresh()->outcome);

        $task = $lead->tasks()->firstOrFail();
        $this->post(route('leads.tasks.action', [$lead, $task, 'complete']), ['result' => ''])->assertSessionHasErrors(['result'], null, 'm02');
        $this->post(route('leads.tasks.action', [$lead, $task, 'complete']), ['result' => 'تم الاتصال'])->assertSessionHasNoErrors();

        $this->post(route('leads.close', $lead), ['close_reason' => ''])->assertSessionHasErrors(['close_reason'], null, 'm02');
        $this->post(route('leads.close', $lead), ['close_reason' => 'لا مقعد مناسب'])->assertSessionHasNoErrors();
        $this->assertSame('closed', $lead->fresh()->outcome);
        $this->post(route('leads.reopen', $lead))->assertSessionHasNoErrors();
        $this->assertSame('open', $lead->fresh()->outcome);

        // النشاط يعرض الأحداث الحقيقية الجديدة.
        $this->get(route('leads.show', ['opportunity' => $lead, 'tab' => 'activity']))->assertOk()
            ->assertSee(__('m02.activity.reopened'))
            ->assertSee(__('m02.activity.note_added'))
            ->assertSee(__('m02.activity.task_created', ['title' => 'اتصال']));
    }

    public function test_start_application_from_lead_is_gated_by_ready_and_does_not_close_tasks(): void
    {
        $admin = $this->primaryAdmin();
        $lead = app(OpportunityService::class)->assign($admin, $this->freshOpportunity(), $admin->id);
        $task = app(TaskService::class)->create($admin, $lead, ['title' => 'متابعة المستندات', 'due_at' => now()->addDay()]);
        $this->actingAs($admin);

        $this->post(route('leads.application.start', $lead))->assertSessionHasErrors(['application'], null, 'm02');
        $this->assertSame(0, $lead->applications()->count());

        app(OpportunityService::class)->markReady($admin, $lead->fresh());
        $this->post(route('leads.application.start', $lead))->assertRedirect(route('leads.show', ['opportunity' => $lead, 'tab' => 'application']));
        $application = $lead->applications()->firstOrFail();
        $this->assertSame('converted', $lead->fresh()->crm_stage);

        // إرسال الطلب لا يغلق المهام تلقائياً.
        $application->update(['last_name' => 'س', 'birth_date' => '2019-01-01', 'guardian_name' => 'ولي', 'guardian_relation' => 'أم']);
        app(ApplicationService::class)->transition($admin, $application->fresh(), 'submitted');
        $this->assertSame('open', $task->fresh()->status);
    }

    public function test_inquiry_actions_from_the_inquiries_page(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->freshOpportunity();
        $root = app(OpportunityService::class)->addInquiry($admin, $lead, ['channel' => 'whatsapp', 'direction' => 'in', 'content' => 'سؤال عن المصروفات']);
        $this->actingAs($admin);

        $this->get(route('leads.index', ['tab' => 'inquiries']))->assertOk()
            ->assertSee(__('m02.inquiries.views.waiting_us'))
            ->assertSee(__('m02.inquiry.reasons.unassigned'));

        $act = fn (string $a, array $d = []) => $this->post(route('leads.inquiries.action', [$lead, $root, $a]), $d);
        $act('close')->assertSessionHasErrors(['processing_status'], null, 'm02');
        $act('assign-me')->assertSessionHasNoErrors();
        $act('start')->assertSessionHasNoErrors();
        $act('reply', ['content' => 'لم يصل', 'status' => 'failed'])->assertSessionHasNoErrors();
        $this->get(route('leads.index', ['tab' => 'inquiries', 'inquiry' => $root->id]))->assertOk()->assertSee(__('m02.inquiry.delivery_failed'));
        $act('close')->assertSessionHasErrors(['processing_status'], null, 'm02');
        $act('reply', ['content' => 'نعم'])->assertSessionHasNoErrors();
        $act('close')->assertSessionHasNoErrors();
        $this->assertSame('closed', $root->fresh()->processing_status);
        $act('reopen')->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $root->fresh()->processing_status);
        $this->assertSame(1, Inquiry::threads()->where('opportunity_id', $lead->id)->count());
    }

    /* ---------------- الأمان ---------------- */

    public function test_screen_only_user_cannot_mutate_from_the_web(): void
    {
        $viewer = $this->branchScopedUser([$this->branch()->id], ['m02.screen']);
        $lead = $this->freshOpportunity();
        $this->actingAs($viewer);

        $this->get(route('leads.show', $lead))->assertOk();
        $this->post(route('leads.assign_me', $lead))->assertForbidden();
        $this->patch(route('leads.stage', $lead), ['crm_stage' => 'contacted'])->assertForbidden();
        $this->post(route('leads.store'), ['branch_id' => $this->branch()->id, 'first_name' => 'x', 'phone' => '0500', 'source' => 'phone'])->assertForbidden();
        $this->patch(route('leads.update', $lead), ['first_name' => 'y', 'phone' => '0500'])->assertForbidden();
        $this->post(route('leads.inquiries.store', $lead), ['channel' => 'sms', 'direction' => 'in', 'content' => 'x'])->assertForbidden();
        $this->assertSame('new', $lead->fresh()->crm_stage);
        $this->assertNull($lead->fresh()->assigned_to);
    }

    public function test_cross_branch_and_cross_tenant_web_actions_are_refused(): void
    {
        $admin = $this->primaryAdmin();
        $scoped = $this->branchScopedUser([$this->branch()->id], ['m02.screen', 'm02.record']);
        $outside = app(OpportunityService::class)->assign($admin, $this->freshOpportunity(attrs: ['branch_id' => $this->secondBranch()->id]), $admin->id);
        $task = app(TaskService::class)->create($admin, $outside, ['title' => 't', 'due_at' => now()->addDay()]);

        $this->actingAs($scoped);
        $this->post(route('leads.close', $outside), ['close_reason' => 'x'])->assertForbidden();
        $this->post(route('leads.tasks.action', [$outside, $task, 'start']))->assertForbidden();
        $this->assertSame('open', $task->fresh()->status);

        // مهمة فرصة أخرى عبر مسار فرصة داخل النطاق ⇐ 404 (لا يُوثق بالمعرّف وحده).
        $inside = $this->freshOpportunity();
        $this->post(route('leads.tasks.action', [$inside, $task, 'start']))->assertNotFound();

        // القوائم لا تعرض ما خارج النطاق.
        $this->get(route('leads.index', ['tab' => 'followups', 'view' => 'all']))->assertOk()->assertDontSee(route('leads.tasks.action', [$outside, $task, 'start']), false);

        $rival = $this->rivalTenant();
        $this->actingAs($rival['user']);
        $this->post(route('leads.assign_me', $inside))->assertForbidden();
        $this->get(route('leads.show', $inside))->assertForbidden();
        $this->assertNull($inside->fresh()->assigned_to);
    }
}
