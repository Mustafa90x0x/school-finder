<?php

namespace Tests\Feature;

use App\Models\AdsCampaign;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M07 الإعلانات الذكية — الحملات، الإنشاء 4 خطوات، ملف الحملة (إعداد/أداء)، دورة الحياة، الإسناد، النطاق. */
class CampaignM07Test extends TestCase
{
    use \Tests\Feature\M07\ConfiguresAdsPayments;

    /** أسعار الباقات قرار معلّق وبوابة الدفع خارجية: مسار الدفع يُختبر بسعرين وبوابة وهمية متصلة. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->configureAdsPayments();
    }

    use RefreshDatabase;

    protected $seed = true;

    private function superAdmin(): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
    }

    private function draftCampaign(array $overrides = []): AdsCampaign
    {
        return AdsCampaign::create([
            'organization_id' => $this->superAdmin()->organization_id,
            'name' => 'حملة اختبار',
            'objective' => 'leads',
            'status' => 'draft',
            'created_by' => $this->superAdmin()->id,
            ...$overrides,
        ]);
    }

    private function completeDraft(): AdsCampaign
    {
        $campaign = $this->draftCampaign([
            'channels' => ['google', 'whatsapp'],
            'target_grades' => ['الأول الابتدائي'],
            'target_branches' => [Branch::firstOrFail()->id],
        ]);

        return $campaign->fresh();
    }

    private function paymentMethod(): \App\Models\PaymentMethod
    {
        $orgId = $this->superAdmin()->organization_id;

        return \App\Models\PaymentMethod::where('organization_id', $orgId)->first()
            ?? \App\Models\PaymentMethod::create(['organization_id' => $orgId, 'provider' => 'card', 'label' => 'بطاقة', 'masked' => '•••• 4242', 'is_default' => true]);
    }

    public function test_guests_are_redirected_to_login_on_campaigns(): void
    {
        $this->get('/campaigns')->assertRedirect('/login');
    }

    public function test_super_admin_can_view_campaigns_index_with_tabs_and_kpi(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('campaigns.index'))
            ->assertOk()
            ->assertSee('M07', false)
            ->assertSee(__('messages.campaigns.tabs.campaigns'))
            ->assertSee(__('messages.campaigns.tabs.create'))
            ->assertSee(__('messages.campaigns.kpi_total'));
    }

    public function test_campaigns_index_can_be_filtered_by_status(): void
    {
        $campaign = $this->completeDraft();

        $this->actingAs($this->superAdmin())
            ->get(route('campaigns.index', ['status' => 'draft']))
            ->assertOk()
            ->assertSee($campaign->name)
            ->assertSee(__('messages.campaigns.statuses.draft'));
    }

    public function test_unknown_step_url_redirects_to_index(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('campaigns.create', ['step' => 9]))
            ->assertRedirect(route('campaigns.index'));
    }

    public function test_step_beyond_one_without_draft_redirects_to_first_step(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('campaigns.create', ['step' => 3]))
            ->assertRedirect(route('campaigns.create', ['step' => 1]));
    }

    /** بيانات صالحة للخطوة 1 (الاستهداف والنتيجة). */
    private function targeting(array $overrides = []): array
    {
        return [
            'name' => 'حملة KG 2026',
            'outcome' => 'visit',
            'branch_id' => Branch::firstOrFail()->id,
            'academic_year_id' => \App\Models\AcademicYear::where('is_current', true)->firstOrFail()->id,
            'governorate' => 'الرياض',
            'area' => 'وسط الرياض',
            'neighborhoods' => ['العليا', 'السليمانية'],
            'stages' => ['kg'],
            'curricula' => ['languages'],
            'intent' => 'next',
            ...$overrides,
        ];
    }

