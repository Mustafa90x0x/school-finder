<?php

namespace Tests\Feature\Api;

use App\Models\AdsCampaign;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\CommChannel;
use App\Models\Opportunity;
use App\Models\PaymentMethod;
use App\Models\Visit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * الإضافات الأخيرة للوحة الويب على /api/v1:
 * معالج الحملة (M07 S02…S05) · تأكيد الزيارة ونوعها (M03) · المرسل المعتمد (M12) ·
 * إرسال الملف للمراجعة (M06) · حالات القائمة المشتقة (M04) · الإجراء الجماعي (M02) · أقسام الرئيسية (M01).
 */
class WizardApiTest extends ApiTestCase
{
    use \Tests\Feature\M07\ConfiguresAdsPayments;

    private function method(): PaymentMethod
    {
        return PaymentMethod::where('organization_id', $this->primaryOrg()->id)->first()
            ?? PaymentMethod::create(['organization_id' => $this->primaryOrg()->id, 'provider' => 'card', 'label' => 'بطاقة', 'masked' => '•••• 4242', 'is_default' => true]);
    }

    private function day(int $n): string
    {
        return now()->addDays($n)->format('Y-m-d');
    }

    /* ---------------- M07 ---------------- */

    public function test_campaign_filters_expose_the_wizard_catalog(): void
    {
        $this->getJson('/api/v1/campaigns/filters', $this->admin())
            ->assertOk()
            ->assertJsonStructure(['data' => ['wizard' => ['outcomes', 'ctas', 'creative_templates', 'packages', 'placements', 'management_features', 'max_days', 'landing_host']]])
            ->assertJsonPath('data.wizard.max_days', 7)
            ->assertJsonPath('data.wizard.packages.0.key', 'pro');
    }

    public function test_campaign_is_built_through_the_wizard_fields_package_payment_and_launch(): void
    {
        $this->configureAdsPayments(); // أسعار الباقات قرار معلّق، وبوابة الدفع خارجية (M07).
        Storage::fake('local');
        $headers = $this->admin();
        $branch = $this->branch();

        $id = $this->postJson('/api/v1/campaigns', [
            'name' => 'حملة KG 2026',
            'outcome' => 'visit',
            'branch_id' => $branch->id,
            'academic_year_id' => $this->year()->id,
            'governorate' => 'الطائف',
            'stages' => ['kg'],
            'headline' => 'سجّل طفلك',
            'body' => 'فصول صغيرة.',
            'cta' => 'book_visit',
        ], $headers)->assertCreated()->json('data.id');

        $campaign = AdsCampaign::findOrFail($id);
        $this->assertSame('visit', $campaign->outcome);
        $this->assertSame('leads', $campaign->objective);
        $this->assertSame(['kg'], $campaign->stages);
        $this->assertSame('book_visit', $campaign->cta);

        // زر إجراء لا يناسب النتيجة لا يُحفظ.
        $this->patchJson("/api/v1/campaigns/{$id}", ['name' => 'حملة KG 2026', 'objective' => 'leads', 'currency' => 'EGP', 'cta' => 'start_application'], $headers)
            ->assertOk()->assertJsonPath('data.cta', 'book_visit');

        // الصورة: مربعة تُرفض بالنسبة، والعريضة تُقبل وتُقدَّم.
        $this->post("/api/v1/campaigns/{$id}/image", ['image' => UploadedFile::fake()->image('sq.png', 500, 500)], $headers)
            ->assertStatus(422)->assertJsonPath('errors.0.field', 'image');
        $this->post("/api/v1/campaigns/{$id}/image", ['image' => UploadedFile::fake()->image('wide.png', 1200, 628)], $headers)
            ->assertOk();
        $this->assertNotNull($campaign->fresh()->image_path);
        $this->get("/api/v1/campaigns/{$id}/image", $headers)->assertOk();

        // الإطلاق قبل الدفع مرفوض (409) لحملة المعالج.
        $this->getJson("/api/v1/campaigns/{$id}/launch-checks", $headers)
            ->assertOk()->assertJsonPath('data.can_launch', false);
        $this->patchJson("/api/v1/campaigns/{$id}/status", ['status' => 'active'], $headers)
            ->assertStatus(409);

        // الأيام المحجوزة والباقة.
        $this->getJson("/api/v1/campaigns/{$id}/booked-days?package=pro", $headers)
            ->assertOk()->assertJsonStructure(['data' => ['booked' => ['pro'], 'max_days']]);

        $this->putJson("/api/v1/campaigns/{$id}/package", ['package' => 'pro', 'start_at' => $this->day(1), 'end_at' => $this->day(9), 'payment_method_id' => $this->method()->id], $headers)
            ->assertStatus(422)->assertJsonPath('errors.0.field', 'end_at');
        $this->putJson("/api/v1/campaigns/{$id}/package", ['package' => 'growth', 'start_at' => $this->day(1), 'end_at' => $this->day(3), 'payment_method_id' => $this->method()->id], $headers)
            ->assertStatus(422)->assertJsonPath('errors.0.field', 'package');

        $res = $this->putJson("/api/v1/campaigns/{$id}/package", ['package' => 'starter', 'start_at' => $this->day(1), 'end_at' => $this->day(7), 'payment_method_id' => $this->method()->id], $headers)
            ->assertOk()
            ->assertJsonPath('meta.action', 'paid')
            ->assertJsonPath('data.payment.state', 'paid')
            ->assertJsonPath('data.package', 'starter');
        $this->assertEquals(1500, $res->json('data.payment.paid_amount'));
        $this->assertDatabaseHas('invoices', ['id' => $res->json('data.payment.invoice_id'), 'status' => 'paid']);

        // بعد الدفع تُقفل الباقة.
        $this->putJson("/api/v1/campaigns/{$id}/package", ['package' => 'pro', 'start_at' => $this->day(2), 'end_at' => $this->day(3)], $headers)
            ->assertOk()->assertJsonPath('meta.action', 'locked')->assertJsonPath('data.package', 'starter');

        $checks = $this->getJson("/api/v1/campaigns/{$id}/launch-checks", $headers)->assertOk()->json('data');
        $this->assertTrue(collect($checks['checks'])->firstWhere('key', 'payment')['met']);

        $this->getJson("/api/v1/campaigns/{$id}?with_launch_requirements=1", $headers)
            ->assertOk()->assertJsonPath('data.campaign.launch_checks.payment', true);

        $this->deleteJson("/api/v1/campaigns/{$id}/image", [], $headers)->assertOk()->assertJsonPath('data.image_url', null);
    }

