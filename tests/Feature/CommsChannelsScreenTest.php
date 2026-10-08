<?php

namespace Tests\Feature;

use App\Models\CommChannel;
use App\Models\DeliveryLog;
use App\Models\MessageTemplate;
use App\Models\OrganizationSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M12 — شاشة «القنوات والتفضيلات» حسب التصميم: القنوات بمرسلها المعتمد، القوالب مجمعة بقنواتها،
 * حالات الرسالة الأربع (أُرسلت · قُبلت لدى الموفر · سُلّمت · قُرئت)، وتنبيه الملاحظات الداخلية.
 */
class CommsChannelsScreenTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function admin(): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
    }

    private function template(string $name, string $channel, string $scenario = 'visit_reminder', bool $approved = true): MessageTemplate
    {
        return MessageTemplate::create([
            'organization_id' => $this->admin()->organization_id,
            'name' => $name, 'scenario' => $scenario, 'channel' => $channel,
            'subject' => $channel === 'email' ? 'موضوع' : null, 'body' => 'نص '.$name,
            'is_active' => true, 'is_approved' => $approved,
        ]);
    }

    public function test_channels_screen_matches_the_design_sections(): void
    {
        $this->actingAs($this->admin())
            ->get(route('communications.index'))
            ->assertOk()
            ->assertSee(__('messages.comms.ui.channels_title'))
            ->assertSee(__('messages.comms.ui.channel_names')['email'])
            ->assertSee(__('messages.comms.ui.sender_pending'))
            ->assertSee(__('messages.comms.ui.state_whatsapp'))
            ->assertSee(__('messages.comms.ui.channel_names')['inapp'])
            ->assertSee(__('messages.comms.ui.internal_notes_warning'))
            ->assertSee(__('messages.comms.ui.statuses_title'))
            ->assertSee(__('messages.comms.delivery_status.accepted'))
            ->assertSee(__('messages.comms.ui.status_meaning')['accepted'])
            ->assertSee(__('messages.comms.ui.statuses_note'))
            ->assertSee(__('messages.comms.ui.prefs_title'))
            ->assertSee(__('messages.comms.ui.center_title'))
            ->assertDontSee(__('messages.comms.kpi_today'));
    }

    public function test_templates_are_grouped_by_channel_with_reminder_timing(): void
    {
        $this->template('تأكيد حجز زيارة', 'email', 'general');
        $this->template('تأكيد حجز زيارة', 'whatsapp', 'general');
        $this->template('تذكير قبل الموعد', 'whatsapp');

        OrganizationSetting::updateOrCreate(
            ['organization_id' => $this->admin()->organization_id, 'key' => 'reminder_lead_min'],
            ['group' => 's05', 'value' => 1440, 'is_default' => false],
        );

        $this->actingAs($this->admin())
            ->get(route('communications.index'))
            ->assertSee('تأكيد حجز زيارة')
            ->assertSee(__('messages.comms.ui.short')['email'].' + WhatsApp')
            ->assertSee(__('messages.comms.ui.before', ['time' => __('messages.comms.ui.hours', ['n' => 24])]));
    }

    public function test_disabled_channel_offers_enable_and_edit_saves_sender_with_audit(): void
    {
        CommChannel::where('organization_id', $this->admin()->organization_id)->where('key', 'sms')->update(['is_enabled' => false]);

        $this->actingAs($this->admin())
            ->get(route('communications.index'))
            ->assertSee(__('messages.comms.ui.state_off'))
            ->assertSee(route('communications.channels.toggle', ['channel' => 'sms']), false);

        $this->patch(route('communications.channels.update', ['channel' => 'email']), ['enabled' => 1, 'sender' => 'admissions@school.example'])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertSame('admissions@school.example', CommChannel::where('organization_id', $this->admin()->organization_id)->where('key', 'email')->value('sender'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'comms.channel_updated', 'module' => 'M12']);

        $this->get(route('communications.index'))->assertSee('admissions@school.example');

        $this->patch(route('communications.channels.update', ['channel' => 'email']), ['enabled' => 1, 'sender' => 'not-an-email'])
            ->assertSessionHasErrors('sender');
    }

    public function test_accepted_by_provider_sits_between_sent_and_delivered(): void
    {
        $log = DeliveryLog::create([
            'organization_id' => $this->admin()->organization_id,
            'channel' => 'whatsapp', 'recipient' => '0100', 'direction' => 'out', 'status' => 'sent', 'sent_at' => now(),
        ]);

        $this->actingAs($this->admin());
        $this->patch(route('communications.deliveries.status', $log), ['status' => 'accepted'])->assertSessionHasNoErrors();
        $this->assertSame('accepted', $log->fresh()->status);

        // «قُرئت» لا تسبق «سُلّمت».
        $this->patch(route('communications.deliveries.status', $log), ['status' => 'read'])->assertSessionHasErrors('status');
        $this->patch(route('communications.deliveries.status', $log), ['status' => 'delivered'])->assertSessionHasNoErrors();
        $this->patch(route('communications.deliveries.status', $log), ['status' => 'read'])->assertSessionHasNoErrors();
        $this->assertSame('read', $log->fresh()->status);

        $this->get(route('communications.index', ['tab' => 'deliveries']))->assertSee(__('messages.comms.delivery_status.read'));
    }
}