    public function test_full_wizard_creates_and_launches_campaign_with_audit(): void
    {
        $user = $this->superAdmin();
        $this->actingAs($user);

        // الخطوة 1 — الاستهداف والنتيجة (الحفظ الأول يُنشئ المسودة)
        $this->post(route('campaigns.step.store', ['step' => 1]), $this->targeting())
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $campaign = AdsCampaign::where('organization_id', $user->organization_id)->latest('id')->firstOrFail();
        $this->assertSame('draft', $campaign->status);
        $this->assertSame('visit', $campaign->outcome);
        $this->assertSame('leads', $campaign->objective, 'objective تُملأ من النتيجة لعقد الـ API');
        $this->assertSame([Branch::firstOrFail()->id], $campaign->target_branches);
        $this->assertSame(['kg'], $campaign->stages);
        $this->assertSame('book_visit', $campaign->cta, 'زر الإجراء يُقترح من النتيجة');
        $this->assertDatabaseHas('audit_logs', ['action' => 'campaign.created', 'module' => 'M07']);

        // الخطوة 2 — المحتوى الإبداعي
        $this->post(route('campaigns.step.store', ['step' => 2]), [
            'campaign_id' => $campaign->id,
            'headline' => 'سجّل طفلك في KG',
            'body' => 'فصول صغيرة ومعلمات متخصصات.',
            'cta' => 'book_visit',
            'intent' => 'next',
        ])
            ->assertRedirect(route('campaigns.create', ['step' => 3, 'campaign' => $campaign->id]))
            ->assertSessionHasNoErrors();

        // الخطوة 3 — الباقة والجدولة والدفع (صاحب الإذن المالي يدفع مباشرة وتصدر فاتورة)
        $method = $this->paymentMethod();
        $this->post(route('campaigns.step.store', ['step' => 3]), [
            'campaign_id' => $campaign->id,
            'package' => 'pro',
            'start_at' => now()->addDays(2)->format('Y-m-d'),
            'end_at' => now()->addDays(8)->format('Y-m-d'),
            'payment_method_id' => $method->id,
            'intent' => 'next',
        ])
            ->assertRedirect(route('campaigns.create', ['step' => 4, 'campaign' => $campaign->id]))
            ->assertSessionHasNoErrors();

        $fresh = $campaign->fresh();
        $this->assertSame('pro', $fresh->package);
        $this->assertSame(['schoolfinder'], $fresh->channels);
        $this->assertNotNull($fresh->paid_at);
        $this->assertSame('5000.00', (string) $fresh->paid_amount);
        $this->assertDatabaseHas('invoices', ['id' => $fresh->invoice_id, 'status' => 'paid']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'campaign.paid', 'module' => 'M07']);

        $this->get(route('campaigns.create', ['step' => 4, 'campaign' => $campaign->id]))
            ->assertOk()
            ->assertSee(__('messages.campaigns.review.title'))
            ->assertSee(__('messages.campaigns.review.publish'));

        // الخطوة 4 — المراجعة والنشر
        $this->post(route('campaigns.step.store', ['step' => 4]), [
            'campaign_id' => $campaign->id,
            'commit' => 'launch',
        ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertSame('active', $campaign->fresh()->status);
        $this->assertNotNull($campaign->fresh()->launched_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'campaign.launched', 'module' => 'M07']);
    }

