<?php

namespace Tests\Feature\M12;

use App\Models\Organization;
use App\Models\OrganizationSetting;
use App\Models\ReadinessPreflightRun;
use App\Models\ReadinessStep;
use App\Services\Readiness\ReadinessService;
use Tests\Feature\Api\ApiTestCase;

/**
 * جاهزية التشغيل (لوحة التصميم ص 79–81): الحالة محسوبة من بيانات الموديولات، والفحص يُحفظ ويُقرّ بلا حاجب.
 */
class ReadinessTest extends ApiTestCase
{
    private function svc(): ReadinessService
    {
        return app(ReadinessService::class);
    }

    private function adoptPolicy(?Organization $org = null): void
    {
        OrganizationSetting::updateOrCreate(
            ['organization_id' => ($org ?? $this->primaryOrg())->id, 'key' => 'interview_decision_required'],
            ['group' => 's04', 'value' => true, 'is_default' => true],
        );
    }

    private function freshOrgOwner()
    {
        return $this->userWithPermissions([
            ['module' => 'M11', 'key' => 'm11.screen'],
            ['module' => 'M11', 'key' => 'm11.settings.manage'],
        ]);
    }

    public function test_settings_readiness_tab_redirects_to_the_dedicated_page(): void
    {
        $this->actingAs($this->primaryAdmin())
            ->get(route('settings.index', ['tab' => 'readiness']))
            ->assertRedirect(route('settings.readiness.index'));
    }

    public function test_three_views_render_with_settings_frame(): void
    {
        $this->actingAs($this->primaryAdmin());

        $this->get(route('settings.readiness.index'))
            ->assertOk()
            ->assertSee(__('m12.readiness.title'))
            ->assertSee(__('settings_tabs.readiness'))
            ->assertSee(__('m12.readiness.sections.refs.title'))
            ->assertSee(__('m12.readiness.steps.capacity.title'))
            ->assertSee(__('m12.readiness.aside.now_title'))
            ->assertSee('R01'); // مهام الإطلاق اليدوية S12 باقية في الصفحة

        $this->get(route('settings.readiness.index', ['tab' => 'preflight']))
            ->assertOk()
            ->assertSee(__('m12.preflight.empty_title'));

        $this->get(route('settings.readiness.index', ['tab' => 'map']))
            ->assertOk()
            ->assertSee(__('m12.map.card_title'))
            ->assertSee(__('m12.map.nodes.enrollment'))
            ->assertSee(__('m12.map.longest_title'));
    }

    public function test_pages_follow_settings_manage_permission(): void
    {
        $viewer = $this->userWithPermissions([['module' => 'M11', 'key' => 'm11.screen']], $this->primaryOrg());

        $this->actingAs($viewer)->get(route('settings.readiness.index'))
            ->assertForbidden()
            ->assertSee(__('m12.readiness.perm_title'));
        $this->get(route('settings.readiness.index', ['tab' => 'map']))->assertForbidden()->assertSee(__('m12.map.perm_title'));
        $this->post(route('settings.readiness.preflight.run'))->assertForbidden();
        $this->assertSame(0, ReadinessPreflightRun::count());
    }

    public function test_a_fresh_organization_is_computed_from_real_data_with_locks(): void
    {
        $owner = $this->freshOrgOwner();
        $steps = $this->svc()->steps($owner);

        $this->assertSame('done', $steps['s01']['status'], 'name + time zone taken at account creation');
        $this->assertSame('not_started', $steps['s02']['status']);
        $this->assertSame('not_started', $steps['team']['status'], 'no member with m04.record');
        $this->assertSame('locked', $steps['capacity']['status']);
        $this->assertSame('locked', $steps['s06']['status']);
        $this->assertSame('locked', $steps['publish']['status']);
        $this->assertSame('followup', $steps['s07']['status'], 'channels default on, but no provider is connected');

        $summary = $this->svc()->summary($steps);
        $this->assertFalse($summary['complete']);
        $this->assertSame(9, $summary['required_total']);
        $this->assertSame(4, $summary['optional_total']);

        $nodes = $this->svc()->mapNodes($steps);
        $this->assertSame('done', $nodes['s01']['status']);
        $this->assertSame('locked', $nodes['enrollment']['status']);
        $this->assertSame('locked', $nodes['decision']['status']);

        $this->actingAs($owner)->get(route('settings.readiness.index'))
            ->assertOk()
            ->assertSee(__('m12.readiness.locked_button'))
            ->assertSee(__('m12.readiness.aside.blocked_badge'));
    }

