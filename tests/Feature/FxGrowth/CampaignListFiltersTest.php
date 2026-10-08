<?php

namespace Tests\Feature\FxGrowth;

use Tests\Feature\Api\ApiTestCase;

/** ص 38: مرشحات قائمة الحملات شرائح «التسمية: القيمة» تُظهر القيمة الحالية، وتبقى روابط GET تحفظ بقية المرشحات. */
class CampaignListFiltersTest extends ApiTestCase
{
    public function test_filter_pills_show_label_and_current_value(): void
    {
        $month = now()->format('Y-m');
        $res = $this->actingAs($this->primaryAdmin())->get(route('campaigns.index', ['month' => $month, 'state' => 'active']))->assertOk();

        $res->assertSee('sf-filter-pill', false)
            ->assertDontSee('<select id="m07-f-month"', false)
            ->assertSeeInOrder([__('m07.list.f_package').':', __('messages.leads.list.all')])
            ->assertSeeInOrder([__('m07.list.f_period').':', now()->translatedFormat('F Y')])
            // اختيار باقة يحفظ الحالة والفترة الحاليتين
            ->assertSee(e(route('campaigns.index', ['state' => 'active', 'month' => $month, 'package' => 'pro'])), false);
    }
}
