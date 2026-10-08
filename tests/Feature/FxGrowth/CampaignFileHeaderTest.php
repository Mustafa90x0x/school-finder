<?php

namespace Tests\Feature\FxGrowth;

use App\Models\AdsCampaign;
use Tests\Feature\Api\ApiTestCase;

/** ص 43/44: سبب تعطيل «ترقية الباقة» ظاهر، مسار التنقل «الإعداد»، والمسار المقصود باسم الموديول لا برمزه. */
class CampaignFileHeaderTest extends ApiTestCase
{
    private function campaign(): AdsCampaign
    {
        $admin = $this->primaryAdmin();

        return AdsCampaign::create([
            'organization_id' => $admin->organization_id, 'created_by' => $admin->id,
            'name' => 'حملة رأس الملف', 'objective' => 'leads', 'outcome' => 'visit', 'status' => 'active',
            'branch_id' => $this->branch()->id, 'target_branches' => [$this->branch()->id], 'academic_year_id' => $this->year()->id,
            'governorate' => 'الرياض', 'area' => 'وسط الرياض', 'stages' => ['kg'], 'curricula' => [],
            'headline' => 'سجّل طفلك', 'body' => 'فصول صغيرة.', 'cta' => 'book_visit', 'channels' => ['schoolfinder'],
            'package' => 'starter', 'start_at' => now()->subDay()->toDateString(), 'end_at' => now()->addDays(4)->toDateString(),
            'paid_at' => now()->subDays(2), 'launched_at' => now()->subDay(),
        ]);
    }

    public function test_disabled_upgrade_shows_its_reason_visibly_and_setup_crumb_and_module_name(): void
    {
        $campaign = $this->campaign();

        $res = $this->actingAs($this->primaryAdmin())->get(route('campaigns.show', ['campaign' => $campaign, 'tab' => 'settings']))->assertOk();

        $res->assertSee('<p id="m07-upgrade-why"', false)
            ->assertSee(__('m07.show.upgrade_disabled', ['reason' => __('m07.upgrade.price_pending')]))
            ->assertSee(__('m07.show.crumb_settings'))
            ->assertSee(__('m07.show.dest_path_on', ['module' => __('messages.module.M03')]))
            ->assertDontSee(__('m07.show.dest_path_on', ['module' => 'M03']));
    }
}
