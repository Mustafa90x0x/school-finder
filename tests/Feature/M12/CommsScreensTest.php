<?php

namespace Tests\Feature\M12;

use App\Models\Branch;
use App\Models\DeliveryLog;
use App\Models\MessageTemplate;
use App\Models\Opportunity;
use Tests\Feature\Api\ApiTestCase;

/**
 * M12 داخل إطار الإعدادات (لوحة التصميم ص 76–78): القنوات · القوالب · سجل التسليم.
 * لا موفر متصل: الإرسال تسجيل يدوي باسم المنفّذ، ولا ادعاء وصول.
 */
class CommsScreensTest extends ApiTestCase
{
    private function template(array $attrs = []): MessageTemplate
    {
        return MessageTemplate::create($attrs + [
            'organization_id' => $this->primaryOrg()->id,
            'name' => 'قالب اختبار',
            'scenario' => 'general',
            'channel' => 'whatsapp',
            'body' => 'نص ثابت',
            'is_active' => true,
            'is_approved' => true,
        ]);
    }

    private function screenOnlyUser()
    {
        return $this->userWithPermissions([['module' => 'M12', 'key' => 'm12.screen']], $this->primaryOrg());
    }

    public function test_three_views_render_inside_the_settings_frame(): void
    {
        $this->actingAs($this->primaryAdmin());

        foreach (['channels', 'templates', 'deliveries'] as $tab) {
            $this->get(route('communications.index', ['tab' => $tab]))
                ->assertOk()
                ->assertSee(__('m12.settings_title'))
                ->assertSee(__('settings_tabs.comms'))
                ->assertSee(route('settings.readiness.index'), false)
                ->assertSee(__('messages.comms.tabs.' . $tab))
                ->assertSee(__('m12.subtabs_label'));
        }

        $this->get(route('communications.index'))->assertSee(__('m12.provider.not_connected'));
        $this->get(route('communications.index', ['tab' => 'templates']))
            ->assertSee(__('m12.templates.col_variables'))
            ->assertSee(__('m12.templates.approval.provider_not_connected'))
            ->assertSee(__('m12.templates.preview_note'));
        $this->get(route('communications.index', ['tab' => 'deliveries']))
            ->assertSee(__('m12.log.kpi.awaiting'))
            ->assertSee(__('m12.log.reasons_title'))
            ->assertSee(__('m12.log.bulk_retry_disabled'));
    }

    public function test_template_preview_fills_variables_from_a_real_record(): void
    {
        $lead = $this->freshOpportunity();
        $lead->update(['guardian_name' => 'منى الشريف']);
        $tpl = $this->template(['body' => 'أهلًا {{اسم_ولي_الأمر}} من {{الفرع}}']);

        $this->actingAs($this->primaryAdmin())
            ->get(route('communications.index', ['tab' => 'templates', 'preview' => $tpl->id, 'record' => $lead->id]))
            ->assertOk()
            ->assertSee('أهلًا منى الشريف من ' . $lead->branch->name);
    }

    public function test_send_is_recorded_as_manual_with_executor_and_blocks_on_missing_variables(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->freshOpportunity();
        $this->assertNull($lead->guardian_name);
        $this->actingAs($admin);

        $plain = $this->template();
        $this->post(route('communications.send'), ['template_id' => $plain->id, 'channel' => 'whatsapp', 'opportunity_id' => $lead->id])
            ->assertRedirect(route('communications.index', ['tab' => 'deliveries']))
            ->assertSessionHas('sf_toast');
        $log = DeliveryLog::where('template_id', $plain->id)->firstOrFail();
        $this->assertSame('manual', $log->transport);
        $this->assertSame($admin->id, $log->sent_by);

        // قيمة غائبة في السجل تمنع الإرسال بدل أن تخرج الرسالة فارغة.
        $withVar = $this->template(['body' => 'أهلًا {{اسم_ولي_الأمر}}']);
        $this->post(route('communications.send'), ['template_id' => $withVar->id, 'channel' => 'whatsapp', 'opportunity_id' => $lead->id])
            ->assertSessionHasErrors('opportunity_id');

        // متغير غير معروف يمنع الإرسال دائمًا.
        $unknown = $this->template(['body' => 'رابط {{رابط_سري}}']);
        $this->post(route('communications.send'), ['template_id' => $unknown->id, 'channel' => 'whatsapp', 'opportunity_id' => $lead->id])
            ->assertSessionHasErrors('template');

        $this->assertSame(1, DeliveryLog::whereIn('template_id', [$withVar->id, $unknown->id, $plain->id])->count());
    }

