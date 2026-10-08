<?php

namespace Tests\Feature\M02;

use App\Models\Inquiry;
use App\Models\Opportunity;
use App\Models\OpportunityTask;
use App\Services\LeadListService;
use App\Services\OpportunityService;
use App\Services\TaskService;
use Tests\Feature\Api\ApiTestCase;

/** صفحات M02 (PDF ص 2–13): تُعرض ببيانات حقيقية من الاستعلامات المقيَّدة، مع أسباب المنع وأفعال حقيقية. */
class M02PagesTest extends ApiTestCase
{
    /** freshOpportunity لا يمرّر guardian_name — يُضبط بعد الإنشاء. */
    private function lead(string $guardian, array $attrs = []): Opportunity
    {
        $lead = $this->freshOpportunity(attrs: $attrs);
        $lead->forceFill(['guardian_name' => $guardian])->save();

        return $lead->fresh();
    }

    public function test_every_m02_tab_renders(): void
    {
        $admin = $this->primaryAdmin();

        foreach (['overview', 'all', 'inquiries', 'followups', 'campaigns', 'stages', 'tasks'] as $tab) {
            $this->actingAs($admin)->get(route('leads.index', ['tab' => $tab]))->assertOk();
        }

        foreach (LeadListService::VIEWS as $view) {
            $this->actingAs($admin)->get(route('leads.index', ['tab' => 'all', 'view' => $view]))->assertOk();
        }
        foreach (LeadListService::INQUIRY_VIEWS as $view) {
            $this->actingAs($admin)->get(route('leads.index', ['tab' => 'inquiries', 'view' => $view]))->assertOk();
        }
        foreach (['open', 'overdue', 'today', 'this_week', 'later', 'done', 'cancelled', 'all'] as $view) {
            $this->actingAs($admin)->get(route('leads.index', ['tab' => 'followups', 'view' => $view]))->assertOk();
        }
    }

    public function test_overview_kpis_come_from_queries_and_attention_items_carry_real_actions(): void
    {
        $admin = $this->primaryAdmin();
        $lead = app(OpportunityService::class)->assign($admin, $this->lead('ولية متأخرة'), $admin->id);
        OpportunityTask::create([
            'organization_id' => $lead->organization_id, 'opportunity_id' => $lead->id, 'title' => 'مكالمة متابعة',
            'due_at' => now()->subHours(5), 'status' => 'open', 'assigned_to' => $admin->id, 'created_by' => $admin->id,
        ]);
        $ready = app(OpportunityService::class)->markReady($admin, $this->lead('جاهزة للتقديم'));

        $kpis = LeadListService::overviewKpis($admin->organization_id, \App\Models\Branch::pluck('id')->all());

        $this->actingAs($admin)->get(route('leads.index', ['tab' => 'overview']))
            ->assertOk()
            ->assertSee(__('m02.overview.kpis.ready'))
            ->assertSee(e(route('leads.index', ['tab' => 'all', 'view' => 'ready'])), false)
            ->assertSee('ولية متأخرة')
            ->assertSee(route('leads.tasks.action', [$lead->id, $lead->tasks()->first()->id, 'complete']), false)
            ->assertSee('جاهزة للتقديم')
            ->assertSee(route('leads.application.start', $ready), false)
            ->assertSee(__('m02.overview.attention_count', ['count' => \Illuminate\Support\Number::format(collect(LeadListService::attention($admin->organization_id, \App\Models\Branch::pluck('id')->all()))->sum('count'))]));

        $this->assertGreaterThanOrEqual(1, $kpis['needs_follow_up']);
        $this->assertGreaterThanOrEqual(1, $kpis['ready']);
    }

