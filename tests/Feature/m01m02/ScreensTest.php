<?php

namespace Tests\Feature\m01m02;

use App\Models\Branch;
use App\Models\Inquiry;
use App\Models\OpportunityTask;
use App\Services\DashboardService;
use App\Services\OpportunityService;
use App\Services\TaskService;
use Tests\Feature\Api\ApiTestCase;

/** m01m02 — الشاشات 1–5، 7–11، 68–70: ما أضافه التصميم (حالات، مرشحات فعلية، تصدير، بطاقة جودة التشغيل). */
class ScreensTest extends ApiTestCase
{
    private function secondBranch(): Branch
    {
        return Branch::where('organization_id', $this->primaryOrg()->id)->orderBy('id')->skip(1)->firstOrFail();
    }

    public function test_dashboard_quality_card_and_tasks_based_overdue(): void
    {
        $admin = $this->primaryAdmin();
        $before = app(DashboardService::class)->build($admin, null);
        $lead = app(OpportunityService::class)->assign($admin, $this->freshOpportunity(), $admin->id);
        app(TaskService::class)->create($admin, $lead, ['title' => 'متابعة', 'due_at' => now()->addHour()]);
        OpportunityTask::create(['organization_id' => $lead->organization_id, 'opportunity_id' => $lead->id, 'title' => 'متأخرة',
            'due_at' => now()->subDay(), 'status' => 'open', 'assigned_to' => $admin->id, 'created_by' => $admin->id]);

        $after = app(DashboardService::class)->build($admin, null);
        $this->assertSame($before['quality']['due_tasks'] + 2, $after['quality']['due_tasks']);
        $this->assertSame($before['work']['overdue']['count'] + 1, $after['work']['overdue']['count']);
        $this->assertNull($after['quality']['first_response']);
        $this->assertTrue($after['has_data']);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertSee(__('m01m02.dash.quality.title'))
            ->assertSee(__('m01m02.dash.quality.first_response_pending'))
            ->assertSee(e(route('leads.index', ['tab' => 'overview'])), false)
            ->assertSee(e(route('leads.index', ['tab' => 'campaigns'])), false);

        // API: المفاتيح الجديدة مضافة دون حذف القائمة.
        $this->getJson('/api/v1/dashboard', $this->admin())->assertOk();
    }

    public function test_dashboard_permission_and_empty_states(): void
    {
        $m01only = $this->userWithPermissions([['module' => 'M01', 'key' => 'm01.screen']], $this->primaryOrg());
        $this->actingAs($m01only)->get(route('dashboard'))->assertOk()
            ->assertSee(__('m01m02.dash.perm_title'))
            ->assertDontSee(__('messages.dashboard.work.title'));

        $rival = $this->rivalTenant(['M01', 'M02']);
        \App\Models\Opportunity::where('organization_id', $rival['org']->id)->delete();
        $this->actingAs($rival['user'])->get(route('dashboard'))->assertOk()->assertSee(__('m01m02.dash.empty_title'));
    }

    public function test_m02_screens_render_design_sections(): void
    {
        $admin = $this->primaryAdmin();
        $this->actingAs($admin);

        $this->get(route('leads.index', ['tab' => 'overview']))->assertOk()
            ->assertSee(__('m01m02.header.overview_title'))->assertSee(__('m01m02.scope.why'))->assertSee(__('m01m02.header.start_application'));
        $this->get(route('leads.index', ['tab' => 'all']))->assertOk()
            ->assertSee(__('m01m02.list.view_groups.operational'))->assertSee(__('m01m02.list.open_file'))->assertSee(__('m01m02.list.f_entered'));
        $this->get(route('leads.index', ['tab' => 'inquiries']))->assertOk()
            ->assertSee(__('m01m02.header.new_inquiry'))->assertSee(__('m01m02.inbox.f_date'));
        $this->get(route('leads.index', ['tab' => 'followups']))->assertOk()
            ->assertSee(__('m01m02.tasks.type_why'))->assertSee(__('m01m02.header.export'));
        $this->get(route('leads.index', ['tab' => 'campaigns']))->assertOk()
            ->assertSee(__('m01m02.campaigns.inert.model'))->assertSee(__('m01m02.header.open_ads'));

        $lead = $this->freshOpportunity();
        foreach (['overview' => __('m01m02.file.guardian'), 'activity' => __('m01m02.activity.f_actor'), 'inquiries' => __('m01m02.file.f_status'),
            'visits' => __('m01m02.visits.states_title'), 'tasks' => __('m01m02.file.late_only'), 'application' => __('messages.applications.form.ref')] as $tab => $text) {
            $this->get(route('leads.show', ['opportunity' => $lead, 'tab' => $tab]))->assertOk()->assertSee($text);
        }
    }