    public function test_save_as_draft_needs_only_the_name_and_returns_to_the_list(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->post(route('campaigns.step.store', ['step' => 1]), ['name' => 'مسودة سريعة', 'intent' => 'draft'])
            ->assertRedirect(route('campaigns.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('sf_toast');

        $campaign = AdsCampaign::where('name', 'مسودة سريعة')->firstOrFail();
        $this->assertSame('draft', $campaign->status);

        // «حفظ كمسودة» في المراجعة لا يُطلق.
        $this->actingAs($user)
            ->post(route('campaigns.step.store', ['step' => 4]), ['campaign_id' => $campaign->id, 'commit' => 'save'])
            ->assertRedirect();
        $this->assertSame('draft', $campaign->fresh()->status);
    }

    public function test_wizard_step1_requires_the_targeting_fields(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('campaigns.step.store', ['step' => 1]), [
                'name' => 'x',
                'outcome' => 'invalid',
                'governorate' => 'الرياض',
                'intent' => 'next',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['name', 'outcome', 'branch_id', 'academic_year_id', 'area', 'stages', 'step_form']);
    }

    public function test_area_is_optional_for_a_governorate_without_areas(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('campaigns.step.store', ['step' => 1]), $this->targeting([
                'governorate' => 'الطائف', 'area' => null, 'neighborhoods' => [],
            ]))
            ->assertSessionHasNoErrors();
    }

    public function test_wizard_step2_requires_creative_content(): void
    {
        $campaign = $this->draftCampaign();

        $this->actingAs($this->superAdmin())
            ->post(route('campaigns.step.store', ['step' => 2]), [
                'campaign_id' => $campaign->id,
                'headline' => '',
                'body' => '',
                'cta' => 'nope',
                'intent' => 'next',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['headline', 'body', 'cta', 'step_form']);
    }

    public function test_wizard_step3_requires_package_and_valid_dates(): void
    {
        $campaign = $this->draftCampaign();

        $this->actingAs($this->superAdmin())
            ->post(route('campaigns.step.store', ['step' => 3]), [
                'campaign_id' => $campaign->id,
                'package' => 'gold',
                'start_at' => now()->addDays(9)->format('Y-m-d'),
                'end_at' => now()->addDays(2)->format('Y-m-d'),
                'intent' => 'next',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['package', 'end_at', 'payment_method_id', 'step_form']);
    }

    public function test_foreign_branch_and_unknown_geography_are_dropped_in_step1(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('campaigns.step.store', ['step' => 1]), $this->targeting([
                'branch_id' => 999999,
                'neighborhoods' => ['العليا', 'حي مخترع'],
                'stages' => ['secondary', 'kg'],
                'intent' => 'draft',
            ]))
            ->assertSessionHasNoErrors();

        $campaign = AdsCampaign::where('name', 'حملة KG 2026')->firstOrFail();
        $this->assertNull($campaign->branch_id);
        $this->assertSame([], $campaign->target_branches);
        $this->assertSame(['العليا'], $campaign->neighborhoods);
        $this->assertSame(['kg', 'secondary'], $campaign->stages, 'المراحل تُحفظ بترتيبها التصاعدي');
    }

    public function test_publishing_from_review_requires_all_wizard_steps(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('campaigns.step.store', ['step' => 1]), $this->targeting());
        $campaign = AdsCampaign::where('name', 'حملة KG 2026')->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->post(route('campaigns.step.store', ['step' => 4]), ['campaign_id' => $campaign->id, 'commit' => 'launch'])
            ->assertRedirect()
            ->assertSessionHasErrors('step_form');

        $this->assertSame('draft', $campaign->fresh()->status);
    }

    public function test_launch_is_blocked_until_wizard_steps_are_complete(): void
    {
        $user = $this->superAdmin();
        $campaign = $this->draftCampaign([
            'channels' => ['whatsapp'],
        ]);

        $this->actingAs($user)
            ->post(route('campaigns.status', ['campaign' => $campaign, 'action' => 'launch']))
            ->assertRedirect()
            ->assertSessionHasErrors('launch');

        $this->assertSame('draft', $campaign->fresh()->status);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'campaign.launched',
            'subject_id' => $campaign->id,
        ]);
    }

    public function test_campaign_show_serves_settings_and_performance_tabs(): void
    {
        $campaign = $this->completeDraft();

        $this->actingAs($this->superAdmin())
            ->get(route('campaigns.show', ['campaign' => $campaign, 'tab' => 'settings']))
            ->assertOk()
            ->assertSee(__('messages.campaigns.record_tabs.settings'));

        $this->actingAs($this->superAdmin())
            ->get(route('campaigns.show', ['campaign' => $campaign, 'tab' => 'performance']))
            ->assertOk()
            ->assertSee(__('messages.campaigns.perf_leads'))
            ->assertSee(__('messages.campaigns.attribution_title'));
    }

    public function test_settings_can_be_updated_with_audit(): void
    {
        $user = $this->superAdmin();
        $campaign = $this->completeDraft();

        $this->actingAs($user)
            ->patch(route('campaigns.settings.update', $campaign), [
                'name' => 'الحملة الاسم المحدث',
                'objective' => 'enrollment',
                'budget' => 50000,
                'currency' => 'SAR',
                'start_at' => '2026-11-01',
                'end_at' => '2026-11-30',
                'goal_leads' => 90,
                'notes' => 'تحديث من تبويب الإعداد.',
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertSame('الحملة الاسم المحدث', $campaign->fresh()->name);
        $this->assertSame('50000.00', (string) $campaign->fresh()->budget);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'campaign.settings_updated',
            'module' => 'M07',
            'entity_type' => $campaign->getMorphClass(),
            'entity_id' => (string) $campaign->id,
        ]);
    }

    public function test_settings_update_validates_dates_and_currency(): void
    {
        $campaign = $this->completeDraft();

        $this->actingAs($this->superAdmin())
            ->patch(route('campaigns.settings.update', $campaign), [
                'name' => 'اسم صحيح',
                'objective' => 'leads',
                'currency' => 'XXX',
                'start_at' => '2026-12-31',
                'end_at' => '2026-01-01',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['currency', 'end_at', 'settings_form']);
    }

    public function test_lifecycle_state_machine_with_audit(): void
    {
        $user = $this->superAdmin();
        $campaign = $this->completeDraft();

        // إطلاق → نشطة
        $this->actingAs($user)
            ->post(route('campaigns.status', ['campaign' => $campaign, 'action' => 'launch']))
            ->assertRedirect()
            ->assertSessionHas('sf_toast');
        $this->assertSame('active', $campaign->fresh()->status);

        // نشطة → متوقفة
        $this->actingAs($user)
            ->post(route('campaigns.status', ['campaign' => $campaign, 'action' => 'pause']))
            ->assertRedirect()
            ->assertSessionHas('sf_toast');
        $this->assertSame('paused', $campaign->fresh()->status);

        // متوقفة → نشطة
        $this->actingAs($user)
            ->post(route('campaigns.status', ['campaign' => $campaign, 'action' => 'resume']))
            ->assertRedirect()
            ->assertSessionHas('sf_toast');
        $this->assertSame('active', $campaign->fresh()->status);

        // نشطة → منتهية
        $this->actingAs($user)
            ->post(route('campaigns.status', ['campaign' => $campaign, 'action' => 'end']))
            ->assertRedirect()
            ->assertSessionHas('sf_toast');
        $this->assertSame('ended', $campaign->fresh()->status);
        $this->assertNotNull($campaign->fresh()->ended_at);

        // منتهية → أرشيفية
        $this->actingAs($user)
            ->post(route('campaigns.status', ['campaign' => $campaign, 'action' => 'archive']))
            ->assertRedirect()
            ->assertSessionHas('sf_toast');
        $this->assertSame('archived', $campaign->fresh()->status);

        $this->assertDatabaseHas('audit_logs', ['action' => 'campaign.paused', 'module' => 'M07']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'campaign.resumed', 'module' => 'M07']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'campaign.ended', 'module' => 'M07']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'campaign.archived', 'module' => 'M07']);

        // أرشيفية → لا ترجع (حالة نهائية)
        $this->actingAs($user)
            ->post(route('campaigns.status', ['campaign' => $campaign, 'action' => 'resume']))
            ->assertRedirect()
            ->assertSessionHasErrors('status');
    }

    public function test_ending_a_draft_is_rejected(): void
    {
        $campaign = $this->completeDraft();

        $this->actingAs($this->superAdmin())
            ->post(route('campaigns.status', ['campaign' => $campaign, 'action' => 'end']))
            ->assertRedirect()
            ->assertSessionHasErrors('status');

        $this->assertSame('draft', $campaign->fresh()->status);
    }

    public function test_draft_can_be_deleted_with_audit_and_launched_cannot(): void
    {
        $user = $this->superAdmin();
        $draft = $this->draftCampaign();
        $launched = $this->completeDraft();
        $launched->update(['status' => 'active']);

        $this->actingAs($user)
            ->delete(route('campaigns.destroy', $draft))
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertDatabaseMissing('ads_campaigns', ['id' => $draft->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'campaign.deleted', 'module' => 'M07']);

        $this->actingAs($user)
            ->delete(route('campaigns.destroy', $launched))
            ->assertRedirect()
            ->assertSessionHasErrors('status');

        $this->assertDatabaseHas('ads_campaigns', ['id' => $launched->id]);
    }

    public function test_leads_can_be_attributed_manually_with_audit(): void
    {
        $user = $this->superAdmin();
        $campaign = $this->completeDraft();
        $lead = Opportunity::where('organization_id', $user->organization_id)
            ->whereNull('campaign_id')
            ->firstOrFail();

        $this->actingAs($user)
            ->post(route('campaigns.attribute', $campaign), [
                'opportunity_ids' => [$lead->id],
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertSame($campaign->id, $lead->fresh()->campaign_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'campaign.attributed', 'module' => 'M07']);
    }

    public function test_attribution_requires_a_selection(): void
    {
        $campaign = $this->completeDraft();

        $this->actingAs($this->superAdmin())
            ->post(route('campaigns.attribute', $campaign), [
                'opportunity_ids' => [],
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('opportunity_ids');
    }

    public function test_attributed_leads_can_be_unattributed(): void
    {
        $user = $this->superAdmin();
        $campaign = $this->completeDraft();
        $lead = Opportunity::where('organization_id', $user->organization_id)
            ->whereNull('campaign_id')
            ->firstOrFail();

        $lead->update(['campaign_id' => $campaign->id]);

        $this->actingAs($user)
            ->post(route('campaigns.unattribute', $campaign), [
                'opportunity_ids' => [$lead->id],
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertNull($lead->fresh()->campaign_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'campaign.unattributed', 'module' => 'M07']);
    }

    public function test_unattribute_only_targets_campaign_owned_leads(): void
    {
        $user = $this->superAdmin();
        $campaign = $this->completeDraft();
        $foreign = Opportunity::where('organization_id', $user->organization_id)
            ->whereNull('campaign_id')
            ->firstOrFail();

        $this->actingAs($user)
            ->post(route('campaigns.unattribute', $campaign), [
                'opportunity_ids' => [$foreign->id],
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('attribution_form');
    }

    public function test_campaign_performance_shows_attribution_counts(): void
    {
        $user = $this->superAdmin();
        $campaign = $this->completeDraft();
        $lead = Opportunity::where('organization_id', $user->organization_id)
            ->whereNull('campaign_id')
            ->firstOrFail();

        $lead->update(['campaign_id' => $campaign->id]);

        $this->actingAs($user)
            ->get(route('campaigns.show', ['campaign' => $campaign, 'tab' => 'performance']))
            ->assertOk()
            ->assertSee('1')
            ->assertSee($lead->full_name);
    }

    public function test_record_actions_denied_to_user_of_another_organization(): void
    {
        $otherOrg = Organization::create([
            'name' => 'مؤسسة أخرى',
            'slug' => 'other-org-' . str()->random(6),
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

        $lead = Opportunity::firstOrFail();
        $campaign = AdsCampaign::firstOrFail();

        $this->actingAs($otherUser)
            ->get(route('campaigns.show', $campaign))
            ->assertStatus(403);

        $this->actingAs($otherUser)
            ->patch(route('campaigns.settings.update', $campaign), [
                'name' => 'اختراق',
                'objective' => 'leads',
                'currency' => 'SAR',
            ])
            ->assertStatus(403);

        $this->actingAs($otherUser)
            ->post(route('campaigns.status', ['campaign' => $campaign, 'action' => 'end']))
            ->assertStatus(403);

        $this->actingAs($otherUser)
            ->delete(route('campaigns.destroy', $campaign))
            ->assertStatus(403);

        $this->actingAs($otherUser)
            ->post(route('campaigns.attribute', $campaign), ['opportunity_ids' => [$lead->id]])
            ->assertStatus(403);

        $this->actingAs($otherUser)
            ->post(route('campaigns.unattribute', $campaign), ['opportunity_ids' => [$lead->id]])
            ->assertStatus(403);

        $this->actingAs($otherUser)
            ->post(route('campaigns.step.store', ['step' => 2]), [
                'campaign_id' => $campaign->id,
                'headline' => 'اختراق',
                'body' => 'اختراق',
                'cta' => 'book_visit',
            ])
            ->assertStatus(403);
    }
}