    public function test_list_saved_views_duplicates_and_all_columns_disabled_reasons(): void
    {
        $admin = $this->primaryAdmin();
        $other = $this->branchScopedUser([$this->branch()->id], ['m02.screen', 'm02.record']);
        $a = $this->lead('أم تيا', ['phone' => '0591110000', 'first_name' => 'Tia']);
        $b = $this->lead('أم تيا الثانية', ['phone' => '0591110000', 'first_name' => 'tia']);
        app(OpportunityService::class)->assign($admin, $b, $other->id);

        $this->actingAs($admin)->get(route('leads.index', ['tab' => 'all', 'search' => 'أم تيا']))
            ->assertOk()
            ->assertSee(__('m02.views.no_reply'))
            ->assertSee(__('m02.duplicates.title'))
            ->assertSee(__('m02.distribution.title'));

        $this->actingAs($admin)->get(route('leads.index', ['tab' => 'all', 'cols' => 'all', 'search' => 'أم تيا']))
            ->assertOk()
            // m01m02 (لوحة التصميم ص 4): الأعمدة الأحد عشر بلا إجراءات صف — الإجراءات وأسباب منعها في ملف العميل.
            ->assertSee(__('m01m02.list.cols.last_contact'))
            ->assertSee(__('m01m02.list.cols.next_due'))
            ->assertSee(e(route('leads.show', $b)), false);

        $this->actingAs($admin)->get(route('leads.show', $b))
            ->assertOk()
            ->assertSee(__('m02.reasons.stage_not_ready', ['stage' => __('m02.stages.new')]))
            ->assertSee(__('messages.ui.blocked_prefix'));
    }

    public function test_tasks_page_shows_buckets_rules_and_actions(): void
    {
        $admin = $this->primaryAdmin();
        $lead = app(OpportunityService::class)->assign($admin, $this->freshOpportunity(), $admin->id);
        $task = app(TaskService::class)->create($admin, $lead, ['title' => 'إرسال دليل الرسوم', 'due_at' => now()->addMinutes(30)]);
        app(TaskService::class)->start($admin, $task);

        $this->actingAs($admin)->get(route('leads.index', ['tab' => 'followups']))
            ->assertOk()
            ->assertSee('إرسال دليل الرسوم')
            ->assertSee(__('m02.tasks.same_as_lead'))
            ->assertSee(__('m02.tasks.rules.assignee_mismatch'))
            ->assertSee(__('m02.task.already_started'))
            ->assertSee(route('leads.tasks.action', [$lead, $task, 'postpone']), false);
    }

    public function test_campaign_results_show_counting_units_and_pending_attribution(): void
    {
        $this->actingAs($this->primaryAdmin())->get(route('leads.index', ['tab' => 'campaigns']))
            ->assertOk()
            ->assertSee(__('m02.campaigns.cols.visits'))
            ->assertSee(__('m02.campaigns.cols.rate'))
            ->assertSee(__('m02.campaigns.units.results'))
            ->assertSee(__('fx_leads.attribution.model_pending'))
            ->assertSee(config('schoolfinder.attribution.unattributed_label'));
    }

    public function test_lead_file_tabs_show_crm_actions_tasks_and_threads(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->freshOpportunity();
        $lead->forceFill(['academic_year_id' => null])->save();
        app(OpportunityService::class)->addInquiry($admin, $lead, ['channel' => 'whatsapp', 'direction' => 'in', 'content' => 'هل يوجد مقعد؟', 'topic' => 'مقاعد KG1']);

        $this->actingAs($admin)->get(route('leads.show', $lead))
            ->assertOk()
            ->assertSee(__('m02.file.actions.mark_ready'))
            ->assertSee(__('m02.reasons.ready_missing', ['fields' => __('m02.ready.missing.academic_year_id')]))
            ->assertSee(__('m02.file.actions.close'))
            ->assertSee(__('m02.file.notes'));

        $this->get(route('leads.show', ['opportunity' => $lead, 'tab' => 'inquiries']))
            ->assertOk()->assertSee('مقاعد KG1')->assertSee(__('m02.file.status_rules'));
        $this->get(route('leads.show', ['opportunity' => $lead, 'tab' => 'tasks']))
            ->assertOk()->assertSee(__('m02.file.completion_rule'))->assertSee(__('api.errors.opportunity_unassigned'));
        $this->get(route('leads.show', ['opportunity' => $lead, 'tab' => 'visits']))
            ->assertOk()->assertSee(__('m02.file.visits_hint'));
        $this->get(route('leads.show', ['opportunity' => $lead, 'tab' => 'application']))
            ->assertOk()->assertSee(__('messages.applications.form.ref'));
    }
}
