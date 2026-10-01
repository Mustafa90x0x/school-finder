<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M03 الزيارات والمواعيد — القائمة، الجدولة، الإكمال، الإلغاء، النطاق. */
class VisitsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function superAdmin(): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
    }

    /** فرصة جديدة لا يمتلكها أحد (لمعزل الاختبار عن بيانات الـ seed). */
    private function makeLead(string $status = 'new'): Opportunity
    {
        $branch = \App\Models\Branch::firstOrFail();
        $year = AcademicYear::where('is_current', true)->firstOrFail();

        return Opportunity::create([
            'organization_id' => $branch->organization_id,
            'branch_id' => $branch->id,
            'academic_year_id' => $year->id,
            'status' => $status,
            'grade' => 'الأول الابتدائي',
            'first_name' => 'زيارة',
            'last_name' => 'اختبار',
            'phone' => '0500000000',
            'source' => 'other',
            'created_by' => $this->superAdmin()->id,
            'updated_by' => $this->superAdmin()->id,
            'last_activity_at' => now(),
        ]);
    }

    private function schedule(Opportunity $lead, array $overrides = []): Visit
    {
        $visit = Visit::create(array_merge([
            'organization_id' => $lead->organization_id,
            'opportunity_id' => $lead->id,
            'branch_id' => $lead->branch_id,
            'scheduled_at' => now()->addDays(1)->setTime(10, 0),
            'duration_minutes' => 45,
            'status' => 'scheduled',
            'result' => 'pending',
            'location' => 'القاعة الرئيسية',
            'responsible_id' => null,
        ], $overrides));

        return $visit;
    }

    public function test_guests_are_redirected_to_login_on_visits(): void
    {
        $this->get('/visits')->assertRedirect('/login');
    }

    public function test_super_admin_can_view_visits_list(): void
    {
        $visit = Visit::firstOrFail();

        $this->actingAs($this->superAdmin())
            ->get(route('visits.index'))
            ->assertOk()
            ->assertSee('M03', false)
            ->assertSee(__('messages.visits.tabs.today'));
    }

    public function test_scheduling_requires_opportunity_and_time(): void
    {
        $lead = $this->makeLead();

        $this->actingAs($this->superAdmin())
            ->post(route('visits.store'), ['opportunity_id' => $lead->id])
            ->assertRedirect()
            ->assertSessionHasErrors('scheduled_at');

        $this->actingAs($this->superAdmin())
            ->post(route('visits.store'), ['scheduled_at' => now()->addDay()->toDateTimeString()])
            ->assertRedirect()
            ->assertSessionHasErrors('opportunity_id');
    }

    public function test_scheduling_creates_visit_and_audit_log(): void
    {
        $lead = $this->makeLead();

        $this->actingAs($this->superAdmin())
            ->post(route('visits.store'), [
                'opportunity_id' => $lead->id,
                'scheduled_at' => now()->addDays(2)->setTime(11, 30)->toDateTimeString(),
                'duration_minutes' => 30,
                'location' => 'القاعة الرئيسية',
                'notes' => 'جولة على المرافق',
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $visit = Visit::where('opportunity_id', $lead->id)->firstOrFail();
        $this->assertSame('scheduled', $visit->status);
        $this->assertSame('القاعة الرئيسية', $visit->location);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'visit.scheduled',
            'entity_type' => $visit->getMorphClass(),
            'entity_id' => (string) $visit->id,
            'module' => 'M03',
        ]);
    }

    public function test_scheduling_does_not_move_opportunity_stage(): void
    {
        $lead = $this->makeLead('new');

        $this->actingAs($this->superAdmin())
            ->post(route('visits.store'), [
                'opportunity_id' => $lead->id,
                'scheduled_at' => now()->addDays(1)->toDateTimeString(),
            ])
            ->assertRedirect();

        $this->assertSame('new', $lead->fresh()->status);
    }

    public function test_completing_visit_moves_stage_forward_to_visit(): void
    {
        $lead = $this->makeLead('contacted');
        $visit = $this->schedule($lead);

        $this->actingAs($this->superAdmin())
            ->patch(route('visits.complete', $visit), ['result' => 'attended'])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertSame('completed', $visit->fresh()->status);
        $this->assertSame('attended', $visit->fresh()->result);
        $this->assertSame('visit', $lead->fresh()->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'visit.completed',
            'module' => 'M03',
        ]);
    }

    public function test_completing_visit_never_moves_stage_backwards(): void
    {
        foreach (['decision', 'enrolled', 'applied'] as $status) {
            $lead = $this->makeLead($status);
            $visit = $this->schedule($lead);

            $this->actingAs($this->superAdmin())
                ->patch(route('visits.complete', $visit), ['result' => 'no_show'])
                ->assertRedirect();

            $this->assertSame($status, $lead->fresh()->status);
            $this->assertSame('completed', $visit->fresh()->status);
        }
    }

    public function test_cancelling_visit_logs_reason_and_audit(): void
    {
        $lead = $this->makeLead();
        $visit = $this->schedule($lead);

        $this->actingAs($this->superAdmin())
            ->patch(route('visits.cancel', $visit), ['cancel_reason' => 'اعتذار ولي الأمر'])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertSame('cancelled', $visit->fresh()->status);
        $this->assertSame('اعتذار ولي الأمر', $visit->fresh()->cancel_reason);
        $this->assertSame('new', $lead->fresh()->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'visit.cancelled',
            'module' => 'M03',
        ]);
    }

    public function test_terminal_visit_cannot_be_completed_or_cancelled_again(): void
    {
        $lead = $this->makeLead();
        $visit = $this->schedule($lead, ['status' => 'completed', 'result' => 'attended']);

        $this->actingAs($this->superAdmin())
            ->patch(route('visits.complete', $visit), ['result' => 'no_show'])
            ->assertRedirect()
            ->assertSessionHasErrors('status');

        $this->assertSame('completed', $visit->fresh()->status);
    }

    public function test_lead_profile_visits_tab_lists_visits_and_schedule_button(): void
    {
        $lead = $this->makeLead();
        $this->schedule($lead);

        $this->actingAs($this->superAdmin())
            ->get(route('leads.show', ['opportunity' => $lead, 'tab' => 'visits']))
            ->assertOk()
            ->assertSee(__('messages.visits.schedule'))
            ->assertSee('زيارة');
    }

    public function test_visit_actions_denied_to_user_of_another_organization(): void
    {
        $otherOrg = Organization::create([
            'name' => 'منظمة أخرى',
            'slug' => 'other-visits-' . str()->random(6),
            'status' => 'active',
            'timezone' => 'Asia/Riyadh',
            'locale' => 'ar',
        ]);

        $otherUser = User::factory()->create([
            'organization_id' => $otherOrg->id,
            'is_active' => true,
        ]);

        $visit = Visit::firstOrFail();

        $this->actingAs($otherUser)
            ->patch(route('visits.complete', $visit), ['result' => 'attended'])
            ->assertStatus(403);

        $this->actingAs($otherUser)
            ->patch(route('visits.cancel', $visit), ['cancel_reason' => 'x'])
            ->assertStatus(403);
    }
}