    public function test_failure_reason_and_retry_on_the_same_row(): void
    {
        $this->actingAs($this->primaryAdmin());
        $log = DeliveryLog::create([
            'organization_id' => $this->primaryOrg()->id, 'channel' => 'sms', 'recipient' => '0100',
            'direction' => 'out', 'status' => 'sent', 'transport' => 'manual', 'sent_at' => now(),
        ]);

        $this->patch(route('communications.deliveries.status', $log), ['status' => 'failed', 'failure_reason' => 'channel_disabled'])->assertSessionHasNoErrors();
        $this->assertSame('channel_disabled', $log->fresh()->failure_reason);

        $this->patch(route('communications.deliveries.status', $log), ['status' => 'failed', 'failure_reason' => 'nope'])->assertSessionHasErrors('failure_reason');

        $this->patch(route('communications.deliveries.status', $log), ['status' => 'sent'])->assertSessionHasNoErrors();
        $fresh = $log->fresh();
        $this->assertSame('sent', $fresh->status);
        $this->assertSame(2, $fresh->attempts);
        $this->assertNull($fresh->failure_reason);
        $this->assertDatabaseHas('audit_logs', ['action' => 'comms.delivery_retried', 'module' => 'M12']);
    }

    public function test_screen_only_user_cannot_write_and_sees_disabled_actions(): void
    {
        $user = $this->screenOnlyUser();
        $tpl = $this->template(['is_approved' => false]);
        $log = DeliveryLog::where('organization_id', $this->primaryOrg()->id)->firstOrFail();
        $this->actingAs($user);

        $this->get(route('communications.index', ['tab' => 'templates']))->assertOk()->assertSee(__('m12.templates.no_permission_reason'));
        $this->post(route('communications.channels.toggle', ['channel' => 'sms']), ['enabled' => 0])->assertForbidden();
        $this->post(route('communications.templates.store'), ['name' => 'x', 'scenario' => 'general', 'channel' => 'sms', 'body' => 'y'])->assertForbidden();
        $this->post(route('communications.templates.approve', $tpl))->assertForbidden();
        $this->post(route('communications.send'), ['template_id' => $tpl->id, 'channel' => 'sms'])->assertForbidden();
        $this->patch(route('communications.deliveries.status', $log), ['status' => 'delivered'])->assertForbidden();
        $this->assertFalse($tpl->fresh()->is_approved);
    }

    public function test_branch_scoped_user_sees_only_logs_of_own_branches(): void
    {
        $org = $this->primaryOrg();
        $branches = Branch::where('organization_id', $org->id)->orderBy('id')->get();
        $mine = $this->freshOpportunity(null, ['branch_id' => $branches[0]->id, 'guardian_name' => 'ولي فرعي']);
        $other = $this->freshOpportunity(null, ['branch_id' => $branches[1]->id]);
        $make = fn (Opportunity $o, string $recipient) => DeliveryLog::create([
            'organization_id' => $org->id, 'opportunity_id' => $o->id, 'channel' => 'sms', 'recipient' => $recipient,
            'direction' => 'out', 'status' => 'sent', 'sent_at' => now(),
        ]);
        $make($mine, 'MINE-0001');
        $foreign = $make($other, 'OTHER-0002');

        $user = $this->branchScopedUser([$branches[0]->id], ['m12.screen', 'm12.record']);
        $this->actingAs($user)
            ->get(route('communications.index', ['tab' => 'deliveries', 'channel' => 'sms']))
            ->assertOk()
            ->assertSee($mine->contact_name)
            ->assertDontSee(route('leads.show', ['opportunity' => $other->id]), false);

        $this->patch(route('communications.deliveries.status', $foreign), ['status' => 'accepted'])->assertForbidden();
        $this->assertSame('sent', $foreign->fresh()->status);
    }

    public function test_export_requires_permission_and_is_audited(): void
    {
        $this->actingAs($this->screenOnlyUser())
            ->get(route('communications.deliveries.export'))
            ->assertForbidden();

        $response = $this->actingAs($this->primaryAdmin())->get(route('communications.deliveries.export', ['status' => 'failed']));
        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString(__('m12.log.csv_header')[7], $csv);
        $this->assertDatabaseHas('audit_logs', ['action' => 'comms.deliveries_exported', 'module' => 'M12']);

        $this->get(route('communications.deliveries.export', ['period' => 'forever']))->assertSessionHasErrors('period');
    }

    public function test_period_filter_and_summary_counts(): void
    {
        $this->actingAs($this->primaryAdmin());
        $failed = DeliveryLog::where('organization_id', $this->primaryOrg()->id)->where('status', 'failed')->count();

        $this->get(route('communications.index', ['tab' => 'deliveries', 'period' => 'today']))
            ->assertOk()
            ->assertSee(__('m12.log.kpi.sent_today'));

        $old = DeliveryLog::create([
            'organization_id' => $this->primaryOrg()->id, 'channel' => 'email', 'recipient' => 'OLD-RECIPIENT@x.test',
            'direction' => 'out', 'status' => 'failed', 'failure_reason' => 'invalid_recipient', 'sent_at' => now()->subDays(40),
        ]);
        $old->forceFill(['created_at' => now()->subDays(40)])->save();

        $this->get(route('communications.index', ['tab' => 'deliveries', 'period' => '30d']))->assertDontSee('OLD-RECIPIENT@x.test');
        $this->get(route('communications.index', ['tab' => 'deliveries']))->assertSee('OLD-RECIPIENT@x.test');
        $this->assertSame($failed + 1, \App\Services\CommsService::summary(\App\Services\CommsService::scopedDeliveries($this->primaryAdmin()))['failed']);
    }
}
