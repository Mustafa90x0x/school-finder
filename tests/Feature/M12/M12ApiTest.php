<?php

namespace Tests\Feature\M12;

use App\Models\DeliveryLog;
use App\Models\MessageTemplate;
use App\Models\OrganizationSetting;
use App\Models\ReadinessPreflightRun;
use Tests\Feature\Api\ApiTestCase;

/** /api/v1 لإضافات M12 (ص 76–78) وجاهزية التشغيل (ص 79–81). */
class M12ApiTest extends ApiTestCase
{
    public function test_delivery_summary_respects_filters_and_validation(): void
    {
        $h = $this->admin();
        $failed = DeliveryLog::where('organization_id', $this->primaryOrg()->id)->where('status', 'failed')->count();

        $this->getJson('/api/v1/communications/deliveries/summary', $h)
            ->assertOk()
            ->assertJsonPath('data.failed', $failed)
            ->assertJsonStructure(['data' => ['sent', 'delivered', 'read', 'awaiting', 'failed', 'reasons' => ['channel_disabled', 'outside_window']]]);

        $this->getJson('/api/v1/communications/deliveries/summary?period=forever', $h)->assertStatus(422);
    }

    public function test_template_preview_and_resource_fields(): void
    {
        $h = $this->admin();
        $lead = $this->freshOpportunity();
        $lead->update(['guardian_name' => 'سها كمال']);
        $tpl = MessageTemplate::create([
            'organization_id' => $this->primaryOrg()->id, 'name' => 'API', 'scenario' => 'general', 'channel' => 'whatsapp',
            'body' => 'أهلًا {{اسم_ولي_الأمر}} {{غير_موجود}}', 'is_active' => true, 'is_approved' => true,
        ]);

        $this->getJson("/api/v1/communications/templates/{$tpl->id}/preview?opportunity_id={$lead->id}", $h)
            ->assertOk()
            ->assertJsonPath('data.sendable', false)
            ->assertJsonPath('data.unknown', ['غير_موجود'])
            ->assertJsonPath('data.body', 'أهلًا سها كمال [غير_موجود]');

        $this->getJson("/api/v1/communications/templates/{$tpl->id}", $h)
            ->assertOk()
            ->assertJsonPath('data.unknown_variables', ['غير_موجود'])
            ->assertJsonPath('data.provider_approval', 'provider_not_connected')
            ->assertJsonPath('data.trigger', 'manual');

        $rival = $this->rivalTenant(['M12']);
        $this->getJson("/api/v1/communications/templates/{$tpl->id}/preview", $this->tokenFor($rival['user']))->assertStatus(404);
    }

    public function test_providers_are_honestly_not_connected(): void
    {
        $this->getJson('/api/v1/communications/providers', $this->admin())
            ->assertOk()
            ->assertJsonPath('data.0.connected', false)
            ->assertJsonPath('data.0.state', 'not_connected');
    }

    public function test_readiness_endpoints_and_preflight_flow(): void
    {
        $h = $this->admin();

        $this->getJson('/api/v1/readiness', $h)
            ->assertOk()
            ->assertJsonPath('data.summary.required_total', 9)
            ->assertJsonCount(13, 'data.steps');
        $this->getJson('/api/v1/readiness/map', $h)->assertOk()->assertJsonCount(16, 'data');
        $this->getJson('/api/v1/readiness/preflight', $h)->assertOk()->assertJsonPath('data', null);

        $id = $this->postJson('/api/v1/readiness/preflight', [], $h)->assertCreated()->json('data.id');
        $this->postJson("/api/v1/readiness/preflight/{$id}/acknowledge", [], $h)->assertStatus(422);

        OrganizationSetting::updateOrCreate(
            ['organization_id' => $this->primaryOrg()->id, 'key' => 'interview_decision_required'],
            ['group' => 's04', 'value' => true, 'is_default' => true],
        );
        $id2 = $this->postJson('/api/v1/readiness/preflight', [], $h)->assertCreated()->assertJsonPath('data.blockers', 0)->json('data.id');
        $this->postJson("/api/v1/readiness/preflight/{$id}/acknowledge", [], $h)->assertStatus(422); // ليس آخر تشغيل
        $this->postJson("/api/v1/readiness/preflight/{$id2}/acknowledge", [], $h)->assertOk()->assertJsonPath('data.id', $id2);
        $this->assertNotNull(ReadinessPreflightRun::find($id2)->acknowledged_at);
    }

    public function test_readiness_requires_settings_manage_and_is_tenant_isolated(): void
    {
        $viewer = $this->userWithPermissions([['module' => 'M11', 'key' => 'm11.screen']], $this->primaryOrg());
        $hv = $this->tokenFor($viewer);
        $this->getJson('/api/v1/readiness', $hv)->assertForbidden();
        $this->postJson('/api/v1/readiness/preflight', [], $hv)->assertForbidden();

        $run = app(\App\Services\Readiness\ReadinessService::class)->run($this->primaryAdmin());
        $owner = $this->userWithPermissions([
            ['module' => 'M11', 'key' => 'm11.screen'],
            ['module' => 'M11', 'key' => 'm11.settings.manage'],
        ]);
        $this->postJson("/api/v1/readiness/preflight/{$run->id}/acknowledge", [], $this->tokenFor($owner))->assertStatus(404);
    }
}
