<?php

namespace Tests\Feature\M07;

use App\Models\AdsCampaign;
use App\Models\Branch;
use App\Models\PaymentMethod;
use Tests\Feature\Api\ApiTestCase;

/** /api/v1 لشاشات M07: overview · performance · duplicate · versions · targeting · creatives · upgrade. */
class CampaignOpsApiTest extends ApiTestCase
{
    use ConfiguresAdsPayments;

    private function campaign(array $attrs = []): AdsCampaign
    {
        $admin = $this->primaryAdmin();

        return AdsCampaign::create([
            'organization_id' => $admin->organization_id, 'created_by' => $admin->id, 'name' => 'API '.str()->random(4),
            'objective' => 'leads', 'outcome' => 'visit', 'status' => 'active', 'branch_id' => $this->branch()->id,
            'academic_year_id' => $this->year()->id, 'governorate' => 'الرياض', 'area' => 'وسط الرياض', 'stages' => ['kg'],
            'headline' => 'عنوان', 'body' => 'نص', 'cta' => 'book_visit', 'package' => 'starter', 'paid_amount' => 1500,
            'start_at' => now()->toDateString(), 'end_at' => now()->addDays(5)->toDateString(), 'paid_at' => now(),
            ...$attrs,
        ]);
    }

    private function secondBranch(): Branch
    {
        return Branch::where('organization_id', $this->primaryOrg()->id)->orderBy('id')->skip(1)->firstOrFail();
    }

    private function targeting(AdsCampaign $c, array $over = []): array
    {
        return [
            'name' => $c->name, 'outcome' => 'visit', 'branch_id' => $c->branch_id, 'academic_year_id' => $c->academic_year_id,
            'governorate' => 'الرياض', 'area' => 'وسط الرياض', 'stages' => ['kg', 'prep'], ...$over,
        ];
    }

    public function test_overview_lists_display_states_counts_and_results(): void
    {
        $c = $this->campaign(['name' => 'نظرة']);
        $this->freshOpportunity()->update(['campaign_id' => $c->id]);

        $res = $this->getJson('/api/v1/campaigns/overview?state=active&package=starter', $this->admin())->assertOk();
        $row = collect($res->json('data.campaigns'))->firstWhere('id', $c->id);
        $this->assertSame('active', $row['display_state']);
        $this->assertSame(1, $row['results']['leads']);
        $this->assertSame(1, $row['version']);
        $this->assertNull($row['price_per_week']);
        $this->assertArrayHasKey('blocked', $res->json('data.counts'));

        $this->getJson('/api/v1/campaigns/overview?state=gold', $this->admin())->assertStatus(422);
    }

    public function test_performance_and_versions(): void
    {
        $c = $this->campaign();

        $this->getJson("/api/v1/campaigns/{$c->id}/performance", $this->admin())->assertOk()
            ->assertJsonPath('data.performance.funnel.views', null)
            ->assertJsonPath('data.performance.cost.per_lead', null)
            ->assertJsonPath('data.gateway_connected', false)
            ->assertJsonPath('data.upgrade.blocked_reason', __('m07.upgrade.price_pending'));

        $this->putJson("/api/v1/campaigns/{$c->id}/targeting", $this->targeting($c), $this->admin())->assertOk()
            ->assertJsonPath('meta.revised', true)->assertJsonPath('data.version', 2);
        $this->getJson("/api/v1/campaigns/{$c->id}/versions", $this->admin())->assertOk()
            ->assertJsonPath('data.version', 2)->assertJsonPath('data.versions.0.section', 'targeting');

        $this->putJson("/api/v1/campaigns/{$c->id}/targeting", $this->targeting($c, ['stages' => []]), $this->admin())->assertStatus(422);

        $draft = $this->campaign(['status' => 'draft']);
        $this->putJson("/api/v1/campaigns/{$draft->id}/targeting", $this->targeting($draft), $this->admin())->assertStatus(409);
    }

    public function test_duplicate_and_creatives(): void
    {
        $c = $this->campaign(['status' => 'ended']);

        $id = $this->postJson("/api/v1/campaigns/{$c->id}/duplicate", [], $this->admin())->assertCreated()
            ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.copied_from_id', $c->id)->json('data.id');
        $this->assertNull(AdsCampaign::find($id)->package);

        $live = $this->campaign();
        $this->getJson("/api/v1/campaigns/{$live->id}/creatives", $this->admin())->assertOk()->assertJsonPath('data.creatives.0.status', 'live');
        $this->postJson("/api/v1/campaigns/{$live->id}/creatives", ['headline' => 'ب', 'body' => 'نص', 'cta' => 'send_inquiry'], $this->admin())->assertStatus(422);
        $this->postJson("/api/v1/campaigns/{$live->id}/creatives", ['headline' => 'نسخة ب', 'body' => 'نص', 'cta' => 'book_visit'], $this->admin())
            ->assertCreated()->assertJsonPath('data.status', 'in_review')->assertJsonPath('data.label', 'ب')->assertJsonPath('meta.version', 2);
    }

    public function test_upgrade_paths(): void
    {
        $c = $this->campaign();
        $method = PaymentMethod::create(['organization_id' => $this->primaryOrg()->id, 'provider' => 'card', 'label' => 'بطاقة', 'masked' => '•••• 1111', 'is_default' => false]);

        // بلا سعر معتمد: مرفوض بتعارض حالة.
        $this->postJson("/api/v1/campaigns/{$c->id}/upgrade", ['package' => 'pro', 'payment_method_id' => $method->id], $this->admin())->assertStatus(409);

        $this->configureAdsPayments(connected: false);
        $this->postJson("/api/v1/campaigns/{$c->id}/upgrade", ['package' => 'pro', 'payment_method_id' => $method->id], $this->admin())->assertOk()
            ->assertJsonPath('meta.action', 'invoice_issued')->assertJsonPath('data.pending_package', 'pro')->assertJsonPath('data.package', 'starter');
    }

    public function test_scope_and_permissions(): void
    {
        $other = $this->campaign(['branch_id' => $this->secondBranch()->id]);
        $mine = $this->campaign();
        $scoped = $this->tokenFor($this->branchScopedUser([$this->branch()->id], ['m07.screen', 'm07.record']));

        foreach (['performance', 'versions', 'creatives'] as $path) {
            $this->getJson("/api/v1/campaigns/{$other->id}/{$path}", $scoped)->assertNotFound();
        }
        $this->postJson("/api/v1/campaigns/{$other->id}/duplicate", [], $scoped)->assertNotFound();
        $this->getJson("/api/v1/campaigns/{$other->id}", $scoped)->assertNotFound();
        $ids = collect($this->getJson('/api/v1/campaigns/overview', $scoped)->assertOk()->json('data.campaigns'))->pluck('id');
        $this->assertTrue($ids->contains($mine->id));
        $this->assertFalse($ids->contains($other->id));
        $this->assertFalse(collect($this->getJson('/api/v1/campaigns', $scoped)->json('data.campaigns'))->pluck('id')->contains($other->id));

        $reader = $this->tokenFor($this->branchScopedUser([$this->branch()->id, $this->secondBranch()->id], ['m07.screen']));
        $this->getJson("/api/v1/campaigns/{$mine->id}/performance", $reader)->assertOk();
        $this->postJson("/api/v1/campaigns/{$mine->id}/duplicate", [], $reader)->assertForbidden();
        $this->putJson("/api/v1/campaigns/{$mine->id}/targeting", $this->targeting($mine), $reader)->assertForbidden();
    }
}
