<?php

namespace Tests\Feature\M05;

use App\Models\AuditLog;
use App\Models\DiscountEntitlement;
use App\Models\DiscountRule;
use App\Services\DiscountService;

/** M05 S04 الخصومات والمنح: القوسان بلا قيمة، الاعتماد بالصلاحية المالية، الإصدار الجديد، الربط والتحقق، الحدود، النطاق، الـ API. */
class DiscountsTest extends M05TestCase
{
    private function rule(array $attrs = []): DiscountRule
    {
        return DiscountRule::create($attrs + [
            'organization_id' => $this->primaryOrg()->id,
            'academic_year_id' => $this->currentYear()->id,
            'name' => 'قاعدة '.uniqid(),
            'kind' => 'percentage',
            'value' => 10,
            'eligibility' => 'staff',
            'usage_limit' => 'unlimited',
            'status' => 'approved',
            'approved_at' => now(),
        ]);
    }

    public function test_draft_with_unset_values_shows_brackets_and_cannot_be_approved(): void
    {
        $this->actingAs($this->primaryAdmin())
            ->post(route('seats.discounts.store'), [
                'academic_year_id' => $this->currentYear()->id, 'name' => 'منحة التفوق', 'kind' => 'grant', 'eligibility' => 'other',
            ])->assertSessionHasNoErrors('m05');

        $rule = DiscountRule::where('name', 'منحة التفوق')->firstOrFail();
        $this->assertSame('draft', $rule->status);
        $this->assertNull($rule->value);
        $this->assertNotEmpty(DiscountService::approvalGaps($rule));

        $this->get(route('seats.index', ['tab' => 'discounts', 'year' => $rule->academic_year_id]))
            ->assertOk()
            ->assertSee(__('m05.discounts.bracket.value'))
            ->assertSee(__('m05.discounts.bracket.eligibility'))
            ->assertSee(__('m05.discounts.bracket.impact_value'));

        $this->post(route('seats.discounts.approve', $rule))->assertSessionHasErrors(['rule'], null, 'm05');
        $this->assertSame('draft', $rule->fresh()->status);

        // اكتمال المسودة ثم الاعتماد.
        $this->patch(route('seats.discounts.update', $rule), [
            'academic_year_id' => $rule->academic_year_id, 'name' => 'منحة التفوق', 'kind' => 'grant', 'value' => 50,
            'eligibility' => 'other', 'eligibility_text' => 'المعدل 95٪ فأكثر', 'usage_limit' => 'per_year', 'usage_limit_count' => 3,
            'lock_version' => $rule->lock_version,
        ])->assertSessionHasNoErrors('m05');
        $this->post(route('seats.discounts.approve', $rule))->assertSessionHasNoErrors('m05');
        $this->assertSame('approved', $rule->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'discount_rule.approved', 'entity_id' => (string) $rule->id]);
    }

    public function test_validation_on_rule_input(): void
    {
        $this->actingAs($this->primaryAdmin())
            ->post(route('seats.discounts.store'), ['name' => '', 'kind' => 'gift', 'eligibility' => 'x', 'value' => 150, 'academic_year_id' => 999999])
            ->assertSessionHasErrors(['name', 'kind', 'eligibility', 'academic_year_id'], null, 'm05');
    }

    public function test_approved_rule_is_replaced_by_a_new_version_not_edited(): void
    {
        $rule = $this->rule();
        $this->actingAs($this->primaryAdmin());

        $this->patch(route('seats.discounts.update', $rule), [
            'academic_year_id' => $rule->academic_year_id, 'name' => 'تغيير', 'kind' => 'percentage', 'eligibility' => 'staff',
        ])->assertSessionHasErrors(['rule'], null, 'm05');

        $this->post(route('seats.discounts.version', $rule))->assertSessionHasNoErrors('m05');
        $draft = DiscountRule::where('supersedes_id', $rule->id)->firstOrFail();
        $this->assertSame(2, $draft->version);

        $this->post(route('seats.discounts.approve', $draft))->assertSessionHasNoErrors('m05');
        $this->assertSame('superseded', $rule->fresh()->status);
        $this->assertSame('approved', $draft->fresh()->status);
    }

    public function test_link_verifies_eligibility_from_the_record(): void
    {
        $cap = $this->capacity();
        $admin = $this->primaryAdmin();
        $this->actingAs($admin);

        // موظف: إثبات خارجي → بانتظار إثبات.
        $staff = $this->rule(['eligibility' => 'staff']);
        $app = $this->application($cap);
        $this->post(route('seats.discounts.link'), ['discount_rule_id' => $staff->id, 'application_id' => $app->id])->assertSessionHasNoErrors('m05');
        $ent = DiscountEntitlement::where('discount_rule_id', $staff->id)->firstOrFail();
        $this->assertSame('pending_proof', $ent->status);

        // ربط مكرر ممنوع.
        $this->post(route('seats.discounts.link'), ['discount_rule_id' => $staff->id, 'application_id' => $app->id])->assertSessionHasErrors(['application_id'], null, 'm05');

        // الأخوة: أخ مسجّل بنفس رقم ولي الأمر → مطبق.
        $siblings = $this->rule(['eligibility' => 'siblings', 'eligibility_min_children' => 2, 'usage_limit' => 'per_family', 'usage_limit_count' => 2]);
        $this->application($cap, ['status' => 'enrolled', 'phone' => $app->phone]);
        $this->post(route('seats.discounts.link'), ['discount_rule_id' => $siblings->id, 'application_id' => $app->id])->assertSessionHasNoErrors('m05');
        $this->assertSame('applied', DiscountEntitlement::where('discount_rule_id', $siblings->id)->value('status'));

        // السداد المبكر: أُرسل بعد الموعد → غير مستحق.
        $early = $this->rule(['eligibility' => 'early_payment', 'eligibility_deadline' => now()->subDays(10)->toDateString(), 'usage_limit' => 'per_application']);
        AuditLog::create(['organization_id' => $app->organization_id, 'action' => 'application.status', 'module' => 'M04',
            'entity_type' => $app->getMorphClass(), 'entity_id' => (string) $app->id, 'old_values' => ['old' => 'draft', 'new' => 'submitted'], 'created_at' => now()]);
        $this->post(route('seats.discounts.link'), ['discount_rule_id' => $early->id, 'application_id' => $app->id])->assertSessionHasNoErrors('m05');
        $this->assertSame('not_eligible', DiscountEntitlement::where('discount_rule_id', $early->id)->value('status'));

        // الإثبات الموثق يحسم «بانتظار إثبات» مرة واحدة.
        $this->post(route('seats.discounts.resolve', $ent), ['status' => 'applied', 'note' => ''])->assertSessionHasErrors(['note'], null, 'm05');
        $this->post(route('seats.discounts.resolve', $ent), ['status' => 'applied', 'note' => 'خطاب جهة العمل رقم 55'])->assertSessionHasNoErrors('m05');
        $this->assertSame('applied', $ent->fresh()->status);
        $this->post(route('seats.discounts.resolve', $ent), ['status' => 'not_eligible', 'note' => 'تراجع'])->assertSessionHasErrors(['entitlement'], null, 'm05');

        $this->get(route('seats.index', ['tab' => 'discounts', 'year' => $cap->academic_year_id]))
            ->assertOk()->assertSee($app->reference)->assertSee(__('m05.discounts.ent_status.not_eligible'));
    }

    public function test_draft_rules_are_not_linked_and_limits_are_enforced(): void
    {
        $cap = $this->capacity();
        $this->actingAs($this->primaryAdmin());

        $draft = $this->rule(['status' => 'draft']);
        $this->post(route('seats.discounts.link'), ['discount_rule_id' => $draft->id, 'application_id' => $this->application($cap)->id])
            ->assertSessionHasErrors(['discount_rule_id'], null, 'm05');

        $limited = $this->rule(['usage_limit' => 'per_year', 'usage_limit_count' => 1]);
        $this->post(route('seats.discounts.link'), ['discount_rule_id' => $limited->id, 'application_id' => $this->application($cap)->id])->assertSessionHasNoErrors('m05');
        $this->post(route('seats.discounts.link'), ['discount_rule_id' => $limited->id, 'application_id' => $this->application($cap)->id])
            ->assertSessionHasErrors(['discount_rule_id'], null, 'm05');
        $this->assertSame(1, DiscountEntitlement::where('discount_rule_id', $limited->id)->count());

        // قاعدة فرع آخر لا تُربط بطلب هذا الفرع.
        $other = $this->rule(['branch_id' => $this->secondBranch()->id]);
        $this->post(route('seats.discounts.link'), ['discount_rule_id' => $other->id, 'application_id' => $this->application($cap)->id])
            ->assertSessionHasErrors(['application_id'], null, 'm05');
    }

    public function test_finance_permission_and_branch_scope(): void
    {
        $cap = $this->capacity(['branch_id' => $this->secondBranch()->id]);
        $rule = $this->rule();
        $app = $this->application($cap);

        $editor = $this->member(['m05.screen', 'm05.record']);
        $this->actingAs($editor)->post(route('seats.discounts.link'), ['discount_rule_id' => $rule->id, 'application_id' => $app->id])->assertForbidden();
        $draft = $this->rule(['status' => 'draft']);
        $this->actingAs($editor)->post(route('seats.discounts.approve', $draft))->assertForbidden();

        $scopedFinance = $this->member(['m05.screen', 'm05.finance.manage'], [$this->branch()->id]);
        $this->actingAs($scopedFinance)->post(route('seats.discounts.link'), ['discount_rule_id' => $rule->id, 'application_id' => $app->id])->assertForbidden();

        $this->actingAs($this->member(['m05.screen']))->post(route('seats.discounts.store'), [
            'academic_year_id' => $this->currentYear()->id, 'name' => 'x', 'kind' => 'fixed', 'eligibility' => 'staff',
        ])->assertForbidden();

        $this->assertSame(0, DiscountEntitlement::where('discount_rule_id', $rule->id)->count());
    }

    public function test_api_discounts(): void
    {
        $cap = $this->capacity();
        $app = $this->application($cap);
        $h = $this->admin();

        $id = $this->postJson('/api/v1/seats/discounts', [
            'academic_year_id' => $cap->academic_year_id, 'name' => 'API rule', 'kind' => 'percentage', 'value' => 5,
            'eligibility' => 'staff', 'usage_limit' => 'unlimited',
        ], $h)->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');

        $this->postJson('/api/v1/seats/discounts/entitlements', ['discount_rule_id' => $id, 'application_id' => $app->id], $h)
            ->assertStatus(409)->assertJsonPath('errors.0.code', DiscountService::NOT_APPROVED);
        $this->postJson("/api/v1/seats/discounts/{$id}/approve", [], $h)->assertOk()->assertJsonPath('data.status', 'approved');
        $ent = $this->postJson('/api/v1/seats/discounts/entitlements', ['discount_rule_id' => $id, 'application_id' => $app->id], $h)
            ->assertCreated()->assertJsonPath('data.status', 'pending_proof')->json('data.id');
        $this->postJson("/api/v1/seats/discounts/entitlements/{$ent}/resolve", ['status' => 'applied', 'note' => 'proof'], $h)
            ->assertOk()->assertJsonPath('data.status', 'applied');
        $this->getJson('/api/v1/seats/discounts?academic_year_id='.$cap->academic_year_id, $h)
            ->assertOk()->assertJsonPath('meta.impact_value', null)->assertJsonStructure(['data' => ['rules', 'entitlements']]);
    }
}
