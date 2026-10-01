<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M10 الاشتراك والفوترة — الخطط، حدود الاستخدام، الاشتراك، الفواتير، وسائل الدفع. */
class SubscriptionM10Test extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function superAdmin(): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
    }

    private function otherOrgMember(string $tag = 'x'): User
    {
        $otherOrg = Organization::create([
            'name' => 'مؤسسة أخرى',
            'slug' => 'other-org-'.$tag.'-'.str()->random(6),
            'status' => 'active',
            'timezone' => 'Asia/Riyadh',
            'locale' => 'ar',
        ]);

        $user = User::factory()->create([
            'organization_id' => $otherOrg->id,
            'is_active' => true,
        ]);

        RoleUser::create([
            'user_id' => $user->id,
            'organization_id' => $otherOrg->id,
            'role_id' => Role::where('key', 'super-admin')->value('id'),
            'branch_scope' => null,
        ]);

        return $user;
    }

    private function makeCustomPlan(array $overrides = []): SubscriptionPlan
    {
        return SubscriptionPlan::create(array_merge([
            'organization_id' => $this->superAdmin()->organization_id,
            'name' => 'خطة مخصصة',
            'key' => 'custom-'.str()->random(6),
            'price_monthly' => 99,
            'price_annual' => 990,
            'currency' => 'SAR',
            'is_global' => false,
            'is_active' => true,
            'max_users' => 5,
            'max_branches' => 2,
            'max_leads' => 100,
            'max_visits' => 100,
            'max_applications' => 100,
            'max_seats' => 50,
            'max_campaigns' => 5,
            'features' => [],
            'sort' => 0,
        ], $overrides));
    }

    /* ------------------------------------------------------------------ */
    /* الفهرس والتبويبات                                                    */
    /* ------------------------------------------------------------------ */

    public function test_guests_are_redirected_to_login_on_subscription(): void
    {
        $this->get('/subscription')->assertRedirect('/login');
    }

    public function test_super_admin_can_view_subscription_index_with_all_tabs(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('subscription.index'))
            ->assertOk()
            ->assertSee('M10', false)
            ->assertSee(__('messages.subscription.tabs.plans'))
            ->assertSee(__('messages.subscription.tabs.limits'))
            ->assertSee(__('messages.subscription.tabs.subscribe'))
            ->assertSee(__('messages.subscription.tabs.invoices'))
            ->assertSee(__('messages.subscription.tabs.payments'))
            ->assertSee(__('messages.subscription.statuses.active'));
    }

    public function test_unknown_tab_falls_back_to_plans(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('subscription.index', ['tab' => 'unknown']))
            ->assertOk()
            ->assertSee(__('messages.subscription.tabs.plans'));
    }

    public function test_limits_tab_renders_usage_rows(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('subscription.index', ['tab' => 'limits']))
            ->assertOk()
            ->assertSee(__('messages.subscription.usage_labels.leads'))
            ->assertSee(__('messages.subscription.usage_labels.users'));

        $plan = SubscriptionPlan::where('key', 'starter')->firstOrFail();
        $this->assertDatabaseHas('subscription_limits', [
            'organization_id' => $this->superAdmin()->organization_id,
            'plan_id' => SubscriptionPlan::where('key', 'professional')->value('id'),
        ]);
    }

    public function test_invoices_tab_lists_seeded_invoices(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('subscription.index', ['tab' => 'invoices']))
            ->assertOk()
            ->assertSee('INV-DEMO-0001')
            ->assertSee(__('messages.subscription.invoice_statuses.paid'));
    }

    public function test_payments_tab_lists_seeded_method(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('subscription.index', ['tab' => 'payments']))
            ->assertOk()
            ->assertSee(__('messages.subscription.col_default'))
            ->assertSee('البنك الأهلي');
    }

    /* ------------------------------------------------------------------ */
    /* الخطط                                                               */
    /* ------------------------------------------------------------------ */

    public function test_custom_plan_can_be_created_with_audit(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('subscription.plans.store'), [
                'name' => 'خطة مبوبة',
                'key' => 'tiered-2026',
                'description' => 'خطة تجريبية',
                'price_monthly' => 299,
                'price_annual' => 2900,
                'max_users' => 8,
                'max_branches' => 3,
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertDatabaseHas('subscription_plans', [
            'key' => 'tiered-2026',
            'name' => 'خطة مبوبة',
            'is_global' => false,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'billing.plan_created',
            'module' => 'M10',
        ]);
    }

    public function test_custom_plan_requires_name(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('subscription.plans.store'), ['name' => ''])
            ->assertRedirect()
            ->assertSessionHasErrors('plan_form');
    }

    public function test_duplicate_plan_key_is_rejected(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('subscription.plans.store'), [
                'name' => 'نسخة',
                'key' => 'professional',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('plan_form');
    }

    public function test_custom_plan_can_be_updated_with_audit(): void
    {
        $plan = $this->makeCustomPlan();

        $this->actingAs($this->superAdmin())
            ->patch(route('subscription.plans.update', $plan), [
                'name' => 'خطة محدثة',
                'price_monthly' => 199,
                'price_annual' => 1950,
                'is_active' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertDatabaseHas('subscription_plans', ['id' => $plan->id, 'name' => 'خطة محدثة']);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'billing.plan_updated',
            'module' => 'M10',
        ]);
    }

    public function test_global_plan_cannot_be_updated(): void
    {
        $plan = SubscriptionPlan::where('key', 'starter')->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->patch(route('subscription.plans.update', $plan), ['name' => 'ممنوع'])
            ->assertForbidden();
    }

    public function test_global_plan_cannot_be_deleted(): void
    {
        $plan = SubscriptionPlan::where('key', 'enterprise')->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->delete(route('subscription.plans.destroy', $plan))
            ->assertForbidden();
    }

    public function test_used_plan_cannot_be_deleted(): void
    {
        $plan = $this->makeCustomPlan();
        $org = $this->superAdmin()->organization_id;

        $this->actingAs($this->superAdmin())
            ->post(route('subscription.change'), [
                'plan_id' => $plan->id,
                'period' => 'monthly',
                'auto_renew' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertDatabaseHas('subscriptions', ['organization_id' => $org, 'plan_id' => $plan->id]);

        $this->actingAs($this->superAdmin())
            ->delete(route('subscription.plans.destroy', $plan))
            ->assertRedirect()
            ->assertSessionHasErrors('plan_form');

        $this->assertDatabaseHas('subscription_plans', ['id' => $plan->id]);
    }

    public function test_unused_custom_plan_can_be_deleted_with_audit(): void
    {
        $plan = $this->makeCustomPlan();

        $this->actingAs($this->superAdmin())
            ->delete(route('subscription.plans.destroy', $plan))
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertDatabaseMissing('subscription_plans', ['id' => $plan->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'billing.plan_deleted',
            'module' => 'M10',
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* الاشتراك                                                            */
    /* ------------------------------------------------------------------ */

    public function test_subscribe_creates_subscription_invoice_and_audit(): void
    {
        $admin = $this->superAdmin();
        $org = $admin->organization_id;
        $starter = SubscriptionPlan::where('key', 'starter')->firstOrFail();
        $before = Subscription::count();

        $this->actingAs($admin)
            ->post(route('subscription.change'), [
                'plan_id' => $starter->id,
                'period' => 'annual',
                'auto_renew' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertSame($before + 1, Subscription::count());
        $this->assertDatabaseHas('subscriptions', [
            'organization_id' => $org,
            'plan_id' => $starter->id,
            'status' => 'active',
            'period' => 'annual',
        ]);
        $this->assertDatabaseHas('invoices', [
            'organization_id' => $org,
            'status' => 'pending',
            'amount' => 0.0,
            'currency' => 'EGP',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'billing.subscribed',
            'module' => 'M10',
        ]);
    }

    public function test_subscribe_to_inactive_plan_is_rejected(): void
    {
        $plan = $this->makeCustomPlan(['is_active' => false]);

        $this->actingAs($this->superAdmin())
            ->post(route('subscription.change'), [
                'plan_id' => $plan->id,
                'period' => 'monthly',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('plan_form');
    }

    public function test_subscribe_requires_valid_period(): void
    {
        $starter = SubscriptionPlan::where('key', 'starter')->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->post(route('subscription.change'), [
                'plan_id' => $starter->id,
                'period' => 'weekly',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('plan_form');
    }

    public function test_current_subscription_is_latest_after_change(): void
    {
        $admin = $this->superAdmin();
        $starter = SubscriptionPlan::where('key', 'starter')->firstOrFail();

        $this->actingAs($admin)->post(route('subscription.change'), [
            'plan_id' => $starter->id,
            'period' => 'monthly',
        ])->assertRedirect();

        $latest = Subscription::where('organization_id', $admin->organization_id)->latest('id')->first();
        $this->assertSame($starter->id, $latest->plan_id);
    }

    /* ------------------------------------------------------------------ */
    /* الفواتير                                                            */
    /* ------------------------------------------------------------------ */

    public function test_invoice_can_be_marked_paid_with_audit(): void
    {
        $invoice = Invoice::where('organization_id', $this->superAdmin()->organization_id)
            ->where('status', 'pending')
            ->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->post(route('subscription.invoices.pay', $invoice))
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'paid']);
        $this->assertNotNull($invoice->fresh()->paid_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'billing.invoice_marked_paid',
            'module' => 'M10',
        ]);
    }

    public function test_paid_invoice_is_not_audited_twice(): void
    {
        $invoice = Invoice::where('organization_id', $this->superAdmin()->organization_id)
            ->where('status', 'paid')
            ->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->post(route('subscription.invoices.pay', $invoice))
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'paid']);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'billing.invoice_marked_paid',
            'subject_id' => $invoice->id,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* وسائل الدفع                                                         */
    /* ------------------------------------------------------------------ */

    public function test_method_can_be_added_with_audit(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('subscription.methods.store'), [
                'provider' => 'bank',
                'label' => 'الراجحي',
                'holder_name' => 'مؤسسة التوضيح',
                'masked' => 'SA00 0000',
                'is_default' => 0,
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertDatabaseHas('payment_methods', [
            'organization_id' => $this->superAdmin()->organization_id,
            'provider' => 'bank',
            'is_default' => false,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'billing.method_added',
            'module' => 'M10',
        ]);
    }

    public function test_method_can_be_stored_with_egp_currency(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('subscription.methods.store'), [
                'provider' => 'bank',
                'currency' => 'EGP',
                'label' => 'بنك مصر',
                'masked' => '1234 5678',
                'is_default' => 0,
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertSame(
            'EGP',
            PaymentMethod::where('organization_id', $this->superAdmin()->organization_id)
                ->where('provider', 'bank')
                ->where('label', 'بنك مصر')
                ->firstOrFail()->currency
        );
    }

    public function test_invalid_currency_rejected_on_method(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('subscription.methods.store'), [
                'provider' => 'card',
                'currency' => 'GBP',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('method_form');
    }

    public function test_custom_plan_can_be_stored_with_egp_currency(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('subscription.plans.store'), [
                'name' => 'خطة الجنيه',
                'key' => 'custom-pound-'.substr(str_shuffle('abcdefghijklmnopqrstuvwxyz0123456789'), 0, 6),
                'currency' => 'EGP',
                'price_monthly' => 1500,
                'price_annual' => 15000,
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertSame(
            'EGP',
            SubscriptionPlan::where('key', 'like', 'custom-pound-%')
                ->latest('id')
                ->firstOrFail()->currency
        );
    }

    public function test_method_can_be_set_default_with_audit(): void
    {
        $this->actingAs($this->superAdmin())->post(route('subscription.methods.store'), [
            'provider' => 'stcpay',
            'label' => 'STC Pay',
        ])->assertRedirect();

        $method = PaymentMethod::where('organization_id', $this->superAdmin()->organization_id)
            ->where('provider', 'stcpay')
            ->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->post(route('subscription.methods.default', $method))
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertSame(1, PaymentMethod::where('organization_id', $this->superAdmin()->organization_id)
            ->where('is_default', true)
            ->count());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'billing.method_default',
            'module' => 'M10',
        ]);
    }

    public function test_deleting_default_method_promotes_latest(): void
    {
        $admin = $this->superAdmin();
        $org = $admin->organization_id;

        $default = PaymentMethod::where('organization_id', $org)->where('is_default', true)->firstOrFail();

        $this->actingAs($admin)->post(route('subscription.methods.store'), ['provider' => 'applepay'])->assertRedirect();
        $newest = PaymentMethod::where('organization_id', $org)->orderByDesc('id')->firstOrFail();

        $this->actingAs($admin)->delete(route('subscription.methods.destroy', $default))->assertRedirect();

        $this->assertNull($default->fresh());
        $this->assertSame(1, (int) $newest->fresh()->is_default);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'billing.method_removed',
            'module' => 'M10',
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* حدود نطاق المؤسسة (403)                                             */
    /* ------------------------------------------------------------------ */

    public function test_other_org_cannot_update_plan(): void
    {
        $plan = $this->makeCustomPlan();

        $this->actingAs($this->otherOrgMember('u1'))
            ->patch(route('subscription.plans.update', $plan), ['name' => 'اختراق'])
            ->assertStatus(403);
    }

    public function test_other_org_cannot_delete_plan(): void
    {
        $plan = $this->makeCustomPlan();

        $this->actingAs($this->otherOrgMember('u2'))
            ->delete(route('subscription.plans.destroy', $plan))
            ->assertStatus(403);
    }

    public function test_other_org_cannot_pay_invoice(): void
    {
        $invoice = Invoice::where('organization_id', $this->superAdmin()->organization_id)
            ->where('status', 'pending')
            ->firstOrFail();

        $this->actingAs($this->otherOrgMember('u3'))
            ->post(route('subscription.invoices.pay', $invoice))
            ->assertStatus(403);
    }

    public function test_other_org_cannot_set_default_method(): void
    {
        $method = PaymentMethod::where('organization_id', $this->superAdmin()->organization_id)->firstOrFail();

        $this->actingAs($this->otherOrgMember('u4'))
            ->post(route('subscription.methods.default', $method))
            ->assertStatus(403);
    }

    public function test_other_org_cannot_delete_method(): void
    {
        $method = PaymentMethod::where('organization_id', $this->superAdmin()->organization_id)->firstOrFail();

        $this->actingAs($this->otherOrgMember('u5'))
            ->delete(route('subscription.methods.destroy', $method))
            ->assertStatus(403);
    }
}