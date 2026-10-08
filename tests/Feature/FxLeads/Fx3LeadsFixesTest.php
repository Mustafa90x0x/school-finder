<?php

namespace Tests\Feature\FxLeads;

use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Opportunity;
use App\Models\OpportunityTask;
use App\Models\Visit;
use App\Models\VisitAvailabilityException;
use App\Services\LeadListService;
use App\Services\OpportunityService;
use App\Services\VisitAvailabilityService;
use Illuminate\Support\Carbon;
use Tests\Feature\M03\M03TestCase;

/** fx3-leads: الجولة الثالثة — مزامنة «تم التحويل للتقديم»، النشاط، شارات التبويبات، تعارض اليوم المغلق، وسم الانتظار. */
class Fx3LeadsFixesTest extends M03TestCase
{
    private function rawApplication(Opportunity $lead): Application
    {
        // طلب يُنشأ خارج ApplicationService (استيراد/بيانات تجريبية) — لا يمرّ بـ markConverted.
        return Application::create([
            'organization_id' => $lead->organization_id, 'opportunity_id' => $lead->id, 'academic_year_id' => $lead->academic_year_id,
            'branch_id' => $lead->branch_id, 'status' => 'submitted', 'grade' => $lead->grade,
            'first_name' => $lead->first_name, 'last_name' => $lead->last_name, 'phone' => $lead->phone,
        ]);
    }

    public function test_demo_seed_marks_every_lead_with_an_application_as_converted(): void
    {
        $org = $this->primaryOrg();
        $withApp = Opportunity::where('organization_id', $org->id)->whereHas('applications')->count();
        $this->assertGreaterThan(0, $withApp);
        $this->assertSame(0, Opportunity::where('organization_id', $org->id)->whereHas('applications')->where('crm_stage', '!=', 'converted')->count());
    }

    public function test_sync_converted_from_applications_aligns_pill_chip_and_distribution(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->freshOpportunity();
        $app = $this->rawApplication($lead);
        $this->assertSame('new', $lead->fresh()->crm_stage);

        $synced = app(OpportunityService::class)->syncConvertedFromApplications($admin, $lead->organization_id);
        $this->assertGreaterThanOrEqual(1, $synced);
        $this->assertSame('converted', $lead->fresh()->crm_stage);
        $this->assertSame('open', $lead->fresh()->outcome);

        $log = AuditLog::where('action', 'opportunity.stage_changed')->where('entity_id', (string) $lead->id)->latest('id')->first();
        $this->assertSame('converted', $log->new_values['crm_stage']);
        $this->assertSame($app->id, $log->new_values['application_id']);

        // مرّة ثانية لا تكتب شيئًا (لا تكرار في التدقيق).
        $this->assertSame(0, app(OpportunityService::class)->syncConvertedFromApplications($admin, $lead->organization_id));

        // تعريف واحد: شريحة «تم تحويلهم للتقديم» = «منها بدأت تقديمًا» = الفرص التي لها طلب.
        $base = Opportunity::where('organization_id', $lead->organization_id);
        $withApp = (clone $base)->whereHas('applications')->count();
        $this->assertSame($withApp, LeadListService::viewCounts(clone $base)['converted']);
        $this->assertSame($withApp, LeadListService::distribution(clone $base)['converted']);
    }

    public function test_application_tab_puts_form_first_and_readiness_rail_second(): void
    {
        $lead = $this->freshOpportunity();
        $html = $this->actingAs($this->primaryAdmin())->get(route('leads.show', ['opportunity' => $lead, 'tab' => 'application']))->assertOk()->getContent();

        $this->assertStringContainsString('lg:grid-cols-[minmax(0,1fr)_21rem]', $html);
        $aside = strpos($html, 'aria-label="'.e(__('messages.applications.form.readiness')).'"');
        $this->assertNotFalse($aside);
        $this->assertStringNotContainsString('lg:order-first', substr($html, $aside - 80, 160));
    }

