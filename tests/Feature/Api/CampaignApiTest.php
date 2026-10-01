<?php

namespace Tests\Feature\Api;

use App\Exceptions\ErrorCode;
use App\Models\AdsCampaign;
use App\Models\AuditLog;
use App\Services\CampaignService;

/**
 * M07 — الحملات الإعلانية.
 *
 * محور الاختبارات هنا آلة الحالة، لا الشكل: كل انتقال غير
 * قانوني كان يصل العميل invalid_field بـ 422 لأن الخدمة ترمي
 * ValidationException برسالة عربية، بينما الكودين
 * invalid_campaign_transition و campaign_launch_incomplete كانا
 * معرَّفين في ErrorCode ولا يُرمىان من أي مكان.
 */
class CampaignApiTest extends ApiTestCase
{
    /* ------------------------------------------------------------------ */
    /* القراءة */
    /* ------------------------------------------------------------------ */

    public function test_it_lists_campaigns_with_totals(): void
    {
        $this->getJson('/api/v1/campaigns', $this->admin())
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'campaigns' => [
                        ['id', 'name', 'status', 'status_label', 'is_terminal', 'objective', 'channels', 'budget', 'currency'],
                    ],
                    'totals' => ['total', 'active', 'paused', 'draft', 'ended', 'archived', 'attributed', 'goal'],
                ],
            ]);
    }

    public function test_the_list_can_be_filtered_by_status(): void
    {
        $draft = $this->campaign(['name' => 'Draft Only', 'status' => 'draft']);
        $this->campaign(['name' => 'Active One', 'status' => 'active']);

        $ids = $this->getJson('/api/v1/campaigns?status=draft', $this->admin())
            ->assertOk()
            ->json('data.campaigns.*.id');

        $this->assertContains($draft->id, $ids);

        $this->getJson('/api/v1/campaigns?status=bogus', $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'status');
    }

    public function test_filters_expose_the_wizard_vocabularies(): void
    {
        $this->getJson('/api/v1/campaigns/filters', $this->admin())
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'statuses', 'objectives', 'channels', 'currencies',
                    'target_grades', 'terminals', 'stages',
                    'branches' => [['id', 'name', 'code', 'is_active']],
                ],
            ]);
    }

    public function test_the_file_serves_settings_and_performance_tabs(): void
    {
        $campaign = $this->completeCampaign();
        $this->transition($campaign, 'active');

        // البيانات المزروعة قد تحسب كل فرصة منسوبة، فيصير
        // تبويب الأداء فارغاً بلا سبب في الاختبار. ليجعل
        // الفحص حتمياً: منسوبٌ واحد وغير منسوبٌ واحد.
        $attributed = $this->freshOpportunity();
        $attributed->update(['campaign_id' => $campaign->id]);
        $this->freshOpportunity();

        $this->getJson('/api/v1/campaigns/'.$campaign->id, $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.tab', 'settings')
            ->assertJsonPath('meta.tabs', ['settings', 'performance'])
            ->assertJsonStructure([
                'data' => [
                    'campaign' => ['id', 'name', 'status', 'missing_for_launch'],
                    'branches', 'channels', 'objectives', 'statuses', 'currencies', 'stages',
                ],
            ]);

        $this->getJson('/api/v1/campaigns/'.$campaign->id.'?tab=performance', $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.tab', 'performance')
            ->assertJsonStructure([
                'data' => [
                    'kpis' => ['leads', 'applied', 'enrolled', 'rejected', 'conversion_rate', 'stages'],
                    'attributed' => [['id', 'full_name', 'status']],
                    'unattributed' => [['id', 'full_name', 'status']],
                ],
            ]);
    }

    public function test_an_unknown_tab_is_rejected(): void
    {
        $this->getJson('/api/v1/campaigns/'.$this->completeCampaign()->id.'?tab=about', $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'tab');
    }

    public function test_a_complete_campaign_reports_no_missing_launch_requirements(): void
    {
        // قائمة فارغة لا null: لا شيء ناقص. الحقل يُبنى بـ when()
        // فيعود بمصفوفة missingForLaunch الفارغة لا بـ null.
        $this->getJson('/api/v1/campaigns/'.$this->completeCampaign()->id, $this->admin())
            ->assertOk()
            ->assertJsonPath('data.campaign.missing_for_launch', []);
    }

    public function test_a_draft_reports_exactly_what_blocks_its_launch(): void
    {
        // المسودة الناقصة حالةٌ مشروعة: المهم أن العميل يعرف
        // *لماذا* سيُرفض الإطلاق، لا أن يجرّب ويردّ 409 ثم يخمّن.
        $draft = $this->campaign();

        $missing = $this->getJson('/api/v1/campaigns/'.$draft->id, $this->admin())
            ->assertOk()
            ->json('data.campaign.missing_for_launch');

        $this->assertNotEmpty($missing);
        $this->assertArrayHasKey('audience', $missing);
        $this->assertArrayHasKey('channels', $missing);
    }

    public function test_guests_are_rejected_with_401(): void
    {
        $this->getJson('/api/v1/campaigns')->assertUnauthorized();
    }

    /* ------------------------------------------------------------------ */
    /* الإنشاء */
    /* ------------------------------------------------------------------ */

    public function test_a_complete_campaign_is_created_in_one_request(): void
    {
        $branch = $this->branch();

        $response = $this->postJson('/api/v1/campaigns', [
            'name' => 'Ramadan Enrollment',
            'objective' => array_key_first(CampaignService::objectives()),
            'notes' => 'حملة رمضان',
            'target_grades' => [CampaignService::targetGrades()[0]],
            'target_branches' => [$branch->id],
            'channels' => [array_key_first(CampaignService::channels())],
            'currency' => 'SAR',
            'budget' => 15000,
            'goal_leads' => 120,
        ], $this->admin())
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.name', 'Ramadan Enrollment')
            ->assertJsonPath('data.goal_leads', 120)
            ->assertJsonPath('data.missing_for_launch', []);

        $this->assertDatabaseHas('audit_logs', ['action' => 'campaign.created', 'module' => 'M07']);

        $id = $response->json('data.id');
        $this->patchJson("/api/v1/campaigns/$id/status", ['status' => 'active'], $this->admin())->assertOk();
    }

    public function test_a_partial_campaign_is_a_legal_draft(): void
    {
        // المعالج كان يفرض audience وchannels خطوتين. الطلب
        // الواحد لا يفرضهما: المسودة الناقصة حالةُ نطاق، وشرط
        // الإطلاق في missingForLaunch لا في التحقق.
        $this->postJson('/api/v1/campaigns', [
            'name' => 'Just Basics',
            'objective' => array_key_first(CampaignService::objectives()),
        ], $this->admin())
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.channels', null);
    }

    public function test_a_rival_branch_id_is_rejected_not_silently_dropped(): void
    {
        $rival = $this->rivalTenant(['M07']);

        // كان يُسقطه array_intersect بصمت فيصير الحملة بلا فروع
        // دون أن يعرف العميل. 422 تُقول «هذا المعرّف ليس لك».
        $this->postJson('/api/v1/campaigns', [
            'name' => 'Rival Branch Campaign',
            'objective' => array_key_first(CampaignService::objectives()),
            'target_grades' => [CampaignService::targetGrades()[0]],
            'target_branches' => [$rival['branch']->id],
            'channels' => [array_key_first(CampaignService::channels())],
            'currency' => 'SAR',
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'target_branches.0');
    }

    public function test_an_unknown_objective_is_rejected(): void
    {
        $this->postJson('/api/v1/campaigns', ['name' => 'X', 'objective' => 'dominate'], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'objective');
    }

    public function test_end_before_start_is_rejected(): void
    {
        $this->postJson('/api/v1/campaigns', [
            'name' => 'Backwards',
            'objective' => array_key_first(CampaignService::objectives()),
            'start_at' => '2026-06-01',
            'end_at' => '2026-01-01',
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'end_at');
    }

    /* ------------------------------------------------------------------ */
    /* آلة الحالة */
    /* ------------------------------------------------------------------ */

    public function test_the_lifecycle_runs_draft_to_archived(): void
    {
        $campaign = $this->completeCampaign();

        $this->transition($campaign, 'active', 'launched_at');
        $this->transition($campaign, 'paused');
        $this->transition($campaign, 'active', null, 'campaign.resumed');
        $this->transition($campaign, 'ended', 'ended_at');
        $this->transition($campaign, 'archived');

        $this->assertSame('archived', $campaign->fresh()->status);
    }

    public function test_an_illegal_transition_is_a_conflict_not_a_field_error(): void
    {
        $campaign = $this->completeCampaign();

        // 409 لا 422: الطلب صحيح الصياغة، لكن الحالة لا تسمح.
        // كان كل انتقال غير قانوني يصل invalid_field بـ 422،
        // فيقرأ العميل «صحّح حقلاً» وحقلٌ لا يوجد أصلاً.
        $this->transition($campaign, 'ended', null, null, 409, ErrorCode::INVALID_CAMPAIGN_TRANSITION);
    }

    public function test_a_terminated_campaign_cannot_be_resumed(): void
    {
        $campaign = $this->completeCampaign();
        $this->transition($campaign, 'active');
        $this->transition($campaign, 'ended');

        $this->transition($campaign, 'paused', null, null, 409, ErrorCode::INVALID_CAMPAIGN_TRANSITION);
        $this->assertSame('ended', $campaign->fresh()->status);
    }

    public function test_going_back_to_draft_is_refused(): void
    {
        $campaign = $this->completeCampaign();
        $this->transition($campaign, 'active');

        $this->transition($campaign, 'draft', null, null, 409, ErrorCode::INVALID_CAMPAIGN_TRANSITION);
        $this->assertSame('active', $campaign->fresh()->status);
    }

    public function test_launching_an_incomplete_campaign_reports_what_is_missing(): void
    {
        $draft = $this->campaign();

        $this->transition($draft, 'active', null, null, 409, ErrorCode::CAMPAIGN_LAUNCH_INCOMPLETE);

        $this->assertSame('draft', $draft->fresh()->status);

        // الفحص على الحملة نفسها: بيانات العيّنة تحتوي سجلات
        // campaign.launched لحملات أخرى، فالبحث العام عن الإجراء
        // يمرّ مهما رفض هذا الطلب.
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'campaign.launched',
            'entity_id' => $draft->id,
            'entity_type' => $draft->getMorphClass(),
        ]);
    }

    public function test_only_a_draft_can_be_deleted(): void
    {
        $draft = $this->campaign();

        $this->deleteJson('/api/v1/campaigns/'.$draft->id, [], $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.deleted', true);

        $this->assertDatabaseMissing('ads_campaigns', ['id' => $draft->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'campaign.deleted', 'module' => 'M07']);

        // completeCampaign() مسودةٌ مكتملة الخطوات لا حملة حيّة:
        // لا بد من إطلاقها أولاً، وإلا نجح الحذف.
        $live = $this->completeCampaign();
        $this->transition($live, 'active');

        $this->deleteJson('/api/v1/campaigns/'.$live->id, [], $this->admin())
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', ErrorCode::INVALID_CAMPAIGN_TRANSITION);

        $this->assertDatabaseHas('ads_campaigns', ['id' => $live->id]);
    }

    /* ------------------------------------------------------------------ */
    /* الإسناد */
    /* ------------------------------------------------------------------ */

    public function test_leads_are_attributed_and_detached(): void
    {
        $campaign = $this->completeCampaign();
        $this->transition($campaign, 'active');

        $leads = [$this->freshOpportunity(), $this->freshOpportunity()];

        $this->postJson("/api/v1/campaigns/{$campaign->id}/attribution", [
            'opportunity_ids' => [$leads[0]->id, $leads[1]->id],
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.attributed', 2);

        foreach ($leads as $lead) {
            $this->assertSame($campaign->id, $lead->fresh()->campaign_id);
        }

        $this->assertDatabaseHas('audit_logs', ['action' => 'campaign.attributed', 'module' => 'M07']);

        $this->deleteJson("/api/v1/campaigns/{$campaign->id}/attribution", [
            'opportunity_ids' => [$leads[0]->id],
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.unattributed', 1);

        $this->assertNull($leads[0]->fresh()->campaign_id);
        $this->assertSame($campaign->id, $leads[1]->fresh()->campaign_id);
    }

    public function test_detaching_leads_of_another_campaign_is_a_no_op(): void
    {
        $mine = $this->completeCampaign();
        $other = $this->completeCampaign(['name' => 'Other Campaign']);

        $lead = $this->freshOpportunity();
        $lead->update(['campaign_id' => $other->id]);

        $this->deleteJson("/api/v1/campaigns/{$mine->id}/attribution", [
            'opportunity_ids' => [$lead->id],
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'attribute');

        $this->assertSame($other->id, $lead->fresh()->campaign_id);
    }

    public function test_attributing_a_rival_lead_is_rejected_at_the_field(): void
    {
        $rival = $this->rivalTenant(['M07']);
        $campaign = $this->completeCampaign();

        $this->postJson("/api/v1/campaigns/{$campaign->id}/attribution", [
            'opportunity_ids' => [$rival['opportunity']->id],
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'opportunity_ids.0');

        $this->assertNull($rival['opportunity']->fresh()->campaign_id);
    }

    public function test_an_empty_selection_is_rejected(): void
    {
        $this->postJson('/api/v1/campaigns/'.$this->completeCampaign()->id.'/attribution', [
            'opportunity_ids' => [],
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'opportunity_ids');
    }

    /**
     * حالة نهائية لا تُعدّ. قبل هذا الحارس كانت POST على حملة منتهية
     * ترجع 200 وتربط العميل، فترتفع أرقام الحملة المنتهية بلا حدّ.
     */
    public function test_attributing_to_a_terminal_campaign_is_refused(): void
    {
        foreach (CampaignService::terminals() as $terminal) {
            $campaign = $this->completeCampaign(['status' => $terminal]);
            $lead = $this->freshOpportunity();

            $this->postJson("/api/v1/campaigns/{$campaign->id}/attribution", [
                'opportunity_ids' => [$lead->id],
            ], $this->admin())
                ->assertStatus(409)
                ->assertJsonPath('errors.0.code', ErrorCode::INVALID_CAMPAIGN_TRANSITION)
                ->assertJsonPath('errors.0.field', 'attribute');

            $this->assertNull($lead->fresh()->campaign_id, $terminal);
        }
    }

    /**
     * الفصل يبقى مسموحاً على حملة منتهية، وإلا استحال تنظيف
     * سجل حملة انتهت قبل إطلاق هذا الحارس.
     */
    public function test_detaching_from_a_terminal_campaign_still_works(): void
    {
        $campaign = $this->completeCampaign(['status' => 'ended']);
        $lead = $this->freshOpportunity();
        $lead->update(['campaign_id' => $campaign->id]);

        $this->deleteJson("/api/v1/campaigns/{$campaign->id}/attribution", [
            'opportunity_ids' => [$lead->id],
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.unattributed', 1);

        $this->assertNull($lead->fresh()->campaign_id);
    }

    /**
     * النقل بين الحملات مسموح، لكن لا يجوز أن يكون بلا أثر: يسجَّل
     * معرّف الحملة السابقة في سجل التدقيق. السلوك نفسه لم يتغيّر،
     * صار فقط قابلاً للتتبع.
     */
    public function test_moving_a_lead_from_another_campaign_records_the_previous_owner(): void
    {
        $mine = $this->completeCampaign();
        $other = $this->completeCampaign(['name' => 'Other Campaign']);

        $lead = $this->freshOpportunity();
        $lead->update(['campaign_id' => $other->id]);

        $this->postJson("/api/v1/campaigns/{$mine->id}/attribution", [
            'opportunity_ids' => [$lead->id],
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.attributed', 1);

        $this->assertSame($mine->id, $lead->fresh()->campaign_id);

        $log = AuditLog::where('action', 'campaign.attributed')
            ->where('entity_id', $mine->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame(
            [(int) $lead->id => (int) $other->id],
            $log->new_values['reassigned_from'] ?? null,
        );
    }

    /**
     * إعادة إسناد عميل على هذه الحملة نفسها لا تغيير، فلا يُحسب
     * ضمن "attributed" — العدّ كان يعدّ كل المحدد حتى بلا حركة.
     */
    public function test_re_attributing_a_lead_already_here_reports_zero(): void
    {
        $campaign = $this->completeCampaign();
        $lead = $this->freshOpportunity();
        $lead->update(['campaign_id' => $campaign->id]);

        $this->postJson("/api/v1/campaigns/{$campaign->id}/attribution", [
            'opportunity_ids' => [$lead->id],
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.attributed', 0);

        $this->assertSame($campaign->id, $lead->fresh()->campaign_id);

        $log = AuditLog::where('action', 'campaign.attributed')
            ->where('entity_id', $campaign->id)
            ->latest('id')
            ->first();

        $this->assertSame([], $log->new_values['reassigned_from'] ?? null);
    }

    public function test_performance_counts_only_attributed_leads(): void
    {
        $campaign = $this->completeCampaign();
        $this->transition($campaign, 'active');

        $applied = $this->freshOpportunity(null, ['status' => 'applied']);
        $enrolled = $this->freshOpportunity(null, ['status' => 'enrolled']);

        $this->postJson("/api/v1/campaigns/{$campaign->id}/attribution", [
            'opportunity_ids' => [$applied->id, $enrolled->id],
        ], $this->admin())->assertOk();

        $kpis = $this->getJson("/api/v1/campaigns/{$campaign->id}?tab=performance", $this->admin())
            ->assertOk()
            ->json('data.kpis');

        $this->assertSame(2, $kpis['leads']);
        $this->assertSame(2, $kpis['applied']);
        $this->assertSame(1, $kpis['enrolled']);
        $this->assertSame(100, $kpis['conversion_rate']);
    }

    /* ------------------------------------------------------------------ */
    /* العزل */
    /* ------------------------------------------------------------------ */

    public function test_every_route_rejects_a_rival_campaign_with_404(): void
    {
        $rival = $this->rivalTenant(['M07']);

        $campaign = AdsCampaign::create([
            'organization_id' => $rival['org']->id,
            'name' => 'Rival Campaign',
            'objective' => array_key_first(CampaignService::objectives()),
            'status' => 'active',
            'currency' => 'SAR',
        ]);
        $lead = $rival['opportunity'];

        $headers = $this->admin();

        $this->getJson("/api/v1/campaigns/$campaign->id", $headers)->assertNotFound();
        $this->getJson("/api/v1/campaigns/$campaign->id?tab=performance", $headers)->assertNotFound();
        $this->patchJson("/api/v1/campaigns/$campaign->id", [
            'name' => 'Hijacked',
            'objective' => array_key_first(CampaignService::objectives()),
            'currency' => 'SAR',
        ], $headers)->assertNotFound();
        $this->patchJson("/api/v1/campaigns/$campaign->id/status", ['status' => 'ended'], $headers)->assertNotFound();
        $this->deleteJson("/api/v1/campaigns/$campaign->id", [], $headers)->assertNotFound();
        $this->postJson("/api/v1/campaigns/$campaign->id/attribution", [
            'opportunity_ids' => [$lead->id],
        ], $headers)->assertNotFound();
        $this->deleteJson("/api/v1/campaigns/$campaign->id/attribution", [
            'opportunity_ids' => [$lead->id],
        ], $headers)->assertNotFound();

        $this->assertSame('Rival Campaign', $campaign->fresh()->name);
        $this->assertSame('active', $campaign->fresh()->status);
        $this->assertDatabaseHas('ads_campaigns', ['id' => $campaign->id]);
    }

    public function test_reads_never_include_a_rival_campaign(): void
    {
        $rival = $this->rivalTenant(['M07']);

        AdsCampaign::create([
            'organization_id' => $rival['org']->id,
            'name' => 'Rival Campaign',
            'objective' => array_key_first(CampaignService::objectives()),
            'status' => 'active',
            'currency' => 'SAR',
        ]);

        $names = $this->getJson('/api/v1/campaigns', $this->admin())
            ->assertOk()
            ->json('data.campaigns.*.name');

        $this->assertNotContains('Rival Campaign', $names);
    }

    /* ------------------------------------------------------------------ */
    /* الصلاحيات */
    /* ------------------------------------------------------------------ */

    public function test_reading_requires_the_screen_permission(): void
    {
        $user = $this->userWithPermissions([
            ['module' => 'M01', 'key' => 'm01.screen'],
        ]);

        $this->getJson('/api/v1/campaigns', $this->tokenFor($user))
            ->assertForbidden()
            ->assertJsonPath('meta.required_permission', 'm07.screen');
    }

    public function test_writing_requires_the_record_permission(): void
    {
        $user = $this->userWithPermissions([
            ['module' => 'M07', 'key' => 'm07.screen'],
        ]);

        $headers = $this->tokenFor($user);

        $this->getJson('/api/v1/campaigns', $headers)->assertOk();

        $this->postJson('/api/v1/campaigns', [
            'name' => 'Nope',
            'objective' => array_key_first(CampaignService::objectives()),
        ], $headers)
            ->assertForbidden()
            ->assertJsonPath('meta.required_permission', 'm07.record');

        $this->assertDatabaseMissing('ads_campaigns', ['name' => 'Nope']);
    }

    /* ------------------------------------------------------------------ */
    /* مساعدات */
    /* ------------------------------------------------------------------ */

    private function transition(
        AdsCampaign $campaign,
        string $status,
        ?string $timestampColumn = null,
        ?string $audit = null,
        int $expected = 200,
        ?string $code = null
    ): void {
        $response = $this->patchJson(
            "/api/v1/campaigns/{$campaign->id}/status",
            ['status' => $status],
            $this->admin(),
        );

        $response->assertStatus($expected);

        if ($code !== null) {
            $response->assertJsonPath('errors.0.code', $code);
        } else {
            $response->assertOk()->assertJsonPath('data.status', $status);
        }

        $campaign->refresh();

        if ($timestampColumn !== null) {
            $this->assertNotNull($campaign->{$timestampColumn}, $timestampColumn);
        }

        if ($audit !== null) {
            $this->assertDatabaseHas('audit_logs', ['action' => $audit, 'module' => 'M07']);
        }
    }

    private function campaign(array $attrs = []): AdsCampaign
    {
        return AdsCampaign::create($attrs + [
            'organization_id' => $this->primaryOrg()->id,
            'name' => $attrs['name'] ?? 'Draft Campaign',
            'objective' => $attrs['objective'] ?? array_key_first(CampaignService::objectives()),
            'status' => $attrs['status'] ?? 'draft',
            'currency' => $attrs['currency'] ?? 'SAR',
        ]);
    }

    /** حملة مكتملة الخطوات: تُطلق بلا 409. */
    private function completeCampaign(array $attrs = []): AdsCampaign
    {
        return $this->campaign($attrs + [
            'target_grades' => [CampaignService::targetGrades()[0]],
            'target_branches' => [$this->branch()->id],
            'channels' => [array_key_first(CampaignService::channels())],
            'currency' => 'SAR',
        ]);
    }
}
