<?php

namespace Tests\Feature\M12;

use App\Models\DeliveryLog;
use App\Models\MessageTemplate;
use App\Models\OrganizationSetting;
use App\Models\ReadinessPreflightRun;
use App\Services\Readiness\ReadinessService;
use Tests\Feature\Api\ApiTestCase;

/**
 * تصحيحات المراجعة (ص 76–81): لا رموز داخلية في الواجهة، المتغيرات عدّاد مضغوط، إجراءات الحالة في زر الصف،
 * وفحص ما قبل التشغيل يعرض النتيجة محسوبة لحظيًا قبل أول تشغيل محفوظ.
 */
class CommsReadinessFixTest extends ApiTestCase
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

    public function test_pending_reminder_note_links_to_visit_rules_without_internal_code(): void
    {
        OrganizationSetting::where('organization_id', $this->primaryOrg()->id)->where('key', 'reminder_lead_min')->delete();
        $this->template(['name' => 'تذكير', 'scenario' => 'visit_reminder']);

        $this->actingAs($this->primaryAdmin())
            ->get(route('communications.index'))
            ->assertOk()
            ->assertSee(__('messages.comms.ui.before_pending'))
            ->assertSee(route('settings.index', ['tab' => 'visits']), false)
            ->assertDontSee('S05')
            ->assertDontSee('(S02)');
    }

    public function test_template_variables_render_as_count_and_preview_labels_both_approvals(): void
    {
        $tpl = $this->template(['body' => 'أهلًا {{اسم_ولي_الأمر}} من {{الفرع}} يوم {{تاريخ_الزيارة}}']);

        $html = $this->actingAs($this->primaryAdmin())
            ->get(route('communications.index', ['tab' => 'templates', 'preview' => $tpl->id]))
            ->assertOk()
            ->assertSee(trans_choice('m12.templates.vars_count', 3, ['count' => 3]))
            ->assertSee(__('m12.templates.internal_approved_badge'))
            ->getContent();

        // لا رموز {{…}} خام في جدول القوالب.
        $table = substr($html, strpos($html, 'sf-table'), strpos($html, 'sf-preview') - strpos($html, 'sf-table'));
        $this->assertStringNotContainsString('{{اسم_ولي_الأمر}}', $table);
    }

    public function test_manual_status_actions_live_in_a_row_button_not_in_the_detail_text(): void
    {
        DeliveryLog::create([
            'organization_id' => $this->primaryOrg()->id, 'channel' => 'sms', 'recipient' => '0100',
            'direction' => 'out', 'status' => 'sent', 'transport' => 'manual', 'sent_at' => now(),
        ]);

        $this->actingAs($this->primaryAdmin())
            ->get(route('communications.index', ['tab' => 'deliveries']))
            ->assertOk()
            ->assertSee(__('m12.log.update_status'))
            ->assertSee(__('m12.log.update_status_title'))
            ->assertSee(__('m12.log.detail_awaiting'));
    }

    public function test_preflight_shows_live_findings_before_the_first_saved_run(): void
    {
        $this->assertSame(0, ReadinessPreflightRun::count());
        $admin = $this->primaryAdmin();
        $findings = app(ReadinessService::class)->findings($admin);

        $res = $this->actingAs($admin)->get(route('settings.readiness.index', ['tab' => 'preflight']))
            ->assertOk()
            ->assertSee(__('m12.preflight.empty_title'))
            ->assertSee(__('m12.preflight.live_preview_body'))
            ->assertSee(__('m12.preflight.result_title'))
            ->assertSee(__('m12.preflight.scope_title'))
            ->assertSee(__('m12.preflight.ack_needs_run'))
            ->assertSee($findings[0]['title']);

        // المعاينة لا تحفظ تشغيلًا ولا تتيح الإقرار.
        $this->assertSame(0, ReadinessPreflightRun::count());
        $this->assertSame(0, preg_match('/readiness\/preflight\/\d+\/acknowledge/', $res->getContent()));
    }

    public function test_readiness_uses_arabic_timezone_label_and_no_internal_section_code(): void
    {
        $this->assertSame('الرياض (GMT+3)', ReadinessService::timezoneLabel('Asia/Riyadh'));
        $this->assertSame('Mars/Base', ReadinessService::timezoneLabel('Mars/Base'));

        $this->actingAs($this->primaryAdmin())
            ->get(route('settings.readiness.index'))
            ->assertOk()
            ->assertSee(__('m12.readiness.legacy.title'))
            ->assertDontSee('(S12)')
            ->assertDontSee('m04.record');
    }
}