    public function test_activity_lists_visit_lifecycle_and_entry_row_last_in_its_day(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-07 12:00:00'));
        try {
            $lead = $this->freshOpportunity();
            $lead->forceFill(['created_at' => Carbon::parse('2026-10-01 08:00')])->saveQuietly();
            $visit = Visit::create([
                'organization_id' => $lead->organization_id, 'opportunity_id' => $lead->id, 'branch_id' => $lead->branch_id,
                'type' => 'school_visit', 'scheduled_at' => Carbon::parse('2026-10-05 10:30'), 'duration_minutes' => 45,
                'status' => 'completed', 'result' => 'attended', 'outcome_recorded_at' => Carbon::parse('2026-10-05 11:20'),
            ]);
            $visit->forceFill(['created_at' => Carbon::parse('2026-10-01 08:00'), 'updated_at' => Carbon::parse('2026-10-05 11:20')])->saveQuietly();

            $html = $this->actingAs($this->primaryAdmin())->get(route('leads.show', ['opportunity' => $lead, 'tab' => 'activity']))->assertOk()->getContent();

            $type = __('messages.visits.types.school_visit');
            $this->assertStringContainsString(__('fx_leads.activity.visit_attended', ['type' => $type]), $html);
            $booked = strpos($html, e(explode(' — ', __('fx_leads.activity.visit_booked', ['type' => $type, 'when' => 'X']))[0]));
            $entry = strpos($html, e(__('fx_leads.activity.entry', ['source' => __('messages.leads.channels.'.$lead->source)])));
            $this->assertNotFalse($booked);
            $this->assertNotFalse($entry);
            // الحجز والدخول في اليوم نفسه بالثانية نفسها: الدخول آخرًا.
            $this->assertGreaterThan($booked, $entry);
            $this->assertStringContainsString(e(__('fx_leads.activity.entry_sub')), $html);
            $this->assertStringContainsString(e(__('fx_leads.activity.entry_note')), $html);
            $this->assertStringNotContainsString('visit.', strip_tags($html));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_tasks_tab_badge_counts_all_rows_like_the_card(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->freshOpportunity();
        foreach (['open', 'done'] as $i => $status) {
            OpportunityTask::create([
                'organization_id' => $lead->organization_id, 'opportunity_id' => $lead->id, 'title' => 'مهمة '.$i,
                'status' => $status, 'assigned_to' => $admin->id, 'created_by' => $admin->id, 'due_at' => now()->addDay(),
                'result' => $status === 'done' ? 'تمت' : null, 'completed_at' => $status === 'done' ? now() : null,
            ]);
        }

        $html = $this->actingAs($admin)->get(route('leads.show', ['opportunity' => $lead, 'tab' => 'tasks']))->assertOk()->getContent();
        $this->assertStringContainsString(__('m02.file.tasks_title', ['count' => 2]), $html);
        $this->assertMatchesRegularExpression('/'.preg_quote(__('messages.leads.tabs_profile.tasks'), '/').'\s*<span[^>]*>\s*2\s*</u', $html);
    }

    public function test_live_visit_on_closed_day_or_exception_is_a_counted_conflict(): void
    {
        $admin = $this->primaryAdmin();
        $branch = $this->branch();
        Visit::where('branch_id', $branch->id)->update(['status' => 'cancelled']);
        $this->openWeek($branch, '09:00', '15:00', ['sun', 'mon', 'tue', 'wed', 'thu']);
        $service = app(VisitAvailabilityService::class);
        $this->assertSame(0, $service->conflicts($branch)['off_availability']);

        $friday = now()->addWeeks(3)->next(Carbon::FRIDAY)->setTime(10, 0);
        $this->liveVisit($friday);
        $monday = $this->futureMonday(10);
        VisitAvailabilityException::create(['organization_id' => $branch->organization_id, 'branch_id' => $branch->id, 'date' => $monday->toDateString(), 'reason' => 'إجازة الفرع']);
        $onException = $this->liveVisit($monday);
        $this->assertSame('exception', $service->availabilityConflict($branch, $onException));

        $conf = $service->conflicts($branch);
        $this->assertSame(2, $conf['off_availability']);
        $this->assertGreaterThanOrEqual(2, $conf['total']);

        $this->actingAs($admin)->get(route('visits.index', ['tab' => 'availability', 'branch' => $branch->id]))
            ->assertOk()->assertSee(__('fx_leads.visits.off_availability'))->assertSee('10:00');

        // التقويم: عمود اليوم المغلق يحمل «مغلق» و«إجازة الفرع»، والموعد فيه موسوم «تعارض».
        $this->get(route('visits.index', ['tab' => 'calendar', 'date' => $friday->toDateString()]))
            ->assertOk()
            ->assertSee(__('messages.visits.calendar.closed'))
            ->assertSee(__('messages.visits.calendar.closed_title'))
            ->assertSee(__('fx_leads.visits.conflict_day_closed'));
    }

    public function test_cancelled_or_open_hours_visits_are_not_conflicts(): void
    {
        $branch = $this->branch();
        Visit::where('branch_id', $branch->id)->update(['status' => 'cancelled']);
        $this->openWeek($branch, '09:00', '15:00', ['sun', 'mon', 'tue', 'wed', 'thu']);
        $this->liveVisit($this->futureMonday(10));
        $this->liveVisit(now()->addWeeks(3)->next(Carbon::FRIDAY)->setTime(10, 0), [])->update(['status' => 'cancelled']);

        $this->assertSame(0, app(VisitAvailabilityService::class)->conflicts($branch)['off_availability']);
    }

    public function test_inbox_waiting_on_us_label_matches_the_filter_pill(): void
    {
        $this->assertSame(__('m02.inquiries.views.waiting_us'), __('m02.inquiry.waiting.us'));
    }
}
