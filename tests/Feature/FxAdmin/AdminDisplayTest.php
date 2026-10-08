<?php

namespace Tests\Feature\FxAdmin;

use App\Models\Branch;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Support\M09M10\Display;
use Tests\Feature\m09m10\M09M10TestCase;

/** نطاق الوصول والاشتراك بالعربية (ص 53، 55، 57–61): لا مفاتيح أذونات ولا رموز موديولات ولا EGP/أسماء خطط إنجليزية. */
class AdminDisplayTest extends M09M10TestCase
{
    public function test_scope_card_and_role_tester_use_permission_and_module_names(): void
    {
        $admin = $this->superAdmin();
        $role = Role::where('organization_id', $admin->organization_id)->whereDoesntHave('permissions', fn ($q) => $q->where('key', 'm04.document'))
            ->where('key', '!=', 'super-admin')->firstOrFail();

        $res = $this->actingAs($admin)->get(route('team.index', ['tab' => 'scope', 'test_role' => $role->id]))->assertOk();

        $res->assertDontSee('mXX.')->assertDontSee('m04.document')->assertDontSee('M01 · M02');
        $res->assertSee('«المستندات»', false);
        $res->assertSee('يحتاج إذن «إدارة مستندات التقديم والقبول»', false);

        $simulation = app(\App\Services\Team\RoleInsightService::class)->simulate($admin->organization_id, $role, null);
        $this->assertSame(array_map(fn ($c) => __('messages.module.'.$c), $simulation['modules']), $simulation['module_names']);
    }

    public function test_members_filters_are_pills_and_still_filter(): void
    {
        $admin = $this->superAdmin();
        $nk = Branch::where('code', 'NK')->value('id');

        $this->actingAs($admin)->get(route('team.index', ['tab' => 'members']))
            ->assertOk()
            ->assertDontSee('id="m09-branch"', false)
            ->assertSee('sf-filter-pill', false);

        $this->actingAs($admin)->get(route('team.index', ['tab' => 'members', 'branch' => $nk]))
            ->assertOk()
            ->assertSee('sf-filter-pill is-set', false);
    }

    public function test_plan_display_names_currency_symbol_and_units(): void
    {
        app()->setLocale('ar');
        $this->assertSame('الاحترافية', (new SubscriptionPlan(['key' => 'professional', 'name' => 'احترافية Professional', 'is_global' => true]))->display_name);
        $this->assertSame('خطة خاصة', (new SubscriptionPlan(['key' => 'professional', 'name' => 'خطة خاصة', 'is_global' => false]))->display_name);
        $this->assertSame('1,499 ج.م', Display::money(1499, 'EGP'));
        $this->assertSame('1,499.50 ج.م', Display::money('1499.5', 'EGP'));
        $this->assertSame('10 جيجابايت', Display::storage('10 GB'));
        $this->assertSame('512 ميجابايت', Display::storage(512));

        // صفوف قديمة بأسماء مختلطة تُعرض بالعربية.
        SubscriptionPlan::where('key', 'professional')->update(['name' => 'احترافية Professional']);

        $admin = $this->superAdmin();
        foreach (['subscribe', 'plans', 'invoices', 'payments'] as $tab) {
            $res = $this->actingAs($admin)->get(route('subscription.index', ['tab' => $tab]))->assertOk();
            $main = $res->getContent();
            $main = substr($main, strpos($main, '<main'));
            foreach (['Professional', 'Starter', 'Enterprise', ' EGP'] as $raw) {
                $this->assertStringNotContainsString($raw, $main, "«{$raw}» ظهر في تبويب {$tab}");
            }
        }

        $this->actingAs($admin)->get(route('subscription.index', ['tab' => 'plans']))
            ->assertSee('ج.م')->assertSee('الاحترافية')->assertSee(__('m09m10.plans.your_plan'));
    }
}
