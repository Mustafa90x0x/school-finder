<?php

namespace Tests\Feature\Api;

use App\Exceptions\ErrorCode;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Opportunity;
use App\Models\PaymentMethod;
use App\Models\Subscription;
use App\Models\SubscriptionLimit;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * M10 — الاشتراك والفوترة.
 *
 * الاختبارات التي تستحق أن تكون هنا ليست فحوص الشكل، بل
 * الفحوص التي لا تظهر في أي شاشة: اشتراك متبقٍ نشط بعد تغيير
 * الخطة، وخطّة_global معدَّلة بلا أثر، وحدود تُعرض ولا تُطبَّق.
 */
class SubscriptionApiTest extends ApiTestCase
{
    /* ------------------------------------------------------------------ */
    /* التبويبات */
    /* ------------------------------------------------------------------ */

    public function test_it_exposes_five_tabs_and_defaults_to_plans(): void
    {
        $response = $this->getJson('/api/v1/subscription', $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.tab', 'plans')
            ->assertJsonPath('meta.tabs', ['plans', 'limits', 'subscribe', 'invoices', 'payments']);

        $response->assertJsonStructure([
            'data' => [
                'plans' => [['id', 'name', 'key', 'price_monthly', 'currency', 'is_global', 'is_current']],
                'totals' => ['plans', 'plans_global', 'plans_own'],
            ],
        ]);
    }

    public function test_each_tab_returns_its_own_payload(): void
    {
        $admin = $this->admin();

        $this->getJson('/api/v1/subscription?tab=limits', $admin)
            ->assertOk()
            ->assertJsonPath('meta.tab', 'limits')
            ->assertJsonStructure([
                'data' => [
                    'rows' => [['key', 'used', 'limit', 'unlimited', 'over']],
                    'over_limit',
                ],
            ]);

        $this->getJson('/api/v1/subscription?tab=subscribe', $admin)
            ->assertOk()
            ->assertJsonPath('meta.tab', 'subscribe')
            ->assertJsonStructure(['data' => ['subscription', 'periods']]);

        $this->getJson('/api/v1/subscription?tab=invoices', $admin)
            ->assertOk()
            ->assertJsonPath('meta.tab', 'invoices')
            ->assertJsonStructure([
                'data' => [
                    'invoices' => [['id', 'number', 'amount', 'currency', 'status']],
                    'totals' => ['invoices', 'invoices_amount', 'invoices_paid', 'invoices_pending'],
                ],
            ]);

        $this->getJson('/api/v1/subscription?tab=payments', $admin)
            ->assertOk()
            ->assertJsonPath('meta.tab', 'payments')
            ->assertJsonStructure([
                'data' => [
                    'methods' => [['id', 'provider', 'masked', 'is_default']],
                    'providers',
                    'totals' => ['methods'],
                ],
            ]);
    }

    public function test_an_unknown_tab_is_rejected(): void
    {
        $this->getJson('/api/v1/subscription?tab=about', $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', ErrorCode::INVALID_FILTER)
            ->assertJsonPath('errors.0.field', 'tab');
    }

    public function test_the_filters_endpoint_lists_payment_and_subscription_vocabularies(): void
    {
        $this->getJson('/api/v1/subscription/filters', $this->admin())
            ->assertOk()
            ->assertJsonStructure(['data' => ['providers', 'currencies', 'statuses', 'periods']])
            ->assertJsonPath('data.periods', ['monthly', 'annual']);
    }

    /* ------------------------------------------------------------------ */
    /* الحدود: قراءة بلا كتابة */
    /* ------------------------------------------------------------------ */

    public function test_reading_the_limits_tab_writes_nothing(): void
    {
        $before = SubscriptionLimit::count();

        $this->getJson('/api/v1/subscription?tab=limits', $this->admin())->assertOk();
        $this->getJson('/api/v1/subscription?tab=limits', $this->admin())->assertOk();

        // كان usage() يكتب snapshot في كل GET، فيصير الطلب
        // الآمن تغييراً. الجدول لا يقرؤه شيء أصلاً.
        $this->assertSame($before, SubscriptionLimit::count());
    }

    public function test_limits_report_usage_against_the_current_plan(): void
    {
        $rows = $this->getJson('/api/v1/subscription?tab=limits', $this->admin())
            ->assertOk()
            ->json('data.rows');

        $byKey = collect($rows)->keyBy('key');

        $this->assertSame(
            User::where('organization_id', $this->primaryOrg()->id)->count(),
            $byKey['users']['used'],
        );
        $this->assertSame(
            Opportunity::where('organization_id', $this->primaryOrg()->id)->count(),
            $byKey['leads']['used'],
        );

        // صفٌّ لكل مقياس، وحدّ null يعني «بلا حدّ» لا صفر:
        // unlimited صحيح وover خاطئ، لا false مقابل حدٍّ صفري.
        $this->assertSame(7, $byKey->count());

        foreach ($rows as $row) {
            $this->assertSame($row['limit'] === null, $row['unlimited'], $row['key']);

            if ($row['limit'] === null) {
                $this->assertFalse($row['over'], $row['key']);
            } else {
                $this->assertSame($row['used'] > $row['limit'], $row['over'], $row['key']);
            }
        }
    }

    /* ------------------------------------------------------------------ */
    /* الخطط */
    /* ------------------------------------------------------------------ */

    public function test_a_custom_plan_is_created(): void
    {
        $this->postJson('/api/v1/subscription/plans', [
            'name' => 'Gold Campus',
            'price_monthly' => 1500,
            'price_annual' => 15000,
            'currency' => 'SAR',
            'max_users' => 20,
        ], $this->admin())
            ->assertCreated()
            ->assertJsonPath('data.key', 'gold-campus')
            ->assertJsonPath('data.is_global', false)
            ->assertJsonPath('data.max_users', 20)
            ->assertJsonPath('data.currency', 'SAR');

        $this->assertDatabaseHas('audit_logs', ['action' => 'billing.plan_created', 'module' => 'M10']);
    }

    public function test_a_duplicate_plan_key_is_a_conflict(): void
    {
        $this->postJson('/api/v1/subscription/plans', ['name' => 'One', 'key' => 'shared-key'], $this->admin())
            ->assertCreated();

        $this->postJson('/api/v1/subscription/plans', ['name' => 'Two', 'key' => 'shared-key'], $this->admin())
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', ErrorCode::PLAN_KEY_EXISTS);
    }

    public function test_a_global_plan_cannot_be_edited_or_deleted(): void
    {
        $global = SubscriptionPlan::where('is_global', true)->firstOrFail();

        // 409 لا 404: الخطة منشورة للجميع والعميل يعلم أنها
        // للقراءة فقط. و 409 لا 403: ليست مسألة صلاحية.
        $this->patchJson('/api/v1/subscription/plans/'.$global->id, ['name' => 'Hijacked'], $this->admin())
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', ErrorCode::PLAN_PROTECTED);

        $this->deleteJson('/api/v1/subscription/plans/'.$global->id, [], $this->admin())
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', ErrorCode::PLAN_PROTECTED);

        $this->assertNotSame('Hijacked', $global->fresh()->name);
        $this->assertDatabaseHas('subscription_plans', ['id' => $global->id]);
    }

    public function test_a_plan_in_use_by_a_subscription_cannot_be_deleted(): void
    {
        $plan = $this->ownPlan();
        Subscription::create([
            'organization_id' => $this->primaryOrg()->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'period' => 'monthly',
        ]);

        $this->deleteJson('/api/v1/subscription/plans/'.$plan->id, [], $this->admin())
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', ErrorCode::PLAN_IN_USE);

        $this->assertDatabaseHas('subscription_plans', ['id' => $plan->id]);
    }

    public function test_an_unused_own_plan_is_updated_and_deleted(): void
    {
        $plan = $this->ownPlan();

        $this->patchJson('/api/v1/subscription/plans/'.$plan->id, [
            'name' => 'Renamed Plan',
            'price_monthly' => 999,
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed Plan')
            ->assertJsonPath('data.price_monthly', 999);

        $this->deleteJson('/api/v1/subscription/plans/'.$plan->id, [], $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.deleted', true);

        $this->assertDatabaseMissing('subscription_plans', ['id' => $plan->id]);
    }

    public function test_the_plans_tab_marks_only_the_actively_subscribed_plan_as_current(): void
    {
        $mine = $this->ownPlan([], 'First Plan');
        $other = $this->ownPlan([], 'Second Plan');

        $this->postJson('/api/v1/subscription/subscribe', [
            'plan_id' => $mine->id,
            'period' => 'monthly',
        ], $this->admin())->assertOk();

        $plans = collect($this->getJson('/api/v1/subscription?tab=plans', $this->admin())
            ->assertOk()
            ->json('data.plans'))->keyBy('id');

        $this->assertTrue($plans[$mine->id]['is_current']);
        $this->assertFalse($plans[$other->id]['is_current']);
    }

    /* ------------------------------------------------------------------ */
    /* الاشتراك */
    /* ------------------------------------------------------------------ */

    public function test_subscribing_creates_a_subscription_and_a_pending_invoice(): void
    {
        $plan = $this->ownPlan(['price_monthly' => 750, 'currency' => 'SAR']);

        $response = $this->postJson('/api/v1/subscription/subscribe', [
            'plan_id' => $plan->id,
            'period' => 'monthly',
            'auto_renew' => true,
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.period', 'monthly')
            ->assertJsonPath('data.plan.key', $plan->key);

        // تواريخ الاشتراك أعمدته الفعلية: started_at و renews_at.
        // النسخة السابقة عرضت starts_at و ends_at فكانتا null.
        $this->assertNotNull($response->json('data.started_at'));
        $this->assertNotNull($response->json('data.renews_at'));
        $this->assertNull($response->json('data.starts_at'));

        $subscription = Subscription::where('organization_id', $this->primaryOrg()->id)->firstOrFail();
        $this->assertTrue($subscription->renews_at->greaterThan($subscription->started_at));

        $this->assertDatabaseHas('invoices', [
            'subscription_id' => $subscription->id,
            'status' => 'pending',
            'amount' => 750,
        ]);

        $this->assertDatabaseHas('audit_logs', ['action' => 'billing.subscribed', 'module' => 'M10']);
    }

    public function test_an_annual_period_renews_a_year_out(): void
    {
        $plan = $this->ownPlan();

        $this->postJson('/api/v1/subscription/subscribe', [
            'plan_id' => $plan->id,
            'period' => 'annual',
        ], $this->admin())->assertOk();

        $subscription = Subscription::where('organization_id', $this->primaryOrg()->id)->firstOrFail();
        $months = $subscription->started_at->diffInMonths($subscription->renews_at);

        $this->assertGreaterThanOrEqual(11, $months);
    }

    public function test_switching_plans_closes_the_previous_subscription(): void
    {
        // أثمن اختبار هنا. updateOrCreate على (organization_id,
        // plan_id) كان يترك اشتراك الخطة السابقة 'active' بلا
        // نهاية: فتنتهي المؤسسة باشتراكين نشطين وتحتسبها
        // الفوترة مرّتين. و currentSubscription كان يأخذ أحدث
        // صفّ فيخفي العطب عن كل شاشة.
        $first = $this->ownPlan([], 'First Plan');
        $second = $this->ownPlan([], 'Second Plan');

        $this->postJson('/api/v1/subscription/subscribe', [
            'plan_id' => $first->id, 'period' => 'monthly',
        ], $this->admin())->assertOk();

        $this->postJson('/api/v1/subscription/subscribe', [
            'plan_id' => $second->id, 'period' => 'monthly',
        ], $this->admin())->assertOk();

        // العدّ على الخططالتي participantes فقط: بيانات العيّنة
        // تترك اشتراكاً نشطاً خاصاً بالخطة العامة، فالعدّ على
        // كل صفوف المؤسسة يعطي رقماً لا يثبت شيئاً هنا.
        $mine = Subscription::whereIn('plan_id', [$first->id, $second->id])->get();

        $this->assertSame(
            1,
            $mine->where('status', 'active')->count(),
            'A second active subscription means the old plan is still being billed.',
        );

        $old = $mine->firstWhere('plan_id', $first->id);
        $this->assertSame('canceled', $old->status);
        $this->assertNotNull($old->canceled_at);
        $this->assertFalse((bool) $old->auto_renew);

        // والفاتورة الجديدة تخص الاشتراك الجديد لا القديم.
        $this->assertDatabaseHas('invoices', [
            'subscription_id' => $mine->firstWhere('plan_id', $second->id)->id,
            'status' => 'pending',
        ]);
    }

    public function test_resubscribing_to_the_same_plan_reuses_the_row(): void
    {
        $plan = $this->ownPlan();

        $this->postJson('/api/v1/subscription/subscribe', ['plan_id' => $plan->id, 'period' => 'monthly'], $this->admin())
            ->assertOk();
        $this->postJson('/api/v1/subscription/subscribe', ['plan_id' => $plan->id, 'period' => 'annual'], $this->admin())
            ->assertOk();

        // الفرق على الخطط نفسها لا على كل الاشتراكات: بيانات
        // العيّنة تترك صفاً لنفس الخطة، فينقلب الفارق بلا
        // سبب حقيقي.
        $this->assertSame(1, $this->subscriptions()->where('plan_id', $plan->id)->count());
        $this->assertSame(
            'annual',
            $this->subscriptions()->firstWhere('plan_id', $plan->id)->period,
        );
    }

    public function test_subscribing_to_an_inactive_plan_is_a_conflict(): void
    {
        $plan = $this->ownPlan();
        $plan->update(['is_active' => false]);

        $this->postJson('/api/v1/subscription/subscribe', ['plan_id' => $plan->id, 'period' => 'monthly'], $this->admin())
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', ErrorCode::PLAN_INACTIVE);

        $this->assertSame(0, $this->subscriptions()->where('plan_id', $plan->id)->count());
    }

    public function test_subscribing_to_a_rivals_plan_is_rejected_at_the_field(): void
    {
        $rival = $this->rivalTenant(['M10']);
        $rivalPlan = SubscriptionPlan::create([
            'organization_id' => $rival['org']->id,
            'name' => 'Rival Gold',
            'key' => 'rival-gold-'.Str::random(4),
            'is_global' => false,
        ]);

        // المعرّف موجود فعلاً، فـ 404 مضلّل: 422 على plan_id هي
        // التي تقول للعميل «هذا المعرّف ليس خطأً، هو ليس لك».
        $this->postJson('/api/v1/subscription/subscribe', [
            'plan_id' => $rivalPlan->id,
            'period' => 'monthly',
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'plan_id');

        $this->assertSame(0, $this->subscriptions()->where('plan_id', $rivalPlan->id)->count());
    }

    /* ------------------------------------------------------------------ */
    /* الفواتير */
    /* ------------------------------------------------------------------ */

    public function test_marking_an_invoice_paid_is_idempotent(): void
    {
        $invoice = $this->invoice();

        $this->patchJson('/api/v1/subscription/invoices/'.$invoice->id, ['status' => 'paid'], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.paid_at', fn ($v) => $v !== null)
            ->assertJsonPath('meta.unchanged', false);

        $paidAt = $invoice->fresh()->paid_at;

        // إعادة الطلب لا تفتح سطر تدقيق ثانياً ولا تغيّر التاريخ.
        $auditsBefore = AuditLog::where('action', 'billing.invoice_marked_paid')->count();

        $this->patchJson('/api/v1/subscription/invoices/'.$invoice->id, ['status' => 'paid'], $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.unchanged', true);

        $this->assertEquals($paidAt, $invoice->fresh()->paid_at);
        $this->assertSame($auditsBefore, AuditLog::where('action', 'billing.invoice_marked_paid')->count());
    }

    public function test_only_paid_is_accepted_as_a_status(): void
    {
        // الإجراء المتاح هو الدفع وحده. «ملغاة» ليست خطأً
        // صياغة بل إجراء غير موجود بعد — تُرفض صراحةً بدل أن
        // تُقبل وتُهمَل بصمت.
        $this->patchJson('/api/v1/subscription/invoices/'.$this->invoice()->id, ['status' => 'canceled'], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'status');
    }

    public function test_an_invoice_reports_its_own_currency_not_the_organization_setting(): void
    {
        $invoice = $this->invoice(['currency' => 'USD', 'amount' => 120]);

        // إعدادات المؤسسة على 'SAR'. النسخة السابقة كانت
        // تستبدل عملة الفاتورة بعملة المؤسسة، فتصير فاتورة
        // 120 دولاراً معروضة 120 ريالاً.
        //
        // الفحص على القيمة لا assertJsonMissing: مطابقة الشظايا
        // في Laravel جزئية، فـ ['id'=>3] وحده يطابق أي فاتورة
        // رقم 3 ويجعل الفحص يمرّ على العطب المقصود.
        $mine = collect($this->getJson('/api/v1/subscription?tab=invoices', $this->admin())
            ->assertOk()
            ->json('data.invoices'))->firstWhere('id', $invoice->id);

        $this->assertNotNull($mine);
        $this->assertSame('USD', $mine['currency']);
        $this->assertSame(120.0, (float) $mine['amount']);
    }

    public function test_invoices_can_be_filtered_by_status(): void
    {
        $pending = $this->invoice(['status' => 'pending']);
        $paid = $this->invoice(['status' => 'paid', 'number' => 'INV-PAID-'.Str::random(4)]);

        $filtered = $this->getJson('/api/v1/subscription?tab=invoices&status=paid', $this->admin())
            ->assertOk()
            ->json('data.invoices.*.id');

        $this->assertContains($paid->id, $filtered);
        $this->assertNotContains($pending->id, $filtered);

        $this->getJson('/api/v1/subscription?tab=invoices&status=bogus', $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'status');
    }

    /* ------------------------------------------------------------------ */
    /* وسائل الدفع */
    /* ------------------------------------------------------------------ */

    public function test_the_first_payment_method_becomes_the_default(): void
    {
        // بيانات العيّنة تترك وسيلة افتراضية، وقاعدة «لا مؤسسة
        // بلا وسيلة افتراضية» تُختبر على مؤسسة بلا وسائل.
        $this->clearMethods();

        // قاعدة: لا مؤسسة بلا وسيلة افتراضية، حتى لو طلب
        // العميل غير ذلك صراحةً.
        $this->postJson('/api/v1/subscription/methods', [
            'provider' => 'card',
            'label' => 'Primary',
            'masked' => '****4242',
            'is_default' => false,
        ], $this->admin())
            ->assertCreated()
            ->assertJsonPath('data.is_default', true);
    }

    public function test_only_one_method_stays_default(): void
    {
        $this->clearMethods();

        $first = $this->postJson('/api/v1/subscription/methods', [
            'provider' => 'card', 'masked' => '****1111',
        ], $this->admin())->assertCreated()->json('data.id');

        // بلا is_default، لا تنزع الوسيلة الجديدة ولادةَ
        // الأولى: العدد صار واحداً فالقاعدة لا تفرض تبديلاً.
        $second = $this->postJson('/api/v1/subscription/methods', [
            'provider' => 'bank', 'masked' => '****2222',
        ], $this->admin())->assertCreated()->json('data.id');

        $this->assertTrue((bool) PaymentMethod::find($first)->fresh()->is_default);
        $this->assertFalse((bool) PaymentMethod::find($second)->fresh()->is_default);

        // طلب is_default صريح يزيح الافتراضي السابق.
        $third = $this->postJson('/api/v1/subscription/methods', [
            'provider' => 'applepay', 'masked' => '****3333', 'is_default' => true,
        ], $this->admin())->assertCreated()->json('data.id');

        $this->assertFalse((bool) PaymentMethod::find($first)->fresh()->is_default);
        $this->assertTrue((bool) PaymentMethod::find($third)->fresh()->is_default);

        $this->putJson('/api/v1/subscription/methods/'.$first.'/default', [], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.is_default', true);

        $this->assertFalse((bool) PaymentMethod::find($third)->fresh()->is_default);

        $this->assertSame(
            1,
            PaymentMethod::where('organization_id', $this->primaryOrg()->id)->where('is_default', true)->count(),
        );
    }

    public function test_deleting_the_default_method_promotes_another(): void
    {
        $this->clearMethods();

        $default = $this->postJson('/api/v1/subscription/methods', [
            'provider' => 'card', 'masked' => '****1111',
        ], $this->admin())->assertCreated()->json('data.id');

        $other = $this->postJson('/api/v1/subscription/methods', [
            'provider' => 'applepay', 'masked' => '****3333',
        ], $this->admin())->assertCreated()->json('data.id');

        $this->deleteJson('/api/v1/subscription/methods/'.$default, [], $this->admin())->assertOk();

        $this->assertDatabaseMissing('payment_methods', ['id' => $default]);
        $this->assertTrue((bool) PaymentMethod::find($other)->fresh()->is_default);
    }

    public function test_an_unknown_provider_is_rejected(): void
    {
        $this->postJson('/api/v1/subscription/methods', ['provider' => 'bitcoin'], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'provider');
    }

    /* ------------------------------------------------------------------ */
    /* العزل */
    /* ------------------------------------------------------------------ */

    public function test_every_write_rejects_a_rival_record_with_404(): void
    {
        $rival = $this->rivalTenant(['M10']);
        $headers = $this->admin();

        $rivalPlan = SubscriptionPlan::create([
            'organization_id' => $rival['org']->id,
            'name' => 'Rival Plan',
            'key' => 'rival-plan-'.Str::random(4),
            'is_global' => false,
        ]);
        $rivalInvoice = Invoice::create([
            'organization_id' => $rival['org']->id,
            'number' => 'RIVAL-'.Str::random(6),
            'status' => 'pending',
            'amount' => 99,
        ]);
        $rivalMethod = PaymentMethod::create([
            'organization_id' => $rival['org']->id,
            'provider' => 'card',
            'is_default' => true,
        ]);

        $this->patchJson('/api/v1/subscription/plans/'.$rivalPlan->id, ['name' => 'Hijacked'], $headers)->assertNotFound();
        $this->deleteJson('/api/v1/subscription/plans/'.$rivalPlan->id, [], $headers)->assertNotFound();
        $this->patchJson('/api/v1/subscription/invoices/'.$rivalInvoice->id, ['status' => 'paid'], $headers)->assertNotFound();
        $this->putJson('/api/v1/subscription/methods/'.$rivalMethod->id.'/default', [], $headers)->assertNotFound();
        $this->deleteJson('/api/v1/subscription/methods/'.$rivalMethod->id, [], $headers)->assertNotFound();

        $this->assertNotSame('Hijacked', $rivalPlan->fresh()->name);
        $this->assertSame('pending', $rivalInvoice->fresh()->status);
        $this->assertDatabaseHas('payment_methods', ['id' => $rivalMethod->id]);
    }

    public function test_reads_never_include_a_rival_record(): void
    {
        $rival = $this->rivalTenant(['M10']);

        $rivalPlan = SubscriptionPlan::create([
            'organization_id' => $rival['org']->id,
            'name' => 'Rival Plan',
            'key' => 'rival-plan-'.Str::random(4),
            'is_global' => false,
        ]);
        $rivalInvoice = Invoice::create([
            'organization_id' => $rival['org']->id,
            'number' => 'RIVAL-'.Str::random(6),
            'status' => 'pending',
            'amount' => 99,
        ]);
        $rivalMethod = PaymentMethod::create([
            'organization_id' => $rival['org']->id,
            'provider' => 'card',
        ]);

        $planIds = $this->getJson('/api/v1/subscription?tab=plans', $this->admin())
            ->assertOk()->json('data.plans.*.id');
        $invoiceIds = $this->getJson('/api/v1/subscription?tab=invoices', $this->admin())
            ->assertOk()->json('data.invoices.*.id');
        $methodIds = $this->getJson('/api/v1/subscription?tab=payments', $this->admin())
            ->assertOk()->json('data.methods.*.id');

        $this->assertNotContains($rivalPlan->id, $planIds);
        $this->assertNotContains($rivalInvoice->id, $invoiceIds);
        $this->assertNotContains($rivalMethod->id, $methodIds);

        // الخطط العامة مشتركة فهي تظهر للطرفين، وهذا مقصود.
        $this->assertContains(
            SubscriptionPlan::where('is_global', true)->value('id'),
            $planIds,
        );
    }

    /* ------------------------------------------------------------------ */
    /* الصلاحيات */
    /* ------------------------------------------------------------------ */

    public function test_reading_requires_the_screen_permission(): void
    {
        $user = $this->userWithPermissions([
            ['module' => 'M01', 'key' => 'm01.screen'],
        ], $this->primaryOrg());

        $this->getJson('/api/v1/subscription', $this->tokenFor($user))
            ->assertForbidden()
            ->assertJsonPath('errors.0.code', ErrorCode::NO_SCREEN_PERMISSION);
    }

    public function test_writing_requires_the_record_permission(): void
    {
        $user = $this->userWithPermissions([
            ['module' => 'M10', 'key' => 'm10.screen'],
        ], $this->primaryOrg());

        $headers = $this->tokenFor($user);

        $this->getJson('/api/v1/subscription', $headers)->assertOk();

        $this->postJson('/api/v1/subscription/plans', ['name' => 'Nope'], $headers)
            ->assertForbidden()
            ->assertJsonPath('meta.required_permission', 'm10.record');

        $this->assertDatabaseMissing('subscription_plans', ['name' => 'Nope']);
    }

public function test_guests_are_rejected_with_401(): void
    {
        $this->getJson('/api/v1/subscription')->assertUnauthorized();
    }

    /* ------------------------------------------------------------------ */
    /* الإلغاء                                                              */
    /* ------------------------------------------------------------------ */

    public function test_cancelling_closes_the_live_subscription_and_stops_renewal(): void
    {
        $plan = $this->ownPlan();

        $this->postJson('/api/v1/subscription/subscribe', [
            'plan_id' => $plan->id,
            'period' => 'monthly',
            'auto_renew' => true,
        ], $this->admin())->assertOk();

        $before = Subscription::where('organization_id', $this->primaryOrg()->id)
            ->where('status', 'active')
            ->firstOrFail();

        $response = $this->postJson('/api/v1/subscription/cancel', [
            'reason' => 'انتقل إلى منصة أخرى',
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.status', 'canceled')
            ->assertJsonPath('data.auto_renew', false);

        $after = $before->fresh();

        $this->assertSame('canceled', $after->status);
        $this->assertFalse((bool) $after->auto_renew);
        $this->assertNotNull($after->canceled_at);
        $this->assertSame(
            $response->json('data.id'),
            $before->id,
            'الإلغاء يجب أن يمسّ الاشتراك الجاري لا غيره.'
        );

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'billing.canceled',
            'module' => 'M10',
            'organization_id' => $this->primaryOrg()->id,
        ]);
    }

    /**
     * الفاتورة المعلّقة تبقى بعد الإلغاء.
     *
     * الإلغاء يوقف التجديد لا ما فات: الفاتورة أُصدرت نظير فترة
     * بدأت، ومحوها يجعل الإلغاء تنازلاً عن دين مستحق.
     */
    public function test_cancelling_leaves_the_pending_invoice_alone(): void
    {
        $plan = $this->ownPlan(['price_monthly' => 400, 'currency' => 'SAR']);

        $this->postJson('/api/v1/subscription/subscribe', [
            'plan_id' => $plan->id,
            'period' => 'monthly',
        ], $this->admin())->assertOk();

        $invoice = Invoice::where('organization_id', $this->primaryOrg()->id)
            ->where('status', 'pending')
            ->firstOrFail();

        $this->postJson('/api/v1/subscription/cancel', [], $this->admin())->assertOk();

        $this->assertSame('pending', $invoice->fresh()->status);
    }

    /**
     * بلا اشتراك حيّ: 409 لا 200.
     *
     * `currentSubscription()` تعيد أحدث صفّ أيّاً كانت حالته،
     * فاستعمالها هنا يجعل الإلغاء على اشتراك منتهٍ يعيد 200
     * ويكتب `canceled_at` جديداً على صفّ متقادم. الرفض صريح
     * يجعل العميل يعرض «لا يوجد اشتراك» لا «أُلغي»».
     */
    public function test_cancelling_without_a_live_subscription_is_a_conflict(): void
    {
        $this->clearSubscriptions();

        $expired = Subscription::create([
            'organization_id' => $this->primaryOrg()->id,
            'plan_id' => $this->ownPlan()->id,
            'status' => 'expired',
            'period' => 'monthly',
            'started_at' => now()->subYear(),
            'renews_at' => now()->subDay(),
        ]);

        $this->postJson('/api/v1/subscription/cancel', [], $this->admin())
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', ErrorCode::NO_ACTIVE_SUBSCRIPTION);

        $this->assertSame('expired', $expired->fresh()->status);
        $this->assertNull($expired->fresh()->canceled_at);
    }

    public function test_cancelling_twice_is_a_conflict_not_a_silent_second_write(): void
    {
        $this->clearSubscriptions();

        $plan = $this->ownPlan();

        $this->postJson('/api/v1/subscription/subscribe', [
            'plan_id' => $plan->id,
            'period' => 'monthly',
        ], $this->admin())->assertOk();

        $this->postJson('/api/v1/subscription/cancel', [], $this->admin())->assertOk();

        $this->postJson('/api/v1/subscription/cancel', [], $this->admin())
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', ErrorCode::NO_ACTIVE_SUBSCRIPTION);
    }

    public function test_cancelling_writes_nothing_for_a_rival_tenant(): void
    {
        $this->clearSubscriptions();

        $rival = $this->rivalTenant(['M10']);

        $rivalPlan = SubscriptionPlan::create([
            'organization_id' => $rival['org']->id,
            'name' => 'Rival Plan',
            'key' => 'rival-plan-'.Str::random(4),
            'is_global' => false,
        ]);

        $rivalSubscription = Subscription::create([
            'organization_id' => $rival['org']->id,
            'plan_id' => $rivalPlan->id,
            'status' => 'active',
            'period' => 'monthly',
            'started_at' => now(),
            'renews_at' => now()->addMonth(),
        ]);

        // المسار بلا معرّف، فلا سجل يُرفَض — بل الطلب لا يجد
        // اشتراكاً في نطاق المؤسسة فيرفض 409 ولا يلمس
        // صفّ المؤسسة الأخرى إطلاقاً.
        $this->postJson('/api/v1/subscription/cancel', [], $this->admin())
            ->assertStatus(409);

        $this->assertSame('active', $rivalSubscription->fresh()->status);
        $this->assertNull($rivalSubscription->fresh()->canceled_at);
    }

    public function test_cancelling_requires_the_record_permission(): void
    {
        $plan = $this->ownPlan();

        $this->postJson('/api/v1/subscription/subscribe', [
            'plan_id' => $plan->id,
            'period' => 'monthly',
        ], $this->admin())->assertOk();

        $reader = $this->userWithPermissions(
            [['key' => 'm10.screen']],
            $this->primaryOrg(),
        );

        $this->postJson('/api/v1/subscription/cancel', [], $this->tokenFor($reader))
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', ErrorCode::NO_MODULE_PERMISSION);
    }

    /* ------------------------------------------------------------------ */
    /* تفاصيل المفرد (C-M10-1)                                             */
    /* ------------------------------------------------------------------ */

    public function test_an_invoice_is_readable_on_its_own(): void
    {
        $plan = $this->ownPlan(['price_monthly' => 250, 'currency' => 'SAR']);

        $this->postJson('/api/v1/subscription/subscribe', [
            'plan_id' => $plan->id,
            'period' => 'monthly',
        ], $this->admin())->assertOk();

        $invoice = Invoice::where('organization_id', $this->primaryOrg()->id)
            ->where('status', 'pending')
            ->firstOrFail();

        $this->getJson('/api/v1/subscription/invoices/'.$invoice->id, $this->admin())
            ->assertOk()
            ->assertJsonPath('data.id', $invoice->id)
            ->assertJsonPath('data.number', $invoice->number)
            ->assertJsonStructure([
                'data' => [
                    'id', 'number', 'status', 'amount', 'currency',
                    'due_at', 'paid_at', 'subscription_id',
                ],
            ]);
    }

    public function test_a_payment_method_is_readable_on_its_own(): void
    {
        $this->clearMethods();

        $method = PaymentMethod::create([
            'organization_id' => $this->primaryOrg()->id,
            'provider' => 'card',
            'is_default' => true,
        ]);

        $this->getJson('/api/v1/subscription/methods/'.$method->id, $this->admin())
            ->assertOk()
            ->assertJsonPath('data.id', $method->id)
            ->assertJsonPath('data.provider', 'card')
            ->assertJsonPath('data.is_default', true)
            ->assertJsonStructure([
                'data' => ['id', 'provider', 'currency', 'masked', 'is_default', 'created_at'],
            ]);
    }

    /**
     * القوائم وحدها كانت تفرض النطاق بالاستعلام؛ التفاصيل تمرّ
     * بـ`find` حراً، فبلا فحص هنا تسريب عبر تخمين المعرّف.
     */
    public function test_reading_a_rival_invoice_or_method_is_404(): void
    {
        $rival = $this->rivalTenant(['M10']);

        $rivalInvoice = Invoice::create([
            'organization_id' => $rival['org']->id,
            'number' => 'RIVAL-'.Str::random(6),
            'status' => 'pending',
            'amount' => 99,
        ]);

        $rivalMethod = PaymentMethod::create([
            'organization_id' => $rival['org']->id,
            'provider' => 'card',
            'is_default' => true,
        ]);

        $this->getJson('/api/v1/subscription/invoices/'.$rivalInvoice->id, $this->admin())->assertNotFound();
        $this->getJson('/api/v1/subscription/methods/'.$rivalMethod->id, $this->admin())->assertNotFound();

        $this->getJson('/api/v1/subscription/invoices/999999', $this->admin())->assertNotFound();
        $this->getJson('/api/v1/subscription/methods/999999', $this->admin())->assertNotFound();
    }

    public function test_reading_a_single_record_requires_only_the_screen_permission(): void
    {
        $reader = $this->userWithPermissions(
            [['key' => 'm10.screen']],
            $this->primaryOrg(),
        );

        $method = PaymentMethod::create([
            'organization_id' => $this->primaryOrg()->id,
            'provider' => 'card',
        ]);

        $this->getJson('/api/v1/subscription/methods/'.$method->id, $this->tokenFor($reader))
            ->assertOk();
    }

    /* ------------------------------------------------------------------ */
    /* مساعدات                                                              */
    /* ------------------------------------------------------------------ */
    /* مساعدات */
    /* ------------------------------------------------------------------ */

    private function ownPlan(array $attrs = [], string $name = 'Custom Plan'): SubscriptionPlan
    {
        return SubscriptionPlan::create($attrs + [
            'organization_id' => $this->primaryOrg()->id,
            'name' => $name,
            'key' => Str::slug($name, '-').'-'.Str::random(4),
            'price_monthly' => $attrs['price_monthly'] ?? 100,
            'currency' => $attrs['currency'] ?? 'SAR',
            'is_global' => false,
            'is_active' => $attrs['is_active'] ?? true,
        ]);
    }

    /**
     * اشتراكات هذه المؤسسة فقط — لا يجمع غيرها بالضرورة.
     *
     * بيانات العيّنة تحتوي اشتراكاً وفاتورة مُسدَّدة مسبقاً،
     * فالعدّ على كل صفّ يعطي رقماً لا صلة له بما يفحصه
     * الاختبار.
     */
    private function subscriptions(): Collection
    {
        return Subscription::where('organization_id', $this->primaryOrg()->id)->get();
    }

    /**
     * لا اشتراك حيّ في مؤسستنا.
     *
     * بيانات العيّنة تشترك بخطة `professional`، فببلا هذا يبقى
     * اختبار «بلا اشتراك» يجد واحداً ويفشل في معناه.
     */
    private function clearSubscriptions(): void
    {
        Subscription::where('organization_id', $this->primaryOrg()->id)->delete();
    }

    private function clearMethods(): void
    {
        PaymentMethod::where('organization_id', $this->primaryOrg()->id)->delete();
    }

    private function invoice(array $attrs = []): Invoice
    {
        return Invoice::create($attrs + [
            'organization_id' => $attrs['organization_id'] ?? $this->primaryOrg()->id,
            'number' => $attrs['number'] ?? 'INV-'.Str::random(8),
            'status' => $attrs['status'] ?? 'pending',
            'amount' => $attrs['amount'] ?? 100,
            'currency' => $attrs['currency'] ?? 'SAR',
        ]);
    }
}
