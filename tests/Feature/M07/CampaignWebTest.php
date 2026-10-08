<?php

namespace Tests\Feature\M07;

use App\Models\AdsCampaign;
use App\Models\AdsCampaignCreative;
use App\Models\AdsCampaignVersion;
use App\Models\Application;
use App\Models\Branch;
use App\Models\Invoice;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Api\ApiTestCase;

/** M07 — شاشات 38…44: القائمة، المعالج (الدفع بلا بوابة)، ملف الحملة (الأداء والإعداد) وإجراءاته. */
class CampaignWebTest extends ApiTestCase
{
    use ConfiguresAdsPayments;

    private function campaign(array $attrs = []): AdsCampaign
    {
        $admin = $this->primaryAdmin();

        return AdsCampaign::create([
            'organization_id' => $admin->organization_id, 'created_by' => $admin->id,
            'name' => 'حملة اختبار '.str()->random(4), 'objective' => 'leads', 'outcome' => 'visit', 'status' => 'active',
            'branch_id' => $this->branch()->id, 'target_branches' => [$this->branch()->id], 'academic_year_id' => $this->year()->id,
            'governorate' => 'الرياض', 'area' => 'وسط الرياض', 'stages' => ['kg'], 'curricula' => [],
            'headline' => 'سجّل طفلك', 'body' => 'فصول صغيرة.', 'cta' => 'book_visit', 'channels' => ['schoolfinder'],
            'package' => 'starter', 'start_at' => now()->subDay()->toDateString(), 'end_at' => now()->addDays(4)->toDateString(),
            'paid_at' => now()->subDays(2), 'launched_at' => now()->subDay(),
            ...$attrs,
        ]);
    }

    private function method(): PaymentMethod
    {
        $orgId = $this->primaryOrg()->id;

        return PaymentMethod::where('organization_id', $orgId)->first()
            ?? PaymentMethod::create(['organization_id' => $orgId, 'provider' => 'card', 'label' => 'بطاقة', 'masked' => '•••• 4242', 'is_default' => true]);
    }

    private function secondBranch(): Branch
    {
        return Branch::where('organization_id', $this->primaryOrg()->id)->orderBy('id')->skip(1)->firstOrFail();
    }

    private function marketer(): User
    {
        return $this->branchScopedUser([$this->branch()->id], ['m07.screen', 'm07.record']);
    }

    /* ---------------- S01 القائمة ---------------- */

    public function test_list_shows_design_columns_states_and_placeholders(): void
    {
        $active = $this->campaign(['name' => 'أيام التسجيل']);
        $this->campaign(['name' => 'مسودة الإعدادي', 'status' => 'draft', 'package' => null, 'start_at' => null, 'end_at' => null, 'paid_at' => null]);

        $this->actingAs($this->primaryAdmin())->get(route('campaigns.index'))
            ->assertOk()
            ->assertSee(__('m07.list.col.placements'))
            ->assertSee(__('m07.list.col.results'))
            ->assertSee('أيام التسجيل')
            ->assertSee(__('m07.list.not_scheduled'))
            ->assertSee(__('m07.list.results_na'))
            ->assertSee(__('messages.campaigns.package.price_placeholder').' / أسبوع')
            ->assertSee(__('m07.list.why_running'))
            ->assertSee(route('campaigns.duplicate', AdsCampaign::where('status', 'ended')->firstOrFail()), false);

        // ?status= القديم يبقى صالحاً.
        $this->get(route('campaigns.index', ['status' => 'draft']))->assertOk()->assertSee('مسودة الإعدادي')->assertDontSee('أيام التسجيل');
    }

