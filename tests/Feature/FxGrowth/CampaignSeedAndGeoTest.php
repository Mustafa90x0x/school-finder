<?php

namespace Tests\Feature\FxGrowth;

use App\Models\AdsCampaign;
use App\Models\Branch;
use App\Models\Capacity;
use App\Models\Organization;
use App\Models\OrganizationProgram;
use App\Services\CampaignService;
use Tests\Feature\Api\ApiTestCase;

/**
 * ص 31 · 38 · 39: اتساق بيانات العرض مع قواعد المعالج، دلالة «نسخ إلى مسودة»،
 * وجغرافيا الاستهداف من دولة المؤسسة وفروعها (لا مدن من دولة أخرى).
 */
class CampaignSeedAndGeoTest extends ApiTestCase
{
    /* ---------------- ص 38: الحملات المزروعة تتبع قواعد المعالج ---------------- */

    public function test_seeded_non_draft_campaigns_have_package_dates_targeting_and_no_faked_payment(): void
    {
        $orgId = $this->primaryOrg()->id;
        $nonDraft = AdsCampaign::where('organization_id', $orgId)->where('status', '!=', 'draft')->get();
        $this->assertNotEmpty($nonDraft);

        $service = app(CampaignService::class);
        foreach ($nonDraft as $c) {
            $this->assertNotNull($c->package, $c->name);
            $this->assertNotEmpty(CampaignService::packages()[$c->package]['placements'] ?? [], $c->name);
            $this->assertNotNull($c->start_at, $c->name);
            $this->assertNotNull($c->end_at, $c->name);
            $this->assertLessThanOrEqual(config('schoolfinder.campaigns.max_days'), $c->start_at->diffInDays($c->end_at) + 1, $c->name);
            // لا دفع مُدّعى: الأسعار قرار معلّق → «طُلب الدفع» بلا مبلغ ولا فاتورة.
            $this->assertNull($c->paid_at, $c->name);
            $this->assertNull($c->invoice_id, $c->name);
            $this->assertNotNull($c->payment_requested_at, $c->name);
            $this->assertSame([], $service->wizardMissing($c), $c->name);
        }
    }

    public function test_campaign_list_shows_no_launched_campaign_without_a_package(): void
    {
        $res = $this->actingAs($this->primaryAdmin())->get(route('campaigns.index'))->assertOk();
        $rows = AdsCampaign::where('organization_id', $this->primaryOrg()->id)->where('status', '!=', 'draft')->get();
        foreach ($rows as $c) {
            $res->assertSee(__('messages.campaigns.packages.'.$c->package.'.name'));
        }
    }

    /* ---------------- ص 38: «نسخ إلى مسودة» لا يحمل الباقة ---------------- */

    public function test_duplicate_is_a_new_draft_without_package_that_continues_setup(): void
    {
        $source = AdsCampaign::where('organization_id', $this->primaryOrg()->id)->where('status', 'ended')->firstOrFail();
        $this->assertNotNull($source->package);

        $this->actingAs($this->primaryAdmin())->post(route('campaigns.duplicate', $source))->assertRedirect();
        $copy = AdsCampaign::where('copied_from_id', $source->id)->firstOrFail();

        // لا تُجدد حملة ولا تُزاد باقة تلقائيًا: النسخة تختار باقتها وفترتها ودفعها من جديد.
        $this->assertSame('draft', $copy->status);
        $this->assertNull($copy->package);
        $this->assertNull($copy->start_at);
        $this->assertNull($copy->payment_requested_at);
        $this->assertSame($source->governorate, $copy->governorate);
        $this->assertSame($source->stages, $copy->stages);
        $this->assertArrayHasKey('package', app(CampaignService::class)->wizardMissing($copy));
    }

    /* ---------------- ص 31: فروع البرنامج تطابق فروع المقاعد ---------------- */

    public function test_seeded_secondary_program_lists_every_branch_with_secondary_capacity(): void
    {
        $orgId = $this->primaryOrg()->id;
        $program = OrganizationProgram::where('organization_id', $orgId)->where('stage', 'secondary')->where('admission_status', 'open')->firstOrFail();
        $capacityBranches = Capacity::where('organization_id', $orgId)->where('grade', 'like', '%الثانوي%')
            ->distinct()->pluck('branch_id')->map(fn ($id) => (int) $id)->sort()->values()->all();

        $listed = collect($program->branch_ids)->map(fn ($id) => (int) $id)->sort()->values()->all();
        $this->assertSame($capacityBranches, array_values(array_intersect($listed, $capacityBranches)));
    }

    /* ---------------- ص 39: جغرافيا الاستهداف ---------------- */

    public function test_geography_follows_org_country_and_lists_branch_city_first(): void
    {
        $org = $this->primaryOrg(); // Asia/Riyadh، فروعها في الرياض
        $geo = CampaignService::geography($org);

        $this->assertSame('الرياض', array_key_first($geo));
        $this->assertArrayNotHasKey('القاهرة', $geo);
        $this->assertArrayNotHasKey('الجيزة', $geo);

        $org->update(['timezone' => 'Africa/Cairo']);
        Branch::where('organization_id', $org->id)->update(['address' => 'القاهرة — مدينة نصر']);
        $eg = CampaignService::geography($org->fresh());
        $this->assertSame('القاهرة', array_key_first($eg));
        $this->assertArrayNotHasKey('الرياض', $eg);
    }

    public function test_country_without_a_configured_list_uses_branch_cities_only(): void
    {
        $org = $this->primaryOrg();
        $org->update(['timezone' => 'UTC']);
        Branch::where('organization_id', $org->id)->orderBy('id')->first()->update(['address' => 'دبي — البرشاء — شارع 1']);

        $geo = CampaignService::geography($org->fresh());
        $this->assertArrayHasKey('دبي', $geo);
        $this->assertArrayNotHasKey('القاهرة', $geo);
        $this->assertArrayNotHasKey('الرياض', array_slice($geo, 0, 1, true));
    }

    public function test_wizard_offers_and_validates_only_the_org_country_geography(): void
    {
        $admin = $this->primaryAdmin();
        $this->actingAs($admin)->get(route('campaigns.create', ['step' => 1]))->assertOk()
            ->assertSee('<option value="الرياض"', false)
            ->assertDontSee('القاهرة')
            ->assertDontSee('مدينة نصر');

        $base = [
            'name' => 'حملة جغرافيا', 'outcome' => 'visit', 'branch_id' => $this->branch()->id,
            'academic_year_id' => $this->year()->id, 'stages' => ['primary'], 'intent' => 'next',
        ];
        $this->post(route('campaigns.step.store', ['step' => 1]), $base + ['governorate' => 'القاهرة', 'area' => 'مدينة نصر'])
            ->assertSessionHasErrors('governorate');
        $this->post(route('campaigns.step.store', ['step' => 1]), $base + ['governorate' => 'الرياض', 'area' => 'وسط الرياض'])
            ->assertSessionHasNoErrors();

        $this->getJson('/api/v1/campaigns/filters', $this->admin())->assertOk()
            ->assertJsonPath('data.wizard.geography.الرياض.وسط الرياض.0', 'العليا')
            ->assertJsonMissingPath('data.wizard.geography.القاهرة');
    }
}
