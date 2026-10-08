<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\Branch;
use App\Models\CommChannel;
use App\Models\DeliveryLog;
use App\Models\MessageTemplate;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M12 التواصل والإشعارات — القنوات، القوالب، سجل التسليم، النطاق. */
class CommsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function superAdmin(): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
    }

    private function makeLead(string $status = 'new'): Opportunity
    {
        $branch = Branch::firstOrFail();
        $year = AcademicYear::where('is_current', true)->firstOrFail();

        return Opportunity::create([
            'organization_id' => $branch->organization_id,
            'branch_id' => $branch->id,
            'academic_year_id' => $year->id,
            'status' => $status,
            'grade' => 'الأول الابتدائي',
            'first_name' => 'اتصال',
            'last_name' => 'اختبار',
            'phone' => '0501112222',
            'email' => 'comms' . str()->random(5) . '@example.test',
            'source' => 'other',
            'created_by' => $this->superAdmin()->id,
            'updated_by' => $this->superAdmin()->id,
            'last_activity_at' => now(),
        ]);
    }

    private function makeTemplate(bool $approved = true, string $channel = 'whatsapp'): MessageTemplate
    {
        return MessageTemplate::create([
            'organization_id' => $this->superAdmin()->organization_id,
            'name' => 'قالب اختبار',
            'scenario' => 'welcome',
            'channel' => $channel,
            'subject' => 'مرحباً',
            'body' => 'نص تجريبي للقالب',
            'is_active' => true,
            'is_approved' => $approved,
            'approved_by' => $approved ? $this->superAdmin()->id : null,
            'approved_at' => $approved ? now() : null,
            'created_by' => $this->superAdmin()->name,
        ]);
    }

    private function makeDelivery(string $status = 'sent'): DeliveryLog
    {
        $lead = $this->makeLead();
        $template = $this->makeTemplate();
        $application = Application::create([
            'organization_id' => $this->superAdmin()->organization_id,
            'opportunity_id' => $lead->id,
            'academic_year_id' => $lead->academic_year_id,
            'branch_id' => $lead->branch_id,
            'status' => 'decision',
            'grade' => $lead->grade,
            'first_name' => $lead->first_name,
            'last_name' => $lead->last_name,
            'english_name' => 'Comms Test',
            'birth_date' => '2018-01-01',
            'phone' => $lead->phone,
            'email' => $lead->email,
            'guardian_name' => 'ولي الأمر',
            'guardian_relation' => 'أب',
            'assigned_to' => $this->superAdmin()->id,
            'last_activity_at' => now(),
        ]);

        return DeliveryLog::create([
            'organization_id' => $this->superAdmin()->organization_id,
            'template_id' => $template->id,
            'opportunity_id' => $lead->id,
            'application_id' => $application->id,
            'channel' => 'whatsapp',
            'recipient' => $lead->phone,
            'direction' => 'out',
            'status' => $status,
            'sent_at' => now(),
            'delivered_at' => $status === 'delivered' || $status === 'read' ? now() : null,
            'read_at' => $status === 'read' ? now() : null,
        ]);
    }

    public function test_guests_are_redirected_to_login_on_communications(): void
    {
        $this->get('/communications')->assertRedirect('/login');
    }

    public function test_super_admin_can_view_communications_index(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('communications.index'))
            ->assertOk()
            ->assertSee('M12', false)
            ->assertSee(__('messages.comms.tabs.channels'))
            ->assertSee(__('messages.comms.tabs.templates'))
            ->assertSee(__('messages.comms.tabs.deliveries'));
    }

    public function test_channel_can_be_disabled_with_audit(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->post(route('communications.channels.toggle', ['channel' => 'whatsapp']), ['enabled' => 0])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $channel = CommChannel::where('organization_id', $user->organization_id)->where('key', 'whatsapp')->firstOrFail();
        $this->assertFalse($channel->is_enabled);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'comms.channel_toggle',
            'module' => 'M12',
        ]);
    }

    public function test_invalid_channel_toggle_is_rejected(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('communications.channels.toggle', ['channel' => 'telegram']), ['enabled' => 1])
            ->assertRedirect()
            ->assertSessionHasErrors('channel');
    }

    public function test_template_can_be_created_and_audited(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('communications.templates.store'), [
                'name' => 'رسالة جديدة',
                'scenario' => 'followup',
                'channel' => 'sms',
                'subject' => 'متابعة',
                'body' => 'نود متابعة ملفكم.',
            ])
            ->assertRedirect(route('communications.index', ['tab' => 'templates']))
            ->assertSessionHas('sf_toast');

        $template = MessageTemplate::where('name', 'رسالة جديدة')->firstOrFail();
        $this->assertFalse($template->is_approved);
        $this->assertSame('followup', $template->scenario);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'comms.template_created',
            'module' => 'M12',
        ]);
    }

    public function test_template_can_be_approved_and_audited(): void
    {
        $template = $this->makeTemplate(false);

        $this->actingAs($this->superAdmin())
            ->post(route('communications.templates.approve', $template))
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertTrue($template->fresh()->is_approved);
        $this->assertNotNull($template->fresh()->approved_by);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'comms.template_approved',
            'module' => 'M12',
        ]);
    }

    public function test_unapproved_template_cannot_be_sent(): void
    {
        $lead = $this->makeLead();
        $template = $this->makeTemplate(false);

        $this->actingAs($this->superAdmin())
            ->post(route('communications.send'), [
                'template_id' => $template->id,
                'channel' => 'whatsapp',
                'opportunity_id' => $lead->id,
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('template');

        $this->assertDatabaseMissing('delivery_logs', [
            'template_id' => $template->id,
        ]);
    }

    public function test_disabled_channel_cannot_receive_send(): void
    {
        $lead = $this->makeLead();
        $template = $this->makeTemplate();

        $this->actingAs($this->superAdmin())
            ->post(route('communications.send'), [
                'template_id' => $template->id,
                'channel' => 'phone',
                'opportunity_id' => $lead->id,
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('channel');

        $this->assertDatabaseMissing('delivery_logs', [
            'opportunity_id' => $lead->id,
        ]);
    }

    public function test_send_records_delivery_with_link_and_audit(): void
    {
        $user = $this->superAdmin();
        $lead = $this->makeLead();
        $template = $this->makeTemplate();

        $application = Application::create([
            'organization_id' => $user->organization_id,
            'opportunity_id' => $lead->id,
            'academic_year_id' => $lead->academic_year_id,
            'branch_id' => $lead->branch_id,
            'status' => 'decision',
            'grade' => $lead->grade,
            'first_name' => $lead->first_name,
            'last_name' => $lead->last_name,
            'english_name' => 'Comms Test',
            'birth_date' => '2018-01-01',
            'phone' => $lead->phone,
            'email' => $lead->email,
            'guardian_name' => 'ولي الأمر',
            'guardian_relation' => 'أب',
            'assigned_to' => $user->id,
            'last_activity_at' => now(),
        ]);

        $this->actingAs($user)
            ->post(route('communications.send'), [
                'template_id' => $template->id,
                'channel' => 'whatsapp',
                'opportunity_id' => $lead->id,
            ])
            ->assertRedirect(route('communications.index', ['tab' => 'deliveries']))
            ->assertSessionHas('sf_toast');

        $log = DeliveryLog::where('opportunity_id', $lead->id)->firstOrFail();
        $this->assertSame('sent', $log->status);
        $this->assertSame('out', $log->direction);
        $this->assertSame($application->id, $log->application_id);
        $this->assertSame($lead->phone, $log->recipient);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'comms.delivery_sent',
            'module' => 'M12',
        ]);
    }

    public function test_delivery_status_transitions_are_enforced(): void
    {
        $user = $this->superAdmin();
        $log = $this->makeDelivery('sent');

        $this->actingAs($user)
            ->patch(route('communications.deliveries.status', $log), ['status' => 'delivered'])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');
        $this->assertSame('delivered', $log->fresh()->status);

        $this->actingAs($user)
            ->patch(route('communications.deliveries.status', $log->fresh()), ['status' => 'read'])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');
        $this->assertSame('read', $log->fresh()->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'comms.delivery_status',
            'module' => 'M12',
        ]);
    }

    public function test_failed_delivery_can_be_retried(): void
    {
        $log = $this->makeDelivery('failed');

        $this->actingAs($this->superAdmin())
            ->patch(route('communications.deliveries.status', $log), ['status' => 'sent'])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertSame('sent', $log->fresh()->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'comms.delivery_retried',
            'module' => 'M12',
        ]);
    }

    public function test_delivery_status_cannot_skip_delivered(): void
    {
        $log = $this->makeDelivery('sent');

        $this->actingAs($this->superAdmin())
            ->patch(route('communications.deliveries.status', $log), ['status' => 'read'])
            ->assertRedirect()
            ->assertSessionHasErrors('status');

        $this->assertSame('sent', $log->fresh()->status);
    }

    public function test_comms_actions_denied_to_user_of_another_organization(): void
    {
        $otherOrg = Organization::create([
            'name' => 'منظمة أخرى',
            'slug' => 'other-comms-' . str()->random(6),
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

        $template = $this->makeTemplate(false);
        $log = $this->makeDelivery('sent');

        $this->actingAs($otherUser)
            ->post(route('communications.templates.approve', $template))
            ->assertStatus(403);

        $this->actingAs($otherUser)
            ->patch(route('communications.deliveries.status', $log), ['status' => 'delivered'])
            ->assertStatus(403);

        $this->actingAs($otherUser)
            ->post(route('communications.send'), [
                'template_id' => $template->id,
                'channel' => 'whatsapp',
                'opportunity_id' => $log->opportunity_id,
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('template');

        $lead = $this->makeLead();
        $this->actingAs($otherUser)
            ->post(route('communications.send'), [
                'template_id' => $template->id,
                'channel' => 'whatsapp',
                'opportunity_id' => $lead->id,
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('template');
    }

    public function test_index_shows_delivery_log_with_status_and_links(): void
    {
        $log = $this->makeDelivery('delivered');

        $this->actingAs($this->superAdmin())
            ->get(route('communications.index', ['tab' => 'deliveries']))
            ->assertOk()
            ->assertSee(__('messages.comms.ui.short')[$log->channel])
            ->assertSee(__('messages.comms.delivery_status.delivered'))
            ->assertSee(route('leads.show', ['opportunity' => $log->opportunity_id]));
    }
}