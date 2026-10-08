<?php

namespace Tests\Feature\m09m10;

use App\Models\AdsCampaign;
use App\Models\Invoice;
use App\Models\PaymentTransaction;
use App\Models\Subscription;
use App\Models\SubscriptionChangeRequest;
use App\Models\SubscriptionPlan;
use App\Services\Billing\PaymentService;

/** M10 S01–S05 (ص 57–61): الاشتراك، الاستخدام، الخطط والتغيير، الفواتير، الدفع والمعاملات. */
class BillingScreensTest extends M09M10TestCase
{
    private function live(): Subscription
    {
        return Subscription::where('organization_id', $this->primaryOrg()->id)->where('status', 'active')->latest('id')->firstOrFail();
    }

    public function test_current_subscription_screen_reads_the_plan_definition(): void
    {
        $sub = $this->live();

        $this->actingAs($this->superAdmin())->get(route('subscription.index'))
            ->assertOk()
            ->assertSee($sub->plan->name)
            ->assertSee(__('m09m10.billing.separation_strip'))
            ->assertSee(implode(' · ', $sub->plan->features))
            ->assertSee(__('m09m10.subscription.side.expiry_read_v'));
    }

    public function test_usage_shows_only_limited_features_with_numbers(): void
    {
        $this->live()->plan->update(['max_leads' => null]);
        $limitsBefore = \App\Models\SubscriptionLimit::count();

        $this->actingAs($this->superAdmin())->get(route('subscription.index', ['tab' => 'limits']))
            ->assertOk()
            ->assertSee(__('m09m10.usage.title'))
            ->assertSee(__('messages.subscription.usage_labels.users'))
            ->assertSee(__('m09m10.usage.unlimited_note', ['items' => __('messages.subscription.usage_labels.leads')]))
            ->assertSee(__('m09m10.usage.side.at_v'));

        $this->assertSame($limitsBefore, \App\Models\SubscriptionLimit::count(), 'reading usage writes nothing');
    }

    public function test_renewal_is_a_financial_action(): void
    {
        $viewer = $this->member(['m10.screen']);
        $this->actingAs($viewer)->post(route('subscription.renewal'), ['auto_renew' => 0])->assertForbidden();
        $this->assertTrue($this->live()->auto_renew);

        $this->actingAs($this->superAdmin())->post(route('subscription.renewal'), ['auto_renew' => 0])->assertSessionHas('sf_toast');
        $this->assertFalse($this->live()->auto_renew);
        $this->assertDatabaseHas('audit_logs', ['action' => 'billing.renewal_updated']);

        $this->actingAs($this->superAdmin())->post(route('subscription.renewal'), ['auto_renew' => 'maybe'])->assertSessionHasErrors('auto_renew');
    }

    public function test_plan_preview_shows_effect_before_any_change(): void
    {
        $enterprise = SubscriptionPlan::where('key', 'enterprise')->firstOrFail();
        $before = $this->live()->plan_id;

        $this->actingAs($this->superAdmin())->get(route('subscription.index', ['tab' => 'plans', 'preview' => $enterprise->id, 'period' => 'monthly']))
            ->assertOk()
            ->assertSee(__('m09m10.plans.preview_title'))
            ->assertSee(__('m09m10.plans.effective_pending'))
            ->assertSee(__('m09m10.plans.cost_pending'))
            ->assertSee('واجهة برمجية مخصصة')
            ->assertSee(__('m09m10.plans.confirm_apply'));

        $this->assertSame($before, $this->live()->plan_id, 'preview writes nothing');
    }

