<?php

namespace Tests\Feature\m01m02;

use App\Models\Branch;
use App\Models\OpportunityCall;
use App\Services\OpportunityService;
use Tests\Feature\Api\ApiTestCase;

/** m01m02 — «تسجيل مكالمة» و«تعديل» بطاقات نظرة عامة في ملف العميل (لوحة التصميم ص 7–8): ويب + /api/v1. */
class LeadCallsAndProfileTest extends ApiTestCase
{
    private function secondBranch(): Branch
    {
        return Branch::where('organization_id', $this->primaryOrg()->id)->orderBy('id')->skip(1)->firstOrFail();
    }

    public function test_web_logs_a_call_and_it_appears_in_activity_and_journey(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->freshOpportunity();

        $this->actingAs($admin)->post(route('leads.calls.store', $lead), [
            'direction' => 'out', 'connected' => '1', 'duration_minutes' => 4, 'summary' => 'طلبت زيارة',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $call = OpportunityCall::where('opportunity_id', $lead->id)->firstOrFail();
        $this->assertSame($admin->id, (int) $call->created_by);
        $this->assertTrue($call->connected);
        $this->assertDatabaseHas('audit_logs', ['action' => 'opportunity.call_logged', 'module' => 'M02']);
        // المكالمة لا تغيّر المرحلة.
        $this->assertSame('new', $lead->fresh()->crm_stage);

        $this->get(route('leads.show', ['opportunity' => $lead, 'tab' => 'activity']))->assertOk()
            ->assertSee('طلبت زيارة')
            ->assertSee(trans_choice('m01m02.calls.minutes', 4, ['count' => 4]));
        $this->get(route('leads.show', ['opportunity' => $lead, 'tab' => 'activity', 'type' => 'note']))->assertOk()
            ->assertDontSee('طلبت زيارة');
        $this->get(route('leads.show', $lead))->assertOk()
            ->assertSee(trans_choice('m01m02.calls.count', 1, ['count' => 1]));
    }

    public function test_call_validation_closed_lead_and_permissions(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->freshOpportunity();

        $this->actingAs($admin)->post(route('leads.calls.store', $lead), ['direction' => 'sideways', 'connected' => '1'])
            ->assertSessionHasErrors(['direction'], null, 'm02');
        $this->post(route('leads.calls.store', $lead), ['direction' => 'out', 'connected' => '1', 'called_at' => now()->addDay()->format('Y-m-d H:i')])
            ->assertSessionHasErrors(['called_at'], null, 'm02');

        app(OpportunityService::class)->close($admin, $lead, 'لا مقعد');
        $this->post(route('leads.calls.store', $lead->fresh()), ['direction' => 'out', 'connected' => '1'])
            ->assertSessionHasErrors(['opportunity_id'], null, 'm02');
        $this->assertSame(0, OpportunityCall::where('opportunity_id', $lead->id)->count());

        $viewer = $this->branchScopedUser([$this->branch()->id], ['m02.screen']);
        $open = $this->freshOpportunity();
        $this->actingAs($viewer)->post(route('leads.calls.store', $open), ['direction' => 'out', 'connected' => '1'])->assertForbidden();

        $outside = $this->freshOpportunity(attrs: ['branch_id' => $this->secondBranch()->id]);
        $this->actingAs($viewer)->post(route('leads.calls.store', $outside), ['direction' => 'out', 'connected' => '1'])->assertForbidden();
        $this->assertSame(0, OpportunityCall::count());
    }

    public function test_api_calls_index_store_and_scope(): void
    {
        $headers = $this->admin();
        $lead = $this->freshOpportunity();

        $this->postJson("/api/v1/leads/{$lead->id}/calls", ['direction' => 'in', 'connected' => false], $headers)
            ->assertCreated()->assertJsonPath('data.direction', 'in')->assertJsonPath('data.connected', false);
        $this->getJson("/api/v1/leads/{$lead->id}/calls", $headers)->assertOk()->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/leads/{$lead->id}/calls", ['connected' => true], $headers)->assertStatus(422);

        $rival = $this->rivalTenant();
        $this->getJson("/api/v1/leads/{$lead->id}/calls", $this->tokenFor($rival['user']))->assertNotFound();
        $this->postJson("/api/v1/leads/{$lead->id}/calls", ['direction' => 'out', 'connected' => true], $this->tokenFor($rival['user']))->assertNotFound();

        $viewer = $this->branchScopedUser([$this->branch()->id], ['m02.screen']);
        $this->getJson("/api/v1/leads/{$lead->id}/calls", $this->tokenFor($viewer))->assertOk();
        $this->postJson("/api/v1/leads/{$lead->id}/calls", ['direction' => 'out', 'connected' => true], $this->tokenFor($viewer))->assertForbidden();

        app(OpportunityService::class)->close($this->primaryAdmin(), $lead, 'سبب');
        $this->postJson("/api/v1/leads/{$lead->id}/calls", ['direction' => 'out', 'connected' => true], $headers)
            ->assertStatus(409)->assertJsonPath('errors.0.code', 'opportunity_closed');
    }

    public function test_profile_sections_update_only_their_fields(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->freshOpportunity();
        $phone = $lead->phone;

        $this->actingAs($admin)->patch(route('leads.profile.update', [$lead, 'guardian']), [
            'guardian_name' => 'منى الشريف', 'guardian_relation' => 'أم', 'phone' => $phone, 'preferred_language' => 'العربية',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('العربية', $lead->fresh()->preferred_language);
        $this->assertDatabaseHas('audit_logs', ['action' => 'opportunity.updated']);

        $this->patch(route('leads.profile.update', [$lead, 'interest']), ['interests' => 'نقل مدرسي', 'grade' => 'KG2'])->assertSessionHasNoErrors();
        $fresh = $lead->fresh();
        $this->assertSame('نقل مدرسي', $fresh->interests);
        $this->assertSame('منى الشريف', $fresh->guardian_name);

        $this->patch(route('leads.profile.update', [$lead, 'child']), ['first_name' => ''])->assertSessionHasErrors(['first_name'], null, 'm02');
        $rival = $this->rivalTenant();
        $this->patch(route('leads.profile.update', [$lead, 'interest']), ['academic_year_id' => $rival['year']->id])->assertSessionHasErrors(['academic_year_id'], null, 'm02');
        $this->patch('/leads/'.$lead->id.'/profile/billing', [])->assertNotFound();

        $this->get(route('leads.show', $lead))->assertOk()->assertSee('العربية')->assertSee('نقل مدرسي');

        $viewer = $this->branchScopedUser([$this->branch()->id], ['m02.screen']);
        $this->actingAs($viewer)->patch(route('leads.profile.update', [$lead, 'interest']), ['interests' => 'x'])->assertForbidden();
        $this->assertSame('نقل مدرسي', $lead->fresh()->interests);

        // الحقلان الجديدان على /api/v1 (إضافة لا تغيّر الحقول القائمة).
        $this->patchJson("/api/v1/leads/{$lead->id}", ['preferred_language' => 'English'], $this->admin())
            ->assertOk()->assertJsonPath('data.preferred_language', 'English')->assertJsonPath('data.interests', 'نقل مدرسي');
    }
}
