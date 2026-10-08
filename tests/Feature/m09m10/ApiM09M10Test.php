<?php

namespace Tests\Feature\m09m10;

use App\Models\Branch;
use App\Models\Invoice;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\TeamInvitation;
use App\Models\User;

/** /api/v1 لشاشات M09/M10 الجديدة: نفس القواعد والصلاحيات وعزل المؤسسة. */
class ApiM09M10Test extends M09M10TestCase
{
    public function test_directory_lists_members_and_invitations_with_counts(): void
    {
        $headers = $this->admin();
        $this->postJson('/api/v1/team/invitations', [
            'name' => 'مدعو', 'email' => 'api.invite@example.test',
            'role_id' => Role::where('key', 'acceptance-coordinator')->whereNotNull('organization_id')->value('id'),
            'all_branches' => true,
        ], $headers)->assertCreated()
            ->assertJsonPath('meta.accept_url_shown_once', true)
            ->assertJsonPath('data.status', 'pending');

        $this->getJson('/api/v1/team/directory?status=invited', $headers)
            ->assertOk()
            ->assertJsonPath('data.rows.0.email', 'api.invite@example.test')
            ->assertJsonPath('data.rows.0.status', 'invited')
            ->assertJsonPath('data.counts.invited', 1);

        $this->getJson('/api/v1/team/directory?status=bogus', $headers)->assertStatus(422);
    }

    public function test_member_status_requires_management_permission(): void
    {
        $member = User::where('email', 'registrar@example.test')->firstOrFail();
        $viewer = $this->member(['m09.screen']);
        $viewer->update(['password' => 'password']);

        $this->postJson("/api/v1/team/members/{$member->id}/status/suspend", [], $this->tokenFor($viewer))
            ->assertForbidden()->assertJsonPath('meta.required_permission', 'm09.members.manage');

        $this->postJson("/api/v1/team/members/{$member->id}/status/revoke", [], $this->admin())->assertStatus(422);
        $this->postJson("/api/v1/team/members/{$member->id}/status/suspend", ['reason' => 'x'], $this->admin())
            ->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->postJson("/api/v1/team/members/{$member->id}/status/suspend", [], $this->admin())->assertStatus(409);

        $this->getJson("/api/v1/team/members/{$member->id}/open-work", $this->admin())->assertOk()->assertJsonStructure(['data' => ['opportunities', 'tasks', 'inquiries', 'visits', 'total', 'history']]);
    }

    public function test_rival_member_is_not_found(): void
    {
        $rival = $this->member(['m09.screen'], null, $this->otherOrg());

        $this->postJson("/api/v1/team/members/{$rival->id}/status/suspend", [], $this->admin())->assertNotFound();
        $this->assertTrue($rival->fresh()->is_active);
    }

    public function test_role_impact_and_simulation(): void
    {
        $role = Role::where('key', 'acceptance-coordinator')->whereNotNull('organization_id')->firstOrFail();
        $nk = Branch::where('code', 'NK')->value('id');

        $this->postJson("/api/v1/team/roles/{$role->id}/impact", ['permissions' => ['m01.screen']], $this->admin())
            ->assertOk()->assertJsonPath('data.affected_count', 1);

        $this->getJson("/api/v1/team/roles/{$role->id}/simulate?branch_id={$nk}", $this->admin())
            ->assertOk()
            ->assertJsonPath('data.rows.0.key', 'visible_leads')
            ->assertJsonPath('data.rows.0.allowed', true)
            ->assertJsonPath('data.rows.3.allowed', false);

        $rivalBranch = Branch::create(['organization_id' => $this->otherOrg()->id, 'name' => 'R', 'code' => 'RX']);
        $this->getJson("/api/v1/team/roles/{$role->id}/simulate?branch_id={$rivalBranch->id}", $this->admin())->assertStatus(422);
    }

