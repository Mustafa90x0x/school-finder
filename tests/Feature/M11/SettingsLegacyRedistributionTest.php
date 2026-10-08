<?php

namespace Tests\Feature\M11;

use App\Models\DataRequest;
use App\Models\OrganizationSetting;
use App\Services\SettingsPageService;
use Tests\Feature\Api\ApiTestCase;

/**
 * fx3-settings — المفاتيح القديمة (s01…s11) تُعرض في صف التصميم الذي تنتمي إليه دلاليًا،
 * و«قيم أخرى» قسم ثانوي مطويّ لما لا موطن له فقط؛ صف «تعريف الفوج» المعلّق لا يحرر cohort_basis.
 */
class SettingsLegacyRedistributionTest extends ApiTestCase
{
    private function store(string $key, mixed $value, string $group): void
    {
        OrganizationSetting::updateOrCreate(
            ['organization_id' => $this->primaryOrg()->id, 'key' => $key],
            ['group' => $group, 'value' => $value, 'is_default' => false]
        );
    }

    public function test_every_legacy_key_has_exactly_one_home(): void
    {
        $pages = app(SettingsPageService::class);
        $homes = [];
        foreach ($pages->rows() as $page => $rows) {
            foreach ($rows as $row) {
                foreach (array_merge($pages->rowEditFields($row), $row['readonly'] ?? []) as $key) {
                    $homes[$key][] = $page;
                }
            }
        }
        foreach ($pages->otherFields() as $page => $keys) {
            foreach ($keys as $key) {
                $homes[$key][] = $page.':others';
            }
        }

        $previouslyOthers = ['date_format', 'admin_contact_phone', 'working_hours', 'work_days', 'review_moderation_required', 'publish_auto_default', 'listing_claimed_badge',
            'lead_hold_max_hours', 'reminder_hours', 'cancel_hours', 'visit_request_days', 'idle_days_merge', 'support_window', 'visit_followup_hours', 'closed_dates',
            'late_payment_grace_days', 'cohort_basis', 'report_default_range', 'report_timezone', 'digest_weekly', 'alert_on_limit',
            'retain_conversations_months', 'retain_activities_months', 'retain_visits_months', 'retain_inquiries_months', 'password_min_length', 'password_expiry_days', 'login_alerts'];
        foreach ($previouslyOthers as $key) {
            $this->assertCount(1, $homes[$key] ?? [], "$key must have exactly one home");
        }

        // ما بقي في «قيم أخرى» محصور في ما لا موطن له.
        $this->assertSame(['org', 'attribution'], array_keys(array_filter($pages->otherFields())));
        $this->assertSame(['visits'], $homes['visit_request_days']);
        $this->assertSame(['data'], $homes['retain_conversations_months']);
        $this->assertSame(['enrollment'], $homes['late_payment_grace_days']);
    }

    public function test_retention_values_render_inside_retention_card_and_save_via_page_patch(): void
    {
        $this->actingAs($this->primaryAdmin());
        $this->store('retain_conversations_months', 30, 's10');

        $html = $this->get(route('settings.index', ['tab' => 'data']))->assertOk()->getContent();
        $row = substr($html, strpos($html, 'id="m11-row-data-records_retention"'), 1500);
        $this->assertStringContainsString('المحادثات 30 شهرًا', $row);
        $this->assertStringNotContainsString(__('m11.other_values'), $html);

        $this->patch(route('settings.pages.update', 'data'), ['retain_visits_months' => 18, 'loaded_at' => now()->timestamp])->assertSessionHasNoErrors();
        $saved = OrganizationSetting::where('organization_id', $this->primaryOrg()->id)->where('key', 'retain_visits_months')->first();
        $this->assertSame(18, $saved->value);
        $this->assertSame('s10', $saved->group); // المجموعة القديمة لا تتغير
    }

    public function test_extras_are_appended_to_their_row_and_edited_in_its_dialog(): void
    {
        $this->actingAs($this->primaryAdmin());
        $this->store('visit_request_days', 3, 's03');

        $html = $this->get(route('settings.index', ['tab' => 'visits']))->assertOk()->getContent();
        $row = substr($html, strpos($html, 'id="m11-row-visits-advance"'), 4000);
        $this->assertStringContainsString(__('m11.extra.visit_request_days', ['v' => 3]), $row);
        $this->assertStringContainsString('name="visit_request_days"', $row);
        // صف [قرار معلق] يبقى معلّقًا: الملحق لا يجعله «معتمدًا».
        $this->assertStringContainsString(__('m11.rows.visits.advance')[1], $row);

        $this->patch(route('settings.pages.update', 'visits'), ['visit_request_days' => 5])->assertSessionHasNoErrors();
        $this->assertSame(5, OrganizationSetting::where('organization_id', $this->primaryOrg()->id)->where('key', 'visit_request_days')->value('value'));
        // لم يعد مفتاح العملاء القديم مقبولًا على صفحة العملاء.
        $this->patch(route('settings.pages.update', 'leads'), ['visit_request_days' => 5])->assertSessionHasErrors('settings_form');
    }

