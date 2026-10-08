<?php

namespace Tests\Feature\m09m10;

use App\Models\AuditLog;
use App\Models\Branch;

/** M09 S04 سجل التدقيق (ص 56). */
class TeamAuditTest extends M09M10TestCase
{
    public function test_audit_requires_special_delegation(): void
    {
        $viewer = $this->member(['m09.screen']);

        $this->actingAs($viewer)->get(route('team.index', ['tab' => 'audit']))
            ->assertOk()
            ->assertSee(__('m09m10.audit.perm_hint'))
            ->assertDontSee(__('m09m10.audit.strip'));

        $this->actingAs($viewer)->get(route('team.audit.export'))->assertForbidden();
    }

    public function test_filters_labels_and_states(): void
    {
        $admin = $this->superAdmin();
        $auditor = $this->member(['m09.screen', 'm09.audit.view']);
        AuditLog::create(['organization_id' => $admin->organization_id, 'user_id' => $admin->id, 'action' => 'team.member_suspended', 'module' => 'M09',
            'entity_type' => (new \App\Models\User)->getMorphClass(), 'entity_id' => (string) $admin->id,
            'old_values' => ['status' => 'active'], 'new_values' => ['status' => 'suspended', 'reason' => 'إجازة طويلة'], 'created_at' => now()]);
        AuditLog::create(['organization_id' => $admin->organization_id, 'user_id' => $admin->id, 'action' => 'old.thing', 'module' => 'M02', 'created_at' => now()->subDays(60)]);

        $this->actingAs($auditor)->get(route('team.index', ['tab' => 'audit', 'action' => 'team.member_suspended']))
            ->assertOk()
            ->assertSee(__('m09m10.audit.actions.team.member_suspended'))
            ->assertSee('نشط ← معلق')
            ->assertSee('إجازة طويلة');

        // الافتراضي آخر 30 يوماً: القديم مخفي بالمرشّح لا محذوف.
        $this->actingAs($auditor)->get(route('team.index', ['tab' => 'audit', 'action' => 'old.thing']))
            ->assertSee(__('m09m10.audit.no_results_hint'));
        $this->actingAs($auditor)->get(route('team.index', ['tab' => 'audit', 'action' => 'old.thing', 'period' => 'all']))
            ->assertSee('old.thing');

        $this->actingAs($auditor)->get(route('team.index', ['tab' => 'audit', 'period' => '13']))->assertSessionHasErrors('period');
    }

    public function test_branch_scoped_reader_does_not_see_out_of_scope_entries(): void
    {
        $hq = Branch::where('code', 'HQ')->value('id');
        $nk = Branch::where('code', 'NK')->value('id');
        $orgId = $this->primaryOrg()->id;
        AuditLog::create(['organization_id' => $orgId, 'action' => 'probe.hq', 'module' => 'M02', 'new_values' => ['branch_id' => $hq], 'created_at' => now()]);
        AuditLog::create(['organization_id' => $orgId, 'action' => 'probe.nk', 'module' => 'M02', 'new_values' => ['branch_id' => $nk], 'created_at' => now()]);

        $reader = $this->member(['m09.screen', 'm09.audit.view'], [$nk]);

        $this->actingAs($reader)->get(route('team.index', ['tab' => 'audit', 'module' => 'M02']))
            ->assertOk()->assertSee('probe.nk')->assertDontSee('probe.hq');
    }

    public function test_export_is_permitted_separately_and_logged_itself(): void
    {
        $auditorNoExport = $this->member(['m09.screen', 'm09.audit.view']);
        $this->actingAs($auditorNoExport)->get(route('team.audit.export'))->assertForbidden();

        $exporter = $this->member(['m09.screen', 'm09.audit.view', 'm09.export']);
        $response = $this->actingAs($exporter)->get(route('team.audit.export', ['period' => 'all']));
        $response->assertOk();
        $this->assertStringContainsString(__('m09m10.audit.cols.change'), $response->streamedContent());
        $this->assertDatabaseHas('audit_logs', ['action' => 'team.audit_exported', 'user_id' => $exporter->id]);
    }

    public function test_pagination_shows_range(): void
    {
        $admin = $this->superAdmin();
        for ($i = 0; $i < 30; $i++) {
            AuditLog::create(['organization_id' => $admin->organization_id, 'user_id' => $admin->id, 'action' => 'bulk.probe', 'module' => 'M09', 'created_at' => now()]);
        }

        $this->actingAs($admin)->get(route('team.index', ['tab' => 'audit', 'action' => 'bulk.probe']))
            ->assertSee(__('m09m10.common.range', ['from' => 1, 'to' => 25, 'total' => 30]))
            ->assertSee('page=2', false);
    }
}