    public function test_request_from_non_finance_stays_pending_until_approved(): void
    {
        $requester = $this->member(['m10.screen']);
        $enterprise = SubscriptionPlan::where('key', 'enterprise')->firstOrFail();
        $before = $this->live()->plan_id;

        $this->actingAs($requester)->post(route('subscription.change_requests.store'), ['plan_id' => $enterprise->id, 'period' => 'monthly', 'note' => 'نحتاج فروعاً أكثر'])
            ->assertRedirect(route('subscription.index', ['tab' => 'plans']));

        $request = SubscriptionChangeRequest::firstOrFail();
        $this->assertSame('pending', $request->status);
        $this->assertSame($before, $this->live()->plan_id);

        // طلب ثانٍ أثناء وجود معلق مرفوض.
        $this->actingAs($requester)->post(route('subscription.change_requests.store'), ['plan_id' => SubscriptionPlan::where('key', 'starter')->value('id'), 'period' => 'monthly'])
            ->assertSessionHasErrors('plan_form');

        // غير المفوض لا يعتمد.
        $this->actingAs($requester)->post(route('subscription.change_requests.decide', [$request, 'approve']))->assertForbidden();

        $this->actingAs($this->superAdmin())->post(route('subscription.change_requests.decide', [$request, 'approve']))->assertSessionHas('sf_toast');
        $this->assertSame('applied', $request->fresh()->status);
        $this->assertSame($enterprise->id, $this->live()->plan_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'billing.change_applied']);
    }

    public function test_finance_confirmation_applies_immediately_and_reject_needs_reason(): void
    {
        $starter = SubscriptionPlan::where('key', 'starter')->firstOrFail();
        $current = $this->live();

        $this->actingAs($this->superAdmin())->post(route('subscription.change_requests.store'), ['plan_id' => $current->plan_id, 'period' => $current->period])
            ->assertSessionHasErrors('plan_form');

        $requester = $this->member(['m10.screen']);
        $this->actingAs($requester)->post(route('subscription.change_requests.store'), ['plan_id' => $starter->id, 'period' => 'monthly']);
        $request = SubscriptionChangeRequest::firstOrFail();

        $this->actingAs($this->superAdmin())->post(route('subscription.change_requests.decide', [$request, 'reject']), [])->assertSessionHasErrors('reason');
        $this->actingAs($this->superAdmin())->post(route('subscription.change_requests.decide', [$request, 'reject']), ['reason' => 'خارج الميزانية'])->assertSessionHas('sf_toast');
        $this->assertSame('rejected', $request->fresh()->status);

        $this->actingAs($this->superAdmin())->post(route('subscription.change_requests.store'), ['plan_id' => $starter->id, 'period' => 'monthly'])->assertSessionHas('sf_toast');
        $this->assertSame($starter->id, $this->live()->plan_id);
        $this->assertSame('applied', SubscriptionChangeRequest::latest('id')->value('status'));
    }

    public function test_invoices_show_real_items_status_and_disabled_pdf(): void
    {
        $paid = Invoice::where('number', 'INV-DEMO-0001')->firstOrFail();
        $campaign = AdsCampaign::where('organization_id', $this->primaryOrg()->id)->firstOrFail();
        $campaignInvoice = Invoice::create(['organization_id' => $this->primaryOrg()->id, 'number' => 'ADS-TEST-1', 'status' => 'pending', 'amount' => 500, 'currency' => 'EGP', 'issued_at' => now()->subDays(20), 'due_at' => now()->subDay()]);
        $campaign->forceFill(['invoice_id' => $campaignInvoice->id, 'paid_amount' => 500])->save();

        $this->actingAs($this->superAdmin())->get(route('subscription.index', ['tab' => 'invoices', 'invoice' => $campaignInvoice->id]))
            ->assertOk()
            ->assertSee('INV-DEMO-0001')
            ->assertSee(__('m09m10.invoices.statuses.paid'))
            ->assertSee(__('m09m10.invoices.statuses.overdue'))
            ->assertSee(__('m09m10.invoices.item_campaign', ['name' => $campaign->name]))
            ->assertSee(__('m09m10.invoices.taxes_pending'))
            ->assertSee(__('m09m10.invoices.pdf_unavailable'));

        $this->actingAs($this->superAdmin())->get(route('subscription.invoices.show', $paid))->assertOk()->assertSee('INV-DEMO-0001');

        $rival = $this->member(['m10.screen'], null, $this->otherOrg());
        $this->actingAs($rival)->get(route('subscription.invoices.show', $paid))->assertForbidden();
    }

    public function test_invoice_export_requires_export_permission(): void
    {
        $this->actingAs($this->member(['m10.screen']))->get(route('subscription.invoices.export'))->assertForbidden();

        $response = $this->actingAs($this->member(['m10.screen', 'm10.export']))->get(route('subscription.invoices.export'));
        $response->assertOk();
        $this->assertStringContainsString('INV-DEMO-0001', $response->streamedContent());
        $this->assertDatabaseHas('audit_logs', ['action' => 'billing.invoices_exported']);
    }

    public function test_external_payment_is_recorded_with_reference_once(): void
    {
        $pending = Invoice::where('organization_id', $this->primaryOrg()->id)->where('status', 'pending')->firstOrFail();

        $this->actingAs($this->member(['m10.screen']))->post(route('subscription.invoices.record_payment', $pending), ['reference' => 'BANK-1'])->assertForbidden();

        $this->actingAs($this->superAdmin())->post(route('subscription.invoices.record_payment', $pending), ['reference' => 'bad ref <script>'])->assertSessionHasErrors('reference');

        $this->actingAs($this->superAdmin())->post(route('subscription.invoices.record_payment', $pending), ['reference' => 'BANK-1'])->assertSessionHas('sf_toast');
        $this->assertSame('paid', $pending->fresh()->status);
        $txn = PaymentTransaction::where('external_id', 'BANK-1')->firstOrFail();
        $this->assertSame('confirmed', $txn->status);
        $this->assertSame('manual', $txn->provider);

        $other = Invoice::create(['organization_id' => $this->primaryOrg()->id, 'number' => 'INV-X-2', 'status' => 'pending', 'amount' => 10, 'currency' => 'EGP']);
        $this->actingAs($this->superAdmin())->post(route('subscription.invoices.record_payment', $other), ['reference' => 'BANK-1'])->assertSessionHasErrors('reference');
        $this->assertSame('pending', $other->fresh()->status);

        $this->actingAs($this->superAdmin())->post(route('subscription.invoices.record_payment', $pending), ['reference' => 'BANK-2'])->assertSessionHasErrors('invoice');

        $this->actingAs($this->superAdmin())->get(route('subscription.index', ['tab' => 'payments']))
            ->assertOk()->assertSee('BANK-1')->assertSee(__('m09m10.payments.statuses.confirmed_manual'))
            ->assertSee(__('m09m10.billing.gateway_not_connected'));
    }

    public function test_provider_events_are_idempotent_and_final_states_hold(): void
    {
        $service = app(PaymentService::class);
        $orgId = $this->primaryOrg()->id;
        $invoice = Invoice::where('organization_id', $orgId)->where('status', 'pending')->firstOrFail();
        $event = ['provider' => 'acme', 'external_id' => 'TXN-1', 'status' => 'confirmed', 'amount' => 1499, 'currency' => 'EGP', 'invoice_id' => $invoice->id];

        $service->recordProviderEvent($orgId, ['status' => 'pending'] + $event);
        $first = $service->recordProviderEvent($orgId, $event);
        $again = $service->recordProviderEvent($orgId, $event);

        $this->assertSame($first->id, $again->id);
        $this->assertSame(1, PaymentTransaction::where('external_id', 'TXN-1')->count());
        $this->assertSame('paid', $invoice->fresh()->status);

        $this->expectException(\App\Exceptions\DomainRuleViolation::class);
        $service->recordProviderEvent($orgId, ['status' => 'failed'] + $event);
    }

    public function test_retry_needs_a_connected_gateway_and_creates_nothing_otherwise(): void
    {
        $orgId = $this->primaryOrg()->id;
        $invoice = Invoice::where('organization_id', $orgId)->where('status', 'pending')->firstOrFail();
        $failed = app(PaymentService::class)->recordProviderEvent($orgId, ['provider' => 'acme', 'external_id' => 'TXN-F', 'status' => 'failed', 'failure_reason' => 'رُفضت البطاقة', 'amount' => 1, 'currency' => 'EGP', 'invoice_id' => $invoice->id]);

        $this->actingAs($this->superAdmin())->post(route('subscription.transactions.retry', $failed))->assertSessionHasErrors('payment');
        $this->assertSame(1, PaymentTransaction::count());

        $this->actingAs($this->superAdmin())->get(route('subscription.index', ['tab' => 'payments']))
            ->assertSee(__('m09m10.payments.failed_reason', ['reason' => 'رُفضت البطاقة']));
    }
}