    public function test_entered_and_inquiry_filters_apply_and_reject_invalid_values(): void
    {
        $admin = $this->primaryAdmin();
        $old = $this->freshOpportunity(attrs: ['first_name' => 'قديمجدا']);
        $old->forceFill(['created_at' => now()->subDays(60)])->save();
        $new = $this->freshOpportunity(attrs: ['first_name' => 'حديثجدا']);

        $this->actingAs($admin)->get(route('leads.index', ['tab' => 'all', 'entered' => '7d', 'search' => 'جدا']))->assertOk()
            ->assertSee('حديثجدا')->assertDontSee('قديمجدا');
        $this->get(route('leads.index', ['tab' => 'all', 'entered' => 'forever']))->assertSessionHasErrors(['entered'], null, 'filters');

        Inquiry::create(['organization_id' => $new->organization_id, 'opportunity_id' => $new->id, 'channel' => 'email', 'direction' => 'in', 'status' => 'submitted', 'content' => 'سؤال بريدي فريد', 'processing_status' => 'new']);
        $this->get(route('leads.index', ['tab' => 'inquiries', 'channel' => 'whatsapp']))->assertOk()->assertDontSee('سؤال بريدي فريد');
        $this->get(route('leads.index', ['tab' => 'inquiries', 'channel' => 'email']))->assertOk()->assertSee('سؤال بريدي فريد');
        $this->get(route('leads.index', ['tab' => 'inquiries', 'channel' => 'pigeon']))->assertSessionHasErrors(['channel'], null, 'filters');
    }

    public function test_exports_are_permissioned_scoped_and_audited(): void
    {
        $admin = $this->primaryAdmin();
        $lead = app(OpportunityService::class)->assign($admin, $this->freshOpportunity(), $admin->id);
        app(TaskService::class)->create($admin, $lead, ['title' => 'مهمة للتصدير', 'due_at' => now()->addHour()]);
        $outside = app(OpportunityService::class)->assign($admin, $this->freshOpportunity(attrs: ['branch_id' => $this->secondBranch()->id]), $admin->id);
        app(TaskService::class)->create($admin, $outside, ['title' => 'مهمة خارج النطاق', 'due_at' => now()->addHour()]);

        foreach (['inquiries', 'tasks', 'campaigns'] as $kind) {
            $res = $this->actingAs($admin)->get(route('leads.export', ['kind' => $kind]));
            $res->assertOk();
            $this->assertStringContainsString('text/csv', (string) $res->headers->get('Content-Type'));
            $this->assertStringContainsString(__('m01m02.export.'.$kind.'.'.array_key_first(__('m01m02.export.'.$kind))), $res->streamedContent());
        }
        $this->assertStringContainsString('مهمة للتصدير', $this->get(route('leads.export', ['kind' => 'tasks']))->streamedContent());
        $this->assertDatabaseHas('audit_logs', ['action' => 'leads.exported', 'module' => 'M02']);

        $scoped = $this->branchScopedUser([$this->branch()->id], ['m02.screen', 'm02.export']);
        $csv = $this->actingAs($scoped)->get(route('leads.export', ['kind' => 'tasks']))->assertOk()->streamedContent();
        $this->assertStringContainsString('مهمة للتصدير', $csv);
        $this->assertStringNotContainsString('مهمة خارج النطاق', $csv);

        $viewer = $this->userWithPermissions([['module' => 'M02', 'key' => 'm02.screen']], $this->primaryOrg());
        $this->actingAs($viewer)->get(route('leads.export', ['kind' => 'inquiries']))->assertForbidden();
    }

    public function test_campaign_result_filters_recompute_totals(): void
    {
        $admin = $this->primaryAdmin();
        $campaign = \App\Models\AdsCampaign::where('organization_id', $admin->organization_id)->where('status', '!=', 'draft')->first();
        if (! $campaign) {
            $this->markTestSkipped('no non-draft campaign in seed');
        }

        $view = $this->actingAs($admin)->get(route('leads.index', ['tab' => 'campaigns', 'campaign' => $campaign->id]))->assertOk()->viewData('campaignResults');
        $this->assertCount(1, $view['rows']);
        $this->assertSame(1, $view['totals']['campaigns']);
        $this->get(route('leads.index', ['tab' => 'campaigns', 'period' => 'decade']))->assertSessionHasErrors(['period'], null, 'filters');
    }

    public function test_view_only_and_branch_scoped_users_get_disabled_actions_not_errors(): void
    {
        $viewer = $this->branchScopedUser([$this->branch()->id], ['m01.screen', 'm02.screen']);
        $lead = $this->freshOpportunity();
        $this->actingAs($viewer);

        foreach (['overview', 'all', 'inquiries', 'followups', 'campaigns'] as $tab) {
            $this->get(route('leads.index', ['tab' => $tab]))->assertOk();
        }
        $this->get(route('leads.index', ['tab' => 'all', 'cols' => 'all']))->assertOk();
        foreach (['overview', 'activity', 'inquiries', 'visits', 'tasks', 'application'] as $tab) {
            $this->get(route('leads.show', ['opportunity' => $lead, 'tab' => $tab]))->assertOk()
                ->assertSee(__('m02.inquiry.reasons.no_permission'));
        }
        $this->get(route('dashboard'))->assertOk()->assertSee(__('m01m02.dash.quality.title'));
        $this->get(route('leads.index', ['tab' => 'followups']))->assertSee(__('m01m02.header.export_denied'));
    }
}
