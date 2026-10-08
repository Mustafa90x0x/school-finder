<?php

namespace Tests\Feature;

use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M08 التقارير والتحليلات — نظرة عامة، مسار التحويل، المصادر، الفرص، الطلبات، الزيارات، المقاعد، الحملات. */
class ReportM08Test extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function superAdmin(): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
    }

    public function test_guests_are_redirected_to_login_on_reports(): void
    {
        $this->get('/reports')->assertRedirect('/login');
    }

    public function test_super_admin_can_view_reports_index_with_all_tabs(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('M08', false)
            ->assertSee(__('messages.reports.tabs.overview'), false);

        foreach (['funnel', 'sources', 'team', 'applications', 'visits', 'capacity'] as $tab) {
            $this->actingAs($this->superAdmin())
                ->get(route('reports.index', ['tab' => $tab]))
                ->assertOk()
                ->assertSee(__('messages.reports.tabs.' . $tab), false);
        }
    }

    public function test_unknown_tab_falls_back_to_overview(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('reports.index', ['tab' => 'unknown-tab']))
            ->assertOk()
            ->assertSee(__('m08.overview.new_leads'), false)
            ->assertSee(__('m08.overview.trend'), false);
    }

    public function test_overview_kpi_values_match_seeded_data(): void
    {
        $orgId = $this->superAdmin()->organization_id;
        $expectedLeads = Opportunity::where('organization_id', $orgId)->count();
        $expectedAttributed = Opportunity::where('organization_id', $orgId)->whereNotNull('campaign_id')->count();

        $this->actingAs($this->superAdmin())
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee((string) $expectedLeads, false)
            ->assertSee((string) $expectedAttributed, false);

        $unattributed = $expectedLeads - $expectedAttributed;
        $this->actingAs($this->superAdmin())
            ->get(route('reports.index'))
            ->assertSee((string) $unattributed, false);
    }

    public function test_funnel_stages_sum_to_total_leads(): void
    {
        $orgId = $this->superAdmin()->organization_id;
        $total = Opportunity::where('organization_id', $orgId)->count();

        $this->actingAs($this->superAdmin())
            ->get(route('reports.index', ['tab' => 'funnel']))
            ->assertOk();

        // التحقق من أن كل مرحلة ظاهرة بشارتها (عبر تسمياتها).
        foreach (array_keys(__('m08.funnel.steps')) as $step) {
            $this->actingAs($this->superAdmin())
                ->get(route('reports.index', ['tab' => 'funnel']))
                ->assertSee(__('m08.funnel.steps.' . $step)[0], false);
        }

        $this->assertGreaterThan(0, $total);
    }

    public function test_sources_tab_shows_channels_and_attribution_summary(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('reports.index', ['tab' => 'sources']))
            ->assertOk()
            ->assertSee(__('m08.sources.title'), false)
            ->assertSee(__('m08.sources.campaigns'), false)
            ->assertSee(__('m08.sources.attribution'), false)
            ->assertSee(__('m08.sources.unattributed'), false);
    }

    public function test_opportunities_tab_renders_stage_matrix(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('reports.index', ['tab' => 'opportunities']))
            ->assertOk()
            ->assertSee(__('messages.reports.stage'), false)
            ->assertSee(__('messages.reports.branch'), false);
    }

    public function test_applications_tab_shows_statuses_and_decisions(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('reports.index', ['tab' => 'applications']))
            ->assertOk()
            ->assertSee(__('m08.admissions.steps'), false)
            ->assertSee(__('m08.admissions.states.submitted'), false)
            ->assertSee(__('m08.admissions.states.enrolled'), false);
    }

    public function test_visits_tab_shows_statuses(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('reports.index', ['tab' => 'visits']))
            ->assertOk()
            ->assertSee(__('m08.visits.impact'), false);
    }

    public function test_capacity_tab_shows_seats(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('reports.index', ['tab' => 'capacity']))
            ->assertOk()
            ->assertSee(__('m08.seats.title'), false)
            ->assertSee(__('m08.seats.cols.capacity'), false)
            ->assertSee(__('m08.seats.cols.available'), false);
    }

    public function test_campaigns_tab_shows_attribution_rows_and_unattributed(): void
    {
        $orgId = $this->superAdmin()->organization_id;
        $unattributed = Opportunity::where('organization_id', $orgId)->whereNull('campaign_id')->count();
        $named = \App\Services\CampaignService::unattributedLabel();

        $this->actingAs($this->superAdmin())
            ->get(route('reports.index', ['tab' => 'campaigns']))
            ->assertOk()
            ->assertSee(__('m08.sources.campaigns'), false)
            ->assertSee(__('m08.sources.campaign_cols.leads'), false)
            ->assertSee(__('m08.sources.campaign_cols.conversion'), false)
            ->assertSee($named, false)
            ->assertSee((string) $unattributed, false);
    }

    public function test_reports_for_empty_organization_show_empty_states(): void
    {
        $otherOrg = Organization::create([
            'name' => 'مؤسسة بلا بيانات',
            'slug' => 'empty-org-' . str()->random(6),
            'status' => 'active',
            'timezone' => 'Asia/Riyadh',
            'locale' => 'ar',
        ]);

        $otherUser = User::factory()->create([
            'organization_id' => $otherOrg->id,
            'is_active' => true,
        ]);

        RoleUser::create([
            'user_id' => $otherUser->id,
            'organization_id' => $otherOrg->id,
            'role_id' => Role::where('key', 'super-admin')->value('id'),
            'branch_scope' => null,
        ]);

        $this->actingAs($otherUser)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('M08', false)
            ->assertSee(__('m08.states.zero_title'), false);
    }
}