    public function test_blocked_state_is_derived_with_its_reason_and_filterable(): void
    {
        $branch = $this->secondBranch();
        $blocked = $this->campaign(['name' => 'حملة متعذرة', 'branch_id' => $branch->id]);
        $branch->update(['is_active' => false]);

        $this->actingAs($this->primaryAdmin())->get(route('campaigns.index', ['state' => 'blocked']))
            ->assertOk()
            ->assertSee('حملة متعذرة')
            ->assertSee(__('m07.blocked.branch_inactive'))
            ->assertSee(__('m07.states.blocked'));

        $this->get(route('campaigns.index', ['state' => 'active']))->assertDontSee('حملة متعذرة');
        $this->get(route('campaigns.show', $blocked).'?tab=settings')->assertOk()->assertSee(__('m07.blocked.branch_inactive'));
    }

    public function test_filters_package_stage_and_month_and_no_results_state(): void
    {
        $this->campaign(['name' => 'برو كي جي', 'package' => 'pro']);
        $this->campaign(['name' => 'ستارتر ابتدائي', 'package' => 'starter', 'stages' => ['primary']]);

        $this->actingAs($this->primaryAdmin());
        $this->get(route('campaigns.index', ['package' => 'pro']))->assertSee('برو كي جي')->assertDontSee('ستارتر ابتدائي');
        $this->get(route('campaigns.index', ['stage' => 'primary']))->assertSee('ستارتر ابتدائي')->assertDontSee('برو كي جي');
        $this->get(route('campaigns.index', ['month' => now()->format('Y-m')]))->assertSee('برو كي جي');
        $this->get(route('campaigns.index', ['package' => 'growth', 'stage' => 'secondary']))->assertSee(__('m07.list.nores_title'))->assertSee(__('m07.list.clear'));
        // مرشح غير صالح يُهمل ولا يكسر الصفحة.
        $this->get(route('campaigns.index', ['package' => 'gold', 'month' => 'x']))->assertOk()->assertSee('برو كي جي');
    }

    public function test_export_csv_requires_export_permission(): void
    {
        $this->campaign(['name' => 'تصدير هذه']);

        $res = $this->actingAs($this->primaryAdmin())->get(route('campaigns.index', ['format' => 'csv']));
        $res->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('تصدير هذه', $res->getContent());

        $this->actingAs($this->marketer())->get(route('campaigns.index', ['format' => 'csv']))->assertForbidden();
        $this->get(route('campaigns.index'))->assertOk()->assertSee(__('m07.list.export_denied'));
    }

    public function test_branch_scope_hides_and_denies_other_branch_campaigns(): void
    {
        $mine = $this->campaign(['name' => 'حملة فرعي']);
        $other = $this->campaign(['name' => 'حملة فرع آخر', 'branch_id' => $this->secondBranch()->id]);
        $legacy = $this->campaign(['name' => 'حملة بلا فرع', 'branch_id' => null, 'outcome' => null]);

        $this->actingAs($this->marketer());
        $this->get(route('campaigns.index'))->assertSee('حملة فرعي')->assertDontSee('حملة فرع آخر')->assertDontSee('حملة بلا فرع');
        $this->get(route('campaigns.show', $other))->assertForbidden();
        $this->post(route('campaigns.status', ['campaign' => $other, 'action' => 'pause']))->assertForbidden();
        $this->post(route('campaigns.duplicate', $other))->assertForbidden();
        $this->assertSame('active', $other->fresh()->status);
        $this->get(route('campaigns.show', $mine))->assertOk();
        $this->get(route('campaigns.show', $legacy))->assertForbidden();
    }

    public function test_screen_only_user_reads_but_cannot_act(): void
    {
        $campaign = $this->campaign();
        $reader = $this->branchScopedUser([$this->branch()->id], ['m07.screen']);

        $this->actingAs($reader)->get(route('campaigns.index'))->assertOk()->assertSee(__('m07.list.perm_title'));
        $this->get(route('campaigns.show', $campaign))->assertOk()->assertSee(__('m07.show.no_record'));
        $this->post(route('campaigns.status', ['campaign' => $campaign, 'action' => 'pause']))->assertForbidden();
        $this->get(route('campaigns.create', ['step' => 1]))->assertForbidden();
        $this->post(route('campaigns.step.store', ['step' => 1]), ['name' => 'x y', 'intent' => 'draft'])->assertForbidden();
        $this->assertSame('active', $campaign->fresh()->status);
    }