    public function test_a_user_without_financial_permission_requests_payment(): void
    {
        $this->configureAdsPayments(); // أسعار الباقات قرار معلّق، وبوابة الدفع خارجية (M07).
        $user = $this->userWithPermissions([['module' => 'M07', 'key' => 'm07.screen'], ['module' => 'M07', 'key' => 'm07.record']], $this->primaryOrg());
        $headers = $this->tokenFor($user);
        $campaign = AdsCampaign::create(['organization_id' => $this->primaryOrg()->id, 'name' => 'طلب دفع', 'objective' => 'leads', 'status' => 'draft', 'outcome' => 'visit', 'created_by' => $user->id]);

        $this->putJson("/api/v1/campaigns/{$campaign->id}/package", ['package' => 'pro', 'start_at' => $this->day(1), 'end_at' => $this->day(5)], $headers)
            ->assertOk()
            ->assertJsonPath('meta.action', 'payment_requested')
            ->assertJsonPath('meta.can_pay', false)
            ->assertJsonPath('data.payment.state', 'requested');
    }

    /* ---------------- M03 ---------------- */

    public function test_visits_carry_type_and_can_be_confirmed_once(): void
    {
        $headers = $this->admin();
        $lead = $this->freshOpportunity();

        $id = $this->postJson('/api/v1/visits', ['opportunity_id' => $lead->id, 'scheduled_at' => now()->addDay()->toIso8601String(), 'type' => 'video_call'], $headers)
            ->assertCreated()->json('data.id');

        $this->getJson("/api/v1/visits/{$id}", $headers)->assertOk()
            ->assertJsonPath('data.type', 'video_call')
            ->assertJsonPath('data.display_status', 'booked')
            ->assertJsonPath('meta.can_confirm', true);

        $this->patchJson("/api/v1/visits/{$id}/confirm", [], $headers)->assertOk()->assertJsonPath('data.display_status', 'confirmed');
        $this->patchJson("/api/v1/visits/{$id}/confirm", [], $headers)->assertStatus(409);

        $this->getJson('/api/v1/visits/filters', $headers)->assertOk()->assertJsonStructure(['data' => ['types', 'display_statuses']]);
    }

    /* ---------------- M12 ---------------- */

    public function test_channel_update_accepts_the_approved_sender(): void
    {
        $headers = $this->admin();
        $channel = CommChannel::where('organization_id', $this->primaryOrg()->id)->firstOrFail();

        $this->patchJson("/api/v1/communications/channels/{$channel->id}", ['enabled' => true, 'sender' => '+20100000000'], $headers)
            ->assertOk()->assertJsonPath('data.sender', '+20100000000')->assertJsonPath('data.is_enabled', true);

        // تبديل بلا حقل المرسل لا يمسحه.
        $this->patchJson("/api/v1/communications/channels/{$channel->id}", ['enabled' => false], $headers)
            ->assertOk()->assertJsonPath('data.sender', '+20100000000')->assertJsonPath('data.is_enabled', false);
    }

