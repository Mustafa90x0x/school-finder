<?php

namespace Tests\Feature;

use App\Models\AdsCampaign;
use App\Models\Branch;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** M07 S03…S05 — المحتوى (صورة 1.91:1)، الباقات والجدولة والدفع، شروط الإطلاق. */
class CampaignPackageTest extends TestCase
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

    private function admin(): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
    }

    private function method(): PaymentMethod
    {
        $orgId = $this->admin()->organization_id;

        return PaymentMethod::where('organization_id', $orgId)->first()
            ?? PaymentMethod::create(['organization_id' => $orgId, 'provider' => 'card', 'label' => 'بطاقة', 'masked' => '•••• 4242', 'is_default' => true]);
    }

    /** مسودة مكتملة الخطوتين 1 و2. */
    private function draft(array $overrides = []): AdsCampaign
    {
        $admin = $this->admin();
        $branch = Branch::where('organization_id', $admin->organization_id)->firstOrFail();

        return AdsCampaign::create([
            'organization_id' => $admin->organization_id,
            'name' => 'حملة KG',
            'objective' => 'leads',
            'status' => 'draft',
            'created_by' => $admin->id,
            'outcome' => 'visit',
            'branch_id' => $branch->id,
            'academic_year_id' => \App\Models\AcademicYear::where('organization_id', $admin->organization_id)->value('id'),
            'target_branches' => [$branch->id],
            'governorate' => 'الطائف',
            'stages' => ['kg'],
            'headline' => 'سجّل طفلك',
            'body' => 'فصول صغيرة.',
            'cta' => 'book_visit',
            ...$overrides,
        ]);
    }

    /** مستخدم بصلاحيات M07 فقط — لا إذن مالي. */
    private function marketer(): User
    {
        $admin = $this->admin();
        $role = Role::create(['key' => 'marketer-' . str()->random(5), 'organization_id' => $admin->organization_id, 'name' => 'تسويق', 'is_system' => false]);
        $role->permissions()->sync(Permission::where('key', 'like', 'm07.%')->pluck('id'));
        $user = User::factory()->create(['organization_id' => $admin->organization_id, 'is_active' => true]);
        RoleUser::create(['user_id' => $user->id, 'organization_id' => $admin->organization_id, 'role_id' => $role->id, 'branch_scope' => null]);

        return $user;
    }

    private function day(int $n): string
    {
        return now()->addDays($n)->format('Y-m-d');
    }

    public function test_step_pages_render_the_new_design(): void
    {
        $campaign = $this->draft();
        $this->actingAs($this->admin());

        $this->get(route('campaigns.create', ['step' => 2, 'campaign' => $campaign->id]))
            ->assertOk()
            ->assertSee(__('messages.campaigns.creative.title'))
            ->assertSee('Open Day')
            ->assertSee(__('messages.campaigns.adpreview.placement_title'));

        $this->get(route('campaigns.create', ['step' => 3, 'campaign' => $campaign->id]))
            ->assertOk()
            ->assertSee(__('messages.campaigns.package.schedule_title'))
            ->assertSee(__('messages.campaigns.package.per_week', ['price' => '5,000']))
            ->assertSee(__('messages.campaigns.package.price_placeholder'))
            ->assertSee(__('messages.campaigns.package.pay_next'))
            ->assertSee(__('messages.campaigns.placements.search_priority'));
    }

    public function test_cta_must_match_the_outcome(): void
    {
        $campaign = $this->draft();

        $this->actingAs($this->admin())
            ->post(route('campaigns.step.store', ['step' => 2]), [
                'campaign_id' => $campaign->id, 'headline' => 'x', 'body' => 'y', 'cta' => 'start_application', 'intent' => 'next',
            ])
            ->assertSessionHasErrors('cta');
    }

    public function test_body_is_limited_to_150_characters(): void
    {
        $campaign = $this->draft();

        $this->actingAs($this->admin())
            ->post(route('campaigns.step.store', ['step' => 2]), [
                'campaign_id' => $campaign->id, 'headline' => 'x', 'body' => str_repeat('ب', 151), 'cta' => 'book_visit', 'intent' => 'next',
            ])
            ->assertSessionHasErrors('body');
    }

    public function test_image_upload_requires_the_191_ratio_and_is_served_to_the_org_only(): void
    {
        Storage::fake('local');
        $campaign = $this->draft();
        $this->actingAs($this->admin());

        $this->post(route('campaigns.step.store', ['step' => 2]), [
            'campaign_id' => $campaign->id, 'headline' => 'x', 'body' => 'y', 'cta' => 'book_visit', 'intent' => 'next',
            'image' => UploadedFile::fake()->image('square.png', 600, 600),
        ])->assertSessionHasErrors('image');
        $this->assertNull($campaign->fresh()->image_path);

        $this->post(route('campaigns.step.store', ['step' => 2]), [
            'campaign_id' => $campaign->id, 'headline' => 'x', 'body' => 'y', 'cta' => 'book_visit', 'intent' => 'next',
            'image' => UploadedFile::fake()->image('wide.png', 1200, 628),
        ])->assertSessionHasNoErrors();

        $path = $campaign->fresh()->image_path;
        $this->assertNotNull($path);
        Storage::disk('local')->assertExists($path);

        $this->get(route('campaigns.image', $campaign))->assertOk();
    }

    public function test_payer_pays_and_package_is_locked_after_payment(): void
    {
        $campaign = $this->draft();
        $method = $this->method();
        $this->actingAs($this->admin());

        $this->post(route('campaigns.step.store', ['step' => 3]), [
            'campaign_id' => $campaign->id, 'package' => 'starter',
            'start_at' => $this->day(1), 'end_at' => $this->day(7),
            'payment_method_id' => $method->id, 'intent' => 'next',
        ])->assertSessionHasNoErrors();

        $paid = $campaign->fresh();
        $this->assertSame('1500.00', (string) $paid->paid_amount);
        $this->assertSame($method->id, $paid->payment_method_id);

        // محاولة تغيير الباقة بعد الدفع لا تُغيّر شيئاً.
        $this->post(route('campaigns.step.store', ['step' => 3]), [
            'campaign_id' => $campaign->id, 'package' => 'pro',
            'start_at' => $this->day(2), 'end_at' => $this->day(3), 'intent' => 'next',
        ]);
        $this->assertSame('starter', $campaign->fresh()->package);
        $this->assertSame(1, \App\Models\Invoice::where('id', $paid->invoice_id)->count());

        $this->get(route('campaigns.create', ['step' => 3, 'campaign' => $campaign->id]))
            ->assertOk()
            ->assertSee(__('messages.campaigns.wizard.next'));
    }

    public function test_campaign_longer_than_seven_days_is_rejected(): void
    {
        $campaign = $this->draft();

        $this->actingAs($this->admin())
            ->post(route('campaigns.step.store', ['step' => 3]), [
                'campaign_id' => $campaign->id, 'package' => 'pro',
                'start_at' => $this->day(1), 'end_at' => $this->day(8),
                'payment_method_id' => $this->method()->id, 'intent' => 'next',
            ])
            ->assertSessionHasErrors('end_at');
        $this->assertNull($campaign->fresh()->paid_at);
    }

    public function test_package_without_approved_price_cannot_be_committed(): void
    {
        $campaign = $this->draft();

        $this->actingAs($this->admin())
            ->post(route('campaigns.step.store', ['step' => 3]), [
                'campaign_id' => $campaign->id, 'package' => 'growth',
                'start_at' => $this->day(1), 'end_at' => $this->day(3),
                'payment_method_id' => $this->method()->id, 'intent' => 'next',
            ])
            ->assertSessionHasErrors('package');
    }

    public function test_fully_booked_days_block_the_range(): void
    {
        $admin = $this->admin();
        $capacity = config('schoolfinder.campaigns.packages.pro.capacity');
        for ($i = 0; $i < $capacity; $i++) {
            AdsCampaign::create([
                'organization_id' => $admin->organization_id, 'name' => 'محجوزة ' . $i, 'objective' => 'leads',
                'status' => 'active', 'created_by' => $admin->id, 'package' => 'pro',
                'start_at' => $this->day(3), 'end_at' => $this->day(4),
            ]);
        }
        $campaign = $this->draft();

        $booked = app(\App\Services\CampaignService::class)->bookedDays('pro', now(), now()->addDays(10), $campaign->id);
        $this->assertContains($this->day(3), $booked);
        $this->assertNotContains($this->day(5), $booked);

        $this->actingAs($admin)
            ->post(route('campaigns.step.store', ['step' => 3]), [
                'campaign_id' => $campaign->id, 'package' => 'pro',
                'start_at' => $this->day(2), 'end_at' => $this->day(5),
                'payment_method_id' => $this->method()->id, 'intent' => 'next',
            ])
            ->assertSessionHasErrors('start_at');

        // باقة أخرى غير محجوزة في الأيام نفسها.
        $this->assertSame([], app(\App\Services\CampaignService::class)->bookedDays('starter', now(), now()->addDays(10), $campaign->id));
    }

    public function test_user_without_financial_permission_sends_a_payment_request_and_cannot_launch(): void
    {
        $campaign = $this->draft();
        $marketer = $this->marketer();
        $this->actingAs($marketer);

        $this->get(route('campaigns.create', ['step' => 3, 'campaign' => $campaign->id]))
            ->assertOk()
            ->assertSee(__('messages.campaigns.package.request_next'))
            ->assertDontSee('name="payment_method_id"', false);

        $this->post(route('campaigns.step.store', ['step' => 3]), [
            'campaign_id' => $campaign->id, 'package' => 'pro',
            'start_at' => $this->day(1), 'end_at' => $this->day(5), 'intent' => 'next',
        ])->assertRedirect(route('campaigns.create', ['step' => 4, 'campaign' => $campaign->id]));

        $fresh = $campaign->fresh();
        $this->assertNull($fresh->paid_at);
        $this->assertNotNull($fresh->payment_requested_at);
        $this->assertSame($marketer->id, $fresh->payment_requested_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'campaign.payment_requested', 'module' => 'M07']);

        $this->get(route('campaigns.create', ['step' => 4, 'campaign' => $campaign->id]))
            ->assertOk()
            ->assertSee(__('messages.campaigns.review.blocked_note'))
            ->assertSee(__('messages.campaigns.review.unmet'));

        $this->post(route('campaigns.step.store', ['step' => 4]), ['campaign_id' => $campaign->id, 'commit' => 'launch'])
            ->assertSessionHasErrors();
        $this->assertSame('draft', $campaign->fresh()->status);
    }
}