    public function test_wizard_rejects_a_branch_outside_the_user_scope(): void
    {
        $this->actingAs($this->marketer())->post(route('campaigns.step.store', ['step' => 1]), [
            'name' => 'خارج النطاق', 'branch_id' => $this->secondBranch()->id, 'intent' => 'draft',
        ])->assertSessionHasErrors('branch_id');
        $this->assertDatabaseMissing('ads_campaigns', ['name' => 'خارج النطاق']);
    }

    public function test_expired_campaigns_end_automatically_with_audit(): void
    {
        $old = $this->campaign(['start_at' => now()->subDays(9)->toDateString(), 'end_at' => now()->subDays(3)->toDateString()]);

        $this->actingAs($this->primaryAdmin())->get(route('campaigns.index'))->assertOk();
        $this->assertSame('ended', $old->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'campaign.expired', 'entity_id' => $old->id]);
    }

    public function test_duplicate_to_draft_copies_targeting_and_creative_only(): void
    {
        $source = $this->campaign(['status' => 'ended', 'ended_at' => now()]);

        $this->actingAs($this->primaryAdmin())->post(route('campaigns.duplicate', $source))->assertRedirect();

        $copy = AdsCampaign::where('copied_from_id', $source->id)->firstOrFail();
        $this->assertSame('draft', $copy->status);
        $this->assertSame($source->stages, $copy->stages);
        $this->assertSame($source->headline, $copy->headline);
        $this->assertNull($copy->package);
        $this->assertNull($copy->paid_at);
        $this->assertNull($copy->start_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'campaign.duplicated', 'entity_id' => $copy->id]);
    }

    /* ---------------- S04 الدفع بلا بوابة ---------------- */

    public function test_prices_are_pending_by_default_and_block_payment(): void
    {
        $draft = $this->campaign(['status' => 'draft', 'package' => null, 'paid_at' => null, 'start_at' => null, 'end_at' => null, 'launched_at' => null]);

        $this->actingAs($this->primaryAdmin())
            ->get(route('campaigns.create', ['step' => 3, 'campaign' => $draft->id]))
            ->assertOk()
            ->assertSee(__('messages.campaigns.package.price_placeholder').' / أسبوع')
            ->assertSee(__('m07.wizard.max_days_hint'))
            ->assertSee(__('m07.reads.inquiry_cap'))
            ->assertSee(__('m07.payment.issue_next'));

        $this->post(route('campaigns.step.store', ['step' => 3]), [
            'campaign_id' => $draft->id, 'package' => 'pro', 'start_at' => now()->addDay()->toDateString(),
            'end_at' => now()->addDays(3)->toDateString(), 'payment_method_id' => $this->method()->id, 'intent' => 'next',
        ])->assertSessionHasErrors('package');
        $this->assertSame(0, Invoice::where('number', 'like', 'ADS-%')->count());
    }

    public function test_without_a_gateway_the_payer_gets_an_unpaid_invoice_and_launch_waits_for_m10(): void
    {
        $this->configureAdsPayments(connected: false);
        $draft = $this->campaign(['status' => 'draft', 'package' => null, 'paid_at' => null, 'start_at' => null, 'end_at' => null, 'launched_at' => null]);
        $admin = $this->primaryAdmin();
        $this->actingAs($admin);

        $this->post(route('campaigns.step.store', ['step' => 3]), [
            'campaign_id' => $draft->id, 'package' => 'starter', 'start_at' => now()->addDay()->toDateString(),
            'end_at' => now()->addDays(5)->toDateString(), 'payment_method_id' => $this->method()->id, 'intent' => 'next',
        ])->assertRedirect(route('campaigns.create', ['step' => 4, 'campaign' => $draft->id]));

        $fresh = $draft->fresh();
        $this->assertNull($fresh->paid_at, 'لا يُدّعى خصم بلا بوابة');
        $invoice = Invoice::findOrFail($fresh->invoice_id);
        $this->assertSame('pending', $invoice->status);
        $this->assertEquals(1500, (float) $invoice->amount);
        $this->assertDatabaseHas('audit_logs', ['action' => 'campaign.invoice_issued', 'entity_id' => $draft->id]);

        // إعادة الإرسال بالمبلغ نفسه لا تُصدر فاتورة ثانية.
        $this->post(route('campaigns.step.store', ['step' => 3]), [
            'campaign_id' => $draft->id, 'package' => 'starter', 'start_at' => now()->addDay()->toDateString(),
            'end_at' => now()->addDays(5)->toDateString(), 'payment_method_id' => $this->method()->id, 'intent' => 'next',
        ]);
        $this->assertSame($invoice->id, $draft->fresh()->invoice_id);

        $this->get(route('campaigns.create', ['step' => 4, 'campaign' => $draft->id]))->assertOk()
            ->assertSee(__('m07.review.payment_invoice', ['amount' => '1,500 ج.م', 'invoice' => $invoice->number]));
        $this->post(route('campaigns.step.store', ['step' => 4]), ['campaign_id' => $draft->id, 'commit' => 'launch'])->assertSessionHasErrors();
        $this->assertSame('draft', $draft->fresh()->status);

        // تحصيل الفاتورة في M10 يفتح الإطلاق.
        $this->post(route('subscription.invoices.pay', $invoice))->assertRedirect();
        $this->post(route('campaigns.step.store', ['step' => 4]), ['campaign_id' => $draft->id, 'commit' => 'launch'])->assertSessionHasNoErrors();
        $this->assertSame('active', $draft->fresh()->status);
        $this->assertEquals(1500, (float) $draft->fresh()->paid_amount);
    }

    public function test_a_declined_charge_records_nothing(): void
    {
        $this->configureAdsPayments();
        $this->app->instance(\App\Services\Ads\AdsPaymentGateway::class, new FakeAdsGateway(fail: true));
        $draft = $this->campaign(['status' => 'draft', 'package' => null, 'paid_at' => null, 'start_at' => null, 'end_at' => null]);

        $this->actingAs($this->primaryAdmin())->post(route('campaigns.step.store', ['step' => 3]), [
            'campaign_id' => $draft->id, 'package' => 'starter', 'start_at' => now()->addDay()->toDateString(),
            'end_at' => now()->addDays(2)->toDateString(), 'payment_method_id' => $this->method()->id, 'intent' => 'next',
        ])->assertSessionHasErrors('payment_method_id');
        $this->assertNull($draft->fresh()->paid_at);
        $this->assertNull($draft->fresh()->invoice_id);
    }

    public function test_stale_wizard_form_is_a_conflict_and_saves_nothing(): void
    {
        $draft = $this->campaign(['status' => 'draft', 'name' => 'قبل', 'paid_at' => null]);

        $this->actingAs($this->primaryAdmin())->post(route('campaigns.step.store', ['step' => 1]), [
            'campaign_id' => $draft->id, 'name' => 'بعد', 'intent' => 'draft', 'loaded_at' => $draft->updated_at->timestamp - 60,
        ])->assertSessionHasErrors('conflict');
        $this->assertSame('قبل', $draft->fresh()->name);
    }

    /* ---------------- S03 ملف الحملة ---------------- */

    public function test_performance_tab_reads_attributed_records_and_keeps_platform_metrics_unmeasured(): void
    {
        $campaign = $this->campaign(['paid_amount' => 1000]);
        $lead = $this->freshOpportunity();
        $lead->update(['campaign_id' => $campaign->id]);
        $this->freshOpportunity()->update(['campaign_id' => $campaign->id]);
        Application::create([
            'organization_id' => $lead->organization_id, 'opportunity_id' => $lead->id, 'academic_year_id' => $lead->academic_year_id,
            'branch_id' => $lead->branch_id, 'status' => 'submitted',
        ]);

        $perf = app(\App\Services\Ads\CampaignOpsService::class)->performance($campaign->fresh());
        $this->assertSame(2, $perf['funnel']['leads']);
        $this->assertSame(1, $perf['funnel']['submitted']);
        $this->assertNull($perf['funnel']['views']);
        $this->assertEquals(500.0, $perf['cost']['per_lead']);
        $this->assertNull($perf['cost']['per_enrollment'], 'صفر تسجيلات = غير قابلة للحساب');

        $this->actingAs($this->primaryAdmin())->get(route('campaigns.show', $campaign))
            ->assertOk()
            ->assertSee(__('m07.show.funnel_title'))
            ->assertSee(__('m07.show.platform_measure'))
            ->assertSee(__('m07.show.cost_na'))
            ->assertSee('500 ج.م')
            ->assertSee(__('m07.show.attr_model_pending'))
            ->assertSee(route('leads.index', ['tab' => 'all', 'campaign' => $campaign->id]));

        // بلا سعر معتمد ولا مبلغ مدفوع: التكلفة «[تُحتسب من سعر معتمد]».
        $campaign->update(['paid_amount' => null]);
        $this->get(route('campaigns.show', $campaign))->assertSee(__('m07.show.cost_pending'));
    }

    public function test_targeting_revision_after_launch_saves_a_new_version(): void
    {
        $campaign = $this->campaign();
        $this->actingAs($this->primaryAdmin());

        $this->get(route('campaigns.edit', ['campaign' => $campaign, 'section' => 'targeting']))->assertOk()->assertSee(__('m07.edit.save'));

        $payload = [
            'name' => $campaign->name, 'outcome' => 'visit', 'branch_id' => $campaign->branch_id, 'academic_year_id' => $campaign->academic_year_id,
            'governorate' => 'الرياض', 'area' => 'وسط الرياض', 'stages' => ['kg', 'primary'], 'curricula' => [],
        ];
        $this->put(route('campaigns.targeting.update', $campaign), $payload)->assertRedirect(route('campaigns.show', ['campaign' => $campaign, 'tab' => 'settings']));

        $fresh = $campaign->fresh();
        $this->assertSame(2, $fresh->version);
        $this->assertSame(['kg', 'primary'], $fresh->stages);
        $v = AdsCampaignVersion::where('campaign_id', $campaign->id)->firstOrFail();
        $this->assertSame(1, $v->version);
        $this->assertSame(['kg'], $v->snapshot['stages']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'campaign.revised', 'entity_id' => $campaign->id]);

        // لا تغيير = لا إصدار.
        $this->put(route('campaigns.targeting.update', $campaign), $payload)->assertRedirect();
        $this->assertSame(2, $campaign->fresh()->version);

        // التحقق: المرحلة مطلوبة.
        $this->put(route('campaigns.targeting.update', $campaign), ['stages' => []] + $payload)->assertSessionHasErrors('stages');

        // الحملة المنتهية لا تُعدَّل من هنا.
        $campaign->update(['status' => 'ended']);
        $this->get(route('campaigns.edit', ['campaign' => $campaign, 'section' => 'targeting']))->assertRedirect();
        $this->put(route('campaigns.targeting.update', $campaign), ['stages' => ['kg']] + $payload)->assertSessionHasErrors();
        $this->assertSame(['kg', 'primary'], $campaign->fresh()->stages);
    }

    public function test_adding_a_creative_keeps_it_in_review_and_bumps_the_version(): void
    {
        Storage::fake('local');
        $campaign = $this->campaign();
        $this->actingAs($this->primaryAdmin());

        $this->get(route('campaigns.edit', ['campaign' => $campaign, 'section' => 'creative']))->assertOk()->assertSee(__('m07.edit.add'));

        $this->post(route('campaigns.creatives.store', $campaign), ['headline' => 'نسخة ثانية', 'body' => 'نص', 'cta' => 'start_application'])
            ->assertSessionHasErrors('cta');

        $this->post(route('campaigns.creatives.store', $campaign), ['headline' => 'نسخة ثانية', 'body' => 'نص', 'cta' => 'book_visit', 'image' => UploadedFile::fake()->image('sq.png', 400, 400)])
            ->assertSessionHasErrors('image');

        $this->post(route('campaigns.creatives.store', $campaign), [
            'headline' => 'نسخة ثانية', 'body' => 'نص', 'cta' => 'book_visit', 'image' => UploadedFile::fake()->image('w.png', 1200, 628),
        ])->assertRedirect();

        $rows = AdsCampaignCreative::where('campaign_id', $campaign->id)->orderBy('id')->get();
        $this->assertSame(['live', 'in_review'], $rows->pluck('status')->all());
        $this->assertSame(['أ', 'ب'], $rows->pluck('label')->all());
        $this->assertSame(2, $campaign->fresh()->version);
        $this->assertSame('سجّل طفلك', $campaign->fresh()->headline, 'النسخة المعروضة لا تتغير قبل المراجعة');

        $this->get(route('campaigns.show', ['campaign' => $campaign, 'tab' => 'settings']))->assertOk()
            ->assertSee(__('m07.show.creative_states.in_review'))->assertSee('نسخة ثانية');
        $this->get(route('campaigns.creatives.image', ['campaign' => $campaign, 'creative' => $rows[1]->id]))->assertOk();
    }

    public function test_upgrade_is_disabled_with_a_reason_while_prices_are_pending(): void
    {
        $campaign = $this->campaign();

        $this->actingAs($this->primaryAdmin())->get(route('campaigns.show', $campaign))->assertOk()->assertSee(__('m07.upgrade.price_pending'));
        $this->post(route('campaigns.upgrade', $campaign), ['package' => 'pro', 'payment_method_id' => $this->method()->id])->assertSessionHasErrors();
        $this->assertSame('starter', $campaign->fresh()->package);
    }

    public function test_upgrade_through_a_connected_gateway_applies_immediately(): void
    {
        $gateway = $this->configureAdsPayments();
        $campaign = $this->campaign(['paid_amount' => 1500]);

        $this->actingAs($this->primaryAdmin())->post(route('campaigns.upgrade', $campaign), ['package' => 'pro', 'payment_method_id' => $this->method()->id])
            ->assertRedirect()->assertSessionHasNoErrors();

        $fresh = $campaign->fresh();
        $this->assertSame('pro', $fresh->package);
        $this->assertEquals(5000, (float) $fresh->paid_amount);
        $this->assertSame(2, $fresh->version);
        $this->assertNotNull($fresh->package_changed_at);
        $this->assertEquals(3500, $gateway->charges[0]['amount']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'campaign.package_upgraded', 'entity_id' => $campaign->id]);

        // لا ترقية إلى باقة أدنى أو مساوية.
        $this->post(route('campaigns.upgrade', $campaign), ['package' => 'starter', 'payment_method_id' => $this->method()->id])->assertSessionHasErrors();
    }

    public function test_upgrade_without_gateway_waits_for_the_invoice(): void
    {
        $this->configureAdsPayments(connected: false);
        $campaign = $this->campaign(['paid_amount' => 1500]);
        $this->actingAs($this->primaryAdmin());

        $this->post(route('campaigns.upgrade', $campaign), ['package' => 'pro', 'payment_method_id' => $this->method()->id])->assertRedirect();
        $fresh = $campaign->fresh();
        $this->assertSame('starter', $fresh->package);
        $this->assertSame('pro', $fresh->pending_package);
        $invoice = Invoice::findOrFail($fresh->pending_invoice_id);
        $this->assertSame('pending', $invoice->status);

        $this->get(route('campaigns.show', $campaign))->assertSee($invoice->number);

        $this->post(route('subscription.invoices.pay', $invoice));
        $this->get(route('campaigns.show', $campaign))->assertOk();
        $this->assertSame('pro', $campaign->fresh()->package);
        $this->assertNull($campaign->fresh()->pending_package);
    }
}