    public function test_cohort_basis_is_read_only_under_the_pending_cohort_row(): void
    {
        $this->actingAs($this->primaryAdmin());
        $this->store('cohort_basis', 'grade', 's07');

        $html = $this->get(route('settings.index', ['tab' => 'attribution']))->assertOk()->getContent();
        $row = substr($html, strpos($html, 'id="m11-row-attribution-cohort"'), 3000);
        $this->assertStringContainsString('data-readonly-stored', $row);
        $this->assertStringContainsString(__('messages.settings.options.cohorts.grade'), $row);
        $this->assertStringNotContainsString('name="cohort_basis"', $html);

        $this->patch(route('settings.pages.update', 'attribution'), ['cohort_basis' => 'stage'])->assertSessionHasErrors('settings_form');
        $this->assertSame('grade', OrganizationSetting::where('organization_id', $this->primaryOrg()->id)->where('key', 'cohort_basis')->value('value'));

        // العقد القديم يبقى يعمل.
        $this->patchJson('/api/v1/settings/pages/attribution', ['cohort_basis' => 'stage'], $this->admin())->assertStatus(422);
        $show = $this->getJson('/api/v1/settings/pages/attribution', $this->admin())->assertOk();
        $cohort = collect($show->json('data.rows'))->firstWhere('key', 'cohort');
        $this->assertSame(['cohort_basis'], $cohort['readonly_fields']);
        $this->assertFalse(collect($show->json('data.fields'))->firstWhere('key', 'cohort_basis')['editable']);
    }

    public function test_others_section_is_collapsed_and_secondary(): void
    {
        $this->actingAs($this->primaryAdmin());
        $html = $this->get(route('settings.index', ['tab' => 'attribution']))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<details class="m11-others sf-card"(?![^>]*\bopen\b)[^>]*>/', $html);
        $this->assertStringContainsString(__('m11.other_values_count', ['n' => 4]), $html);
        foreach (['leads', 'visits', 'enrollment', 'data', 'security'] as $page) {
            $this->get(route('settings.index', ['tab' => $page]))->assertOk()->assertDontSee('m11-others', false);
        }
    }

    public function test_date_format_is_localized_with_arabic_options(): void
    {
        $this->actingAs($this->primaryAdmin());
        $this->travelTo(now()->setDate(2026, 10, 7));

        $html = $this->get(route('settings.index', ['tab' => 'org']))->assertOk()->getContent();
        $row = substr($html, strpos($html, 'id="m11-row-org-date_format"'), 800);
        $this->assertStringContainsString('2026-10-07 (سنة-شهر-يوم)', $row);
        $this->assertStringNotContainsString('Y-m-d', strip_tags($row));
        $this->assertStringContainsString('07/10/2026 (يوم/شهر/سنة)', $html); // خيار في الحوار

        $this->patch(route('settings.pages.update', 'org'), ['date_format' => 'd/m/Y'])->assertSessionHasNoErrors();
        $this->assertSame('d/m/Y', OrganizationSetting::where('organization_id', $this->primaryOrg()->id)->where('key', 'date_format')->value('value'));
        $this->patch(route('settings.pages.update', 'org'), ['date_format' => '<script>'])->assertSessionHasErrors('date_format');
        // العقد القديم (نص حر) لم يتغير.
        $this->patchJson('/api/v1/settings/pages/org', ['date_format' => 'Y/m/d'], $this->admin())->assertOk();
    }

    public function test_system_stages_row_lists_design_stages_with_actual_behaviour(): void
    {
        $this->actingAs($this->primaryAdmin());
        $html = $this->get(route('settings.index', ['tab' => 'leads']))->assertOk()->getContent();
        $row = substr($html, strpos($html, 'id="m11-row-leads-system_stages"'), 2500);
        $this->assertStringContainsString('زيارة محجوزة · تمت الزيارة', $row);
        $this->assertStringContainsString('[قرار معلق]', $row);
        $this->assertStringContainsString(__('m11.rows.leads.system_stages_note'), $row);
        // السلوك الفعلي: visit_booked مرحلة يدوية في الإعداد.
        $this->assertTrue(config('schoolfinder.opportunity.crm_stages.visit_booked.manual'));
    }

    public function test_deletion_impact_shows_four_policy_rows_without_a_request(): void
    {
        $this->actingAs($this->primaryAdmin());
        DataRequest::query()->delete();

        $response = $this->get(route('settings.index', ['tab' => 'data']))->assertOk();
        $response->assertSee('data-impact-state="policy"', false);
        foreach (['linked', 'capacity', 'reports', 'audit'] as $k) {
            $response->assertSee(__('m11.data.impact_rows.'.$k));
        }
        $response->assertSee(__('m11.data.impact_policy.linked'))->assertSee(__('m11.data.impact_policy.capacity'));

        $lead = $this->freshOpportunity();
        $this->post(route('settings.data_requests.store'), ['type' => 'deletion', 'lead_reference' => $lead->reference, 'reason' => 'طلب الأسرة'])->assertSessionHasNoErrors();
        $this->get(route('settings.index', ['tab' => 'data']))
            ->assertSee('data-impact-state="request"', false)
            ->assertSee(__('m11.data.capacity_none'))
            ->assertDontSee(__('m11.data.impact_policy.linked'));
    }
}