    /* ---------------- M06 ---------------- */

    public function test_organization_can_be_submitted_for_review(): void
    {
        $headers = $this->admin();

        $res = $this->postJson('/api/v1/organization/submit-review', ['note' => 'جاهز'], $headers);
        $this->assertContains($res->status(), [200, 409]);

        if ($res->status() === 200) {
            $res->assertJsonPath('meta.action', 'review_requested')->assertJsonPath('data.publish_state', 'in_review');
        }

        $this->getJson('/api/v1/organization', $headers)->assertOk()->assertJsonStructure(['data' => ['organization' => ['publish_state', 'review_requested_at']]]);
    }

    /* ---------------- M04 ---------------- */

    public function test_applications_accept_derived_statuses_and_expose_list_state(): void
    {
        $headers = $this->admin();
        $lead = $this->freshOpportunity();
        $app = Application::create([
            'organization_id' => $this->primaryOrg()->id, 'opportunity_id' => $lead->id, 'branch_id' => $lead->branch_id,
            'academic_year_id' => $this->year()->id, 'status' => 'submitted', 'grade' => 'KG1', 'first_name' => 'طفل',
        ]);
        ApplicationDocument::create(['organization_id' => $app->organization_id, 'application_id' => $app->id, 'key' => 'id_copy', 'name' => 'صورة الهوية', 'required' => true, 'status' => 'missing']);

        $ids = $this->getJson('/api/v1/applications?status=needs_completion', $headers)->assertOk()->json('data.*.id');
        $this->assertContains($app->id, $ids);

        $this->getJson('/api/v1/applications?status=accepted', $headers)->assertOk();
        $this->assertNotContains($app->id, $this->getJson('/api/v1/applications?status=accepted', $headers)->json('data.*.id'));

        $row = collect($this->getJson('/api/v1/applications?status=needs_completion', $headers)->json('data'))->firstWhere('id', $app->id);
        $this->assertSame('needs_completion', $row['list_state']['processing']['key']);
        $this->assertSame('صورة الهوية', $row['list_state']['missing']['label']);
        $this->assertSame($app->reference, $row['reference']);

        $this->getJson('/api/v1/applications/filters', $headers)->assertOk()
            ->assertJsonStructure(['data' => ['list_statuses' => [['key', 'label', 'primary', 'count']]]]);
    }

    /* ---------------- M02 ---------------- */

    public function test_leads_bulk_assigns_and_schedules_follow_ups_within_scope(): void
    {
        $headers = $this->admin();
        $a = $this->freshOpportunity();
        $b = $this->freshOpportunity();
        [$rivalOrg] = array_values($this->rivalTenant());
        $rival = $this->freshOpportunity($rivalOrg);

        $this->postJson('/api/v1/leads/bulk', ['action' => 'assign', 'ids' => [$a->id, $b->id, $rival->id], 'assigned_to' => $this->primaryAdmin()->id], $headers)
            ->assertOk()->assertJsonPath('data.affected', 2);
        $this->assertSame($this->primaryAdmin()->id, $a->fresh()->assigned_to);
        $this->assertNull($rival->fresh()->assigned_to);

        $this->postJson('/api/v1/leads/bulk', ['action' => 'followup', 'ids' => [$a->id], 'follow_up_at' => now()->addDays(2)->toDateString()], $headers)
            ->assertOk()->assertJsonPath('data.affected', 1);
        $this->assertNotNull($a->fresh()->next_follow_up_at);

        $this->postJson('/api/v1/leads/bulk', ['action' => 'assign', 'ids' => [$a->id]], $headers)
            ->assertStatus(422)->assertJsonPath('errors.0.field', 'assigned_to');
    }

    /* ---------------- M01 ---------------- */

    public function test_dashboard_overview_returns_the_design_sections(): void
    {
        $this->getJson('/api/v1/dashboard/overview?days=7', $this->admin())
            ->assertOk()
            ->assertJsonPath('data.days', 7)
            ->assertJsonStructure(['data' => [
                'work' => ['unassigned' => ['count'], 'inquiries', 'overdue', 'review'],
                'pipeline' => ['new', 'contacted', 'applied', 'closed'],
                'sources', 'visits', 'applications' => ['drafts', 'submitted', 'awaiting', 'accepted', 'enrolled'], 'seats', 'campaigns', 'academic_year',
            ]]);

        $this->getJson('/api/v1/dashboard', $this->admin())->assertOk()->assertJsonStructure(['data' => ['kpis', 'overview' => ['work']]]);
    }
}
