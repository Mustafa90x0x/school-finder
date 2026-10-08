<?php

namespace Tests\Feature\FxLeads;

use App\Models\Inquiry;
use App\Models\OpportunityTask;
use App\Models\Visit;
use App\Support\M01M02\LeadFile;
use Illuminate\Support\Carbon;
use Tests\Feature\M03\M03TestCase;

/** fx-leads: تصحيحات المراجعة البصرية — منطق الترتيب والتواريخ والعرض الذي تغيّر. */
class FxLeadsReviewFixesTest extends M03TestCase
{
    public function test_demo_seed_has_no_future_dated_messages(): void
    {
        $this->assertGreaterThan(0, Inquiry::count());
        $this->assertSame(0, Inquiry::where('sent_at', '>', now())->count());
        $this->assertSame(0, Inquiry::where('created_at', '>', now())->count());
    }

    public function test_relative_when_formats_like_the_design(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-07 12:00:00'));
        try {
            $this->assertSame(__('m02.overview.today_at', ['time' => '07:38']), LeadFile::when(Carbon::parse('2026-10-07 07:38')));
            $this->assertSame(__('m02.overview.yesterday_at', ['time' => '11:22']), LeadFile::when(Carbon::parse('2026-10-06 11:22')));
            $this->assertSame(trans_choice('fx_leads.when.days_ago_at', 3, ['count' => 3, 'time' => '11:02']), LeadFile::when(Carbon::parse('2026-10-04 11:02')));
            $this->assertStringContainsString('11:02', LeadFile::when(Carbon::parse('2026-09-01 11:02')));
            $this->assertStringContainsString('2025', LeadFile::when(Carbon::parse('2025-09-01 11:02')));
            $this->assertSame('—', LeadFile::when(null));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_activity_timeline_never_lists_events_after_now_first(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->freshOpportunity();
        app(\App\Services\OpportunityService::class)->addInquiry($admin, $lead, ['channel' => 'whatsapp', 'direction' => 'in', 'content' => 'سؤال اليوم']);

        $html = $this->actingAs($admin)->get(route('leads.show', ['opportunity' => $lead, 'tab' => 'activity']))->assertOk()->getContent();
        $this->assertStringContainsString(__('m01m02.activity.today'), $html);
    }

    public function test_lead_inquiries_use_conversation_plural_and_design_actions(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->freshOpportunity();
        app(\App\Services\OpportunityService::class)->addInquiry($admin, $lead, ['channel' => 'whatsapp', 'direction' => 'in', 'content' => 'هل يوجد مقعد؟', 'topic' => 'مقاعد KG1']);

        $this->actingAs($admin)->get(route('leads.show', ['opportunity' => $lead, 'tab' => 'inquiries']))
            ->assertOk()
            ->assertSee(trans_choice('fx_leads.units.conversations', 1, ['count' => 1]))
            ->assertDontSee('1 محادثات')
            ->assertSee(__('fx_leads.inquiry.reply'))
            ->assertSee(__('fx_leads.inquiry.close'))
            ->assertSee(__('m02.file.actions.follow_up_task'));
    }

    public function test_inbox_detail_shows_topic_fallback_and_no_member_assign(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->freshOpportunity();
        $inquiry = app(\App\Services\OpportunityService::class)->addInquiry($admin, $lead, ['channel' => 'whatsapp', 'direction' => 'in', 'content' => 'نص الاستفسار بلا موضوع منفصل']);

        $html = $this->actingAs($admin)->get(route('leads.index', ['tab' => 'inquiries', 'inquiry' => $inquiry->id]))->assertOk()->getContent();
        $aside = substr($html, strpos($html, 'sf-inq-title'));
        $this->assertStringContainsString('نص الاستفسار بلا موضوع منفصل', $aside);
        $this->assertStringNotContainsString(route('leads.inquiries.action', ['opportunity' => $lead->id, 'inquiry' => $inquiry->id, 'action' => 'assign']).'"', $aside);
    }

    public function test_lead_tasks_rows_open_a_dialog_instead_of_inline_buttons(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->freshOpportunity(attrs: []);
        $lead->forceFill(['assigned_to' => $admin->id])->save();
        $task = OpportunityTask::create([
            'organization_id' => $lead->organization_id, 'opportunity_id' => $lead->id, 'title' => 'مكالمة تأكيد',
            'assigned_to' => $admin->id, 'created_by' => $admin->id, 'status' => 'open', 'due_at' => now()->addHours(2),
        ]);

        $this->actingAs($admin)->get(route('leads.show', ['opportunity' => $lead, 'tab' => 'tasks']))
            ->assertOk()
            ->assertSee(__('fx_leads.task.open_aria', ['title' => 'مكالمة تأكيد']))
            ->assertSee(route('leads.tasks.action', [$lead, $task, 'complete']), false)
            ->assertDontSee($task->due_at->format('Y-m-d H:i').'</div>', false);
    }

    public function test_visits_list_all_view_puts_soonest_upcoming_first(): void
    {
        $this->actingAs($this->primaryAdmin());
        Visit::query()->delete();
        $past = $this->liveVisit(now()->subDays(3)->setTime(10, 0), ['status' => 'completed', 'result' => 'attended']);
        $later = $this->liveVisit(now()->addDays(9)->setTime(10, 0));
        $soon = $this->liveVisit(now()->addDays(2)->setTime(10, 0));

        $html = $this->get(route('visits.index', ['tab' => 'list']))->assertOk()->getContent();
        $pSoon = strpos($html, $soon->reference);
        $pLater = strpos($html, $later->reference);
        $pPast = strpos($html, $past->reference);
        $this->assertNotFalse($pSoon);
        $this->assertTrue($pSoon < $pLater && $pLater < $pPast, 'soonest upcoming first, then later, then past');
    }

    public function test_visit_detail_shows_header_actions_disabled_with_reason_for_closed_visit(): void
    {
        $this->actingAs($this->primaryAdmin());
        $noShow = $this->liveVisit(now()->subDays(2), ['status' => 'completed', 'result' => 'no_show']);

        $this->get(route('visits.show', $noShow))->assertOk()
            ->assertSee(__('m03.show.edit'))
            ->assertSee(__('m03.show.cancel'))
            ->assertSee(__('m03.rules.edit_closed', ['status' => $noShow->display_status_label]))
            ->assertSee(__('m03.rules.cancel_closed', ['status' => $noShow->display_status_label]));
    }

    public function test_campaign_results_attribution_has_no_internal_codes(): void
    {
        $this->actingAs($this->primaryAdmin())->get(route('leads.index', ['tab' => 'campaigns']))
            ->assertOk()
            ->assertSee(__('fx_leads.attribution.model_pending'))
            ->assertSee(__('fx_leads.attribution.window_pending'))
            ->assertDontSee('M11 S07')
            ->assertDontSee('(M08)');
    }

    public function test_leads_overview_always_lists_the_ready_section(): void
    {
        $this->actingAs($this->primaryAdmin())->get(route('leads.index', ['tab' => 'overview']))
            ->assertOk()
            ->assertSee(__('m02.overview.sections.ready'))
            ->assertSee(__('m02.overview.sections.overdue_tasks'));
    }

    public function test_grade_program_map_comes_from_active_programs_only(): void
    {
        $org = $this->primaryOrg();
        \App\Models\OrganizationProgram::create(['organization_id' => $org->id, 'name' => 'برنامج اختبار', 'stage' => 'kg', 'grades' => ['KG9'], 'is_active' => true, 'sort' => 999]);
        \App\Models\OrganizationProgram::create(['organization_id' => $org->id, 'name' => 'برنامج معطّل', 'stage' => 'kg', 'grades' => ['KG8'], 'is_active' => false, 'sort' => 999]);

        $map = LeadFile::gradePrograms($org->id);
        $this->assertSame('برنامج اختبار', $map['KG9'] ?? null);
        $this->assertArrayNotHasKey('KG8', $map);
    }
}