    public function test_seeded_org_reflects_settings_and_branch_scope(): void
    {
        $admin = $this->primaryAdmin();
        $steps = $this->svc()->steps($admin);
        $this->assertSame('done', $steps['s02']['status']);
        $this->assertSame('not_started', $steps['s04']['status']);
        $this->assertContains($steps['s07']['status'], ['done', 'followup']);

        $this->adoptPolicy();
        $this->assertSame('done', $this->svc()->steps($admin)['s04']['status']);

        // مستخدم بنطاق فرع غير موجود لا يرى فروعًا: [] لا يعني كل الفروع.
        $scoped = $this->branchScopedUser([999999], ['m11.screen', 'm11.settings.manage']);
        $this->assertSame('not_started', $this->svc()->steps($scoped)['s02']['status']);
    }

    public function test_preflight_run_is_saved_audited_and_blocks_acknowledge_with_blockers(): void
    {
        $this->actingAs($this->primaryAdmin());
        $this->post(route('settings.readiness.preflight.run'))
            ->assertRedirect(route('settings.readiness.index', ['tab' => 'preflight']))
            ->assertSessionHas('sf_toast');

        $run = ReadinessPreflightRun::firstOrFail();
        $this->assertGreaterThan(0, $run->blockers, 'seeded org has no adopted admission policy');
        $this->assertDatabaseHas('audit_logs', ['action' => 'readiness.preflight_run', 'module' => 'M11']);

        $this->get(route('settings.readiness.index', ['tab' => 'preflight']))
            ->assertOk()
            ->assertSee(__('m12.preflight.checks.policy.blocker.title'))
            ->assertSee(__('m12.preflight.ack_blocked_title'));

        $this->post(route('settings.readiness.preflight.acknowledge', $run))->assertSessionHasErrors('preflight');
        $this->assertNull($run->fresh()->acknowledged_at);
    }

    public function test_acknowledge_without_blockers_is_audited_once_and_refused_when_stale(): void
    {
        $this->adoptPolicy();
        $this->actingAs($this->primaryAdmin());

        $this->post(route('settings.readiness.preflight.run'));
        $run = ReadinessPreflightRun::latest('id')->firstOrFail();
        $this->assertSame(0, $run->blockers);

        $this->post(route('settings.readiness.preflight.acknowledge', $run))->assertSessionHasNoErrors()->assertSessionHas('sf_toast');
        $this->assertNotNull($run->fresh()->acknowledged_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'readiness.preflight_acknowledged', 'module' => 'M11']);
        $this->post(route('settings.readiness.preflight.acknowledge', $run))->assertSessionHasErrors('preflight');

        // تغيّر الإعدادات بعد التشغيل يمنع إقراره حتى يُعاد.
        $this->post(route('settings.readiness.preflight.run'));
        $second = ReadinessPreflightRun::latest('id')->firstOrFail();
        OrganizationSetting::updateOrCreate(
            ['organization_id' => $this->primaryOrg()->id, 'key' => 'seat_hold_days'],
            ['group' => 's06', 'value' => 9, 'is_default' => false],
        );
        $this->get(route('settings.readiness.index', ['tab' => 'preflight']))->assertSee(__('m12.preflight.stale'));
        $this->post(route('settings.readiness.preflight.acknowledge', $second))->assertSessionHasErrors('preflight');
        $this->assertNull($second->fresh()->acknowledged_at);
    }

    public function test_other_organization_cannot_acknowledge_a_run(): void
    {
        $this->adoptPolicy();
        $run = $this->svc()->run($this->primaryAdmin());

        $this->actingAs($this->freshOrgOwner())
            ->post(route('settings.readiness.preflight.acknowledge', $run))
            ->assertForbidden();
        $this->assertNull($run->fresh()->acknowledged_at);
    }

    public function test_legacy_manual_step_post_still_works(): void
    {
        $step = ReadinessStep::where('organization_id', $this->primaryOrg()->id)->where('status', 'pending')->firstOrFail();

        $this->actingAs($this->primaryAdmin())
            ->from(route('settings.readiness.index'))
            ->post(route('settings.readiness', $step), ['action' => 'done'])
            ->assertRedirect(route('settings.readiness.index'));
        $this->assertSame('done', $step->fresh()->status);
    }
}