    public function test_audit_endpoint_is_paginated_and_needs_audit_delegation(): void
    {
        $this->getJson('/api/v1/team/audit?per_page=5', $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.pagination.per_page', 5)
            ->assertJsonStructure(['data' => [['action', 'action_label', 'change', 'reason']]]);

        $viewer = $this->member(['m09.screen']);
        $viewer->update(['password' => 'password']);
        $this->getJson('/api/v1/team/audit', $this->tokenFor($viewer))->assertForbidden()->assertJsonPath('meta.required_permission', 'm09.audit.view');
        $this->getJson('/api/v1/team?tab=audit', $this->tokenFor($viewer))->assertForbidden();
        $this->getJson('/api/v1/team?tab=members', $this->tokenFor($viewer))->assertOk();
    }

    public function test_fine_grained_manage_key_allows_existing_api_writes_like_the_web(): void
    {
        $manager = $this->member(['m09.screen', 'm09.roles.manage']);

        $this->postJson('/api/v1/team/roles', ['name' => 'Desk'], $this->tokenFor($manager))->assertCreated();
        $this->postJson('/api/v1/team/members', ['name' => 'X', 'email' => 'x-api@example.test'], $this->tokenFor($manager))
            ->assertForbidden()->assertJsonPath('meta.required_permission', 'm09.record');
    }

    public function test_plan_change_flow_and_finance_gate(): void
    {
        $enterprise = SubscriptionPlan::where('key', 'enterprise')->firstOrFail();

        $this->getJson("/api/v1/subscription/plans/{$enterprise->id}/preview?period=monthly", $this->admin())
            ->assertOk()->assertJsonPath('data.effective_policy', null)->assertJsonPath('data.can_confirm', true);

        $requester = $this->member(['m10.screen']);
        $requester->update(['password' => 'password']);
        $headers = $this->tokenFor($requester);

        $id = $this->postJson('/api/v1/subscription/change-requests', ['plan_id' => $enterprise->id, 'period' => 'monthly'], $headers)
            ->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');

        $this->postJson("/api/v1/subscription/change-requests/{$id}/approve", [], $headers)->assertForbidden();
        $this->putJson('/api/v1/subscription/renewal', ['auto_renew' => false], $headers)->assertForbidden();

        $this->postJson("/api/v1/subscription/change-requests/{$id}/approve", [], $this->admin())
            ->assertOk()->assertJsonPath('data.status', 'applied');
        $this->getJson('/api/v1/subscription/change-requests', $this->admin())->assertOk()->assertJsonPath('data.requests.0.id', $id);
    }

    public function test_invoice_detail_payment_and_transactions(): void
    {
        $invoice = Invoice::where('organization_id', $this->primaryOrg()->id)->where('status', 'pending')->firstOrFail();

        $this->getJson("/api/v1/subscription/invoices/{$invoice->id}/detail", $this->admin())
            ->assertOk()->assertJsonPath('data.taxes', null)->assertJsonPath('data.pdf_available', false);

        $txnId = $this->postJson("/api/v1/subscription/invoices/{$invoice->id}/payments", ['reference' => 'WIRE-77'], $this->admin())
            ->assertCreated()->assertJsonPath('data.status', 'confirmed')->json('data.id');

        $this->postJson("/api/v1/subscription/invoices/{$invoice->id}/payments", ['reference' => 'WIRE-78'], $this->admin())->assertStatus(409);

        $this->getJson('/api/v1/subscription/transactions', $this->admin())
            ->assertOk()->assertJsonPath('data.gateway.connected', false)->assertJsonPath('data.transactions.0.external_id', 'WIRE-77');

        // معاملة مؤكدة ليست فاشلة: لا إعادة محاولة.
        $this->postJson("/api/v1/subscription/transactions/{$txnId}/retry", [], $this->admin())->assertStatus(409);

        $rivalInvoice = Invoice::create(['organization_id' => $this->otherOrg()->id, 'number' => 'R-1', 'status' => 'pending', 'amount' => 1, 'currency' => 'EGP']);
        $this->getJson("/api/v1/subscription/invoices/{$rivalInvoice->id}/detail", $this->admin())->assertNotFound();
    }
}
