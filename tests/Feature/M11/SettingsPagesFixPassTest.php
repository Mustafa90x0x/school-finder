<?php

namespace Tests\Feature\M11;

use App\Models\DataImport;
use App\Models\OrganizationSetting;
use Tests\Feature\Api\ApiTestCase;

/** M11 — جولة المطابقة (ص 62–75): الحالة الفارغة لا تُعرض فوق البيانات، أسباب التعطيل ظاهرة، قيم عربية. */
class SettingsPagesFixPassTest extends ApiTestCase
{
    public function test_unadopted_rule_pages_show_rows_without_a_separate_empty_card(): void
    {
        $this->actingAs($this->primaryAdmin());
        OrganizationSetting::where('organization_id', $this->primaryOrg()->id)->delete();

        foreach (['admissions', 'visits', 'enrollment', 'attribution'] as $page) {
            $this->get(route('settings.index', ['tab' => $page]))
                ->assertOk()
                ->assertDontSee('id="m11-empty-title"', false)
                ->assertDontSee(__('m11.empty.'.$page)[0])
                ->assertSee(__('m11.rows.'.$page.'.card'));
        }
    }

    public function test_import_empty_state_sits_inside_the_import_card(): void
    {
        $this->actingAs($this->primaryAdmin());
        DataImport::where('organization_id', $this->primaryOrg()->id)->delete();

        $this->get(route('settings.index', ['tab' => 'import']))
            ->assertOk()
            ->assertSee('data-import-empty', false)
            ->assertSee(__('m11.empty.import')[0])
            ->assertDontSee('id="m11-empty-title"', false)
            ->assertSee(__('m11.import.choose'));
    }

    public function test_withdrawal_row_is_locked_with_a_visible_reason(): void
    {
        $this->actingAs($this->primaryAdmin())
            ->get(route('settings.index', ['tab' => 'enrollment']))
            ->assertOk()
            ->assertSee('id="m11-row-enrollment-withdrawal-why"', false)
            ->assertSee(__('m11.locked.withdrawal_fixed'));
    }

    public function test_locked_rows_show_their_reason_as_text(): void
    {
        $this->actingAs($this->primaryAdmin())
            ->get(route('settings.index', ['tab' => 'leads']))
            ->assertOk()
            ->assertSee(__('m11.locked.stages_fixed'))
            ->assertSee(__('m11.locked.sources_fixed'));
    }

    public function test_org_timezone_and_locale_are_shown_in_arabic(): void
    {
        $this->actingAs($this->primaryAdmin());
        OrganizationSetting::where('organization_id', $this->primaryOrg()->id)->whereIn('key', ['org_timezone', 'org_locale'])->delete();

        $response = $this->get(route('settings.index', ['tab' => 'org']))->assertOk();
        $html = $response->getContent();
        $summaryStart = strpos($html, 'id="m11-row-org-timezone"');
        $summary = substr($html, $summaryStart, 1200);

        $this->assertStringContainsString(__('m11.tz_names.Asia/Riyadh'), $summary);
        $this->assertStringNotContainsString('Asia/Riyadh (GMT', $summary);
        $response->assertSee(__('m11.locale_names.en'));
    }

    public function test_integrations_helper_has_no_raw_api_path_and_unlinked_chip_is_gray(): void
    {
        $this->actingAs($this->primaryAdmin())
            ->get(route('settings.index', ['tab' => 'integrations']))
            ->assertOk()
            ->assertDontSee('/api/v1/auth')
            ->assertDontSee('badge-amber', false);
    }

    public function test_attribution_cohort_row_has_helper_and_links(): void
    {
        $this->actingAs($this->primaryAdmin())
            ->get(route('settings.index', ['tab' => 'attribution']))
            ->assertOk()
            ->assertSee(__('m11.rows.attribution.cohort_note'))
            ->assertSee('class="m11-link"', false)
            ->assertSee('m11-note', false);
    }
}
