<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\AuditLog;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M04 التقديم والقبول — القائمة، الملف، الحالة، القرار، المقابلات، المستندات. */
class ApplicationsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function superAdmin(): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
    }

    private function draftApplication(): Application
    {
        $lead = Opportunity::whereDoesntHave('applications')->firstOrFail();
        $year = AcademicYear::where('is_current', true)->firstOrFail();

        return Application::create([
            'organization_id' => $lead->organization_id,
            'opportunity_id' => $lead->id,
            'academic_year_id' => $year->id,
            'branch_id' => $lead->branch_id,
            'status' => 'draft',
            'grade' => $lead->grade,
            'first_name' => $lead->first_name,
            'last_name' => $lead->last_name,
            'phone' => $lead->phone,
            'guardian_name' => $lead->guardian_name,
            'assigned_to' => $lead->assigned_to,
            'last_activity_at' => now(),
        ]);
    }

    public function test_guests_are_redirected_to_login_on_applications(): void
    {
        $this->get('/applications')->assertRedirect('/login');
    }

    public function test_super_admin_can_view_list_and_profile(): void
    {
        $application = Application::firstOrFail();

        $this->actingAs($this->superAdmin())
            ->get(route('applications.index'))
            ->assertOk()
            ->assertSee('M04', false)
            ->assertSee($application->full_name);

        $this->get(route('applications.show', ['application' => $application, 'tab' => 'overview']))
            ->assertOk()
            ->assertSee($application->full_name)
            ->assertSee(__('messages.applications.tabs_profile.decision'));
    }

    public function test_store_requires_academic_year_before_any_save(): void
    {
        $lead = Opportunity::whereNotIn('status', ['enrolled', 'rejected'])->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->post(route('applications.store'), ['opportunity_id' => $lead->id])
            ->assertSessionHasErrors('academic_year_id');
    }

    public function test_store_creates_application_and_documents_and_audit_log(): void
    {
        $lead = Opportunity::whereDoesntHave('applications')->firstOrFail();
        $year = AcademicYear::where('is_current', true)->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->post(route('applications.store'), [
                'opportunity_id' => $lead->id,
                'academic_year_id' => $year->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $application = Application::where('opportunity_id', $lead->id)->where('academic_year_id', $year->id)->firstOrFail();
        $this->assertSame('draft', $application->status);
        $this->assertSame($lead->first_name, $application->first_name);

        $this->assertGreaterThan(0, $application->documents()->count());

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'application.created',
            'entity_type' => $application->getMorphClass(),
            'entity_id' => (string) $application->id,
            'module' => 'M04',
        ]);
    }

    public function test_one_application_per_opportunity_per_year(): void
    {
        $application = Application::firstOrFail();

        $this->actingAs($this->superAdmin())
            ->post(route('applications.store'), [
                'opportunity_id' => $application->opportunity_id,
                'academic_year_id' => $application->academic_year_id,
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('opportunity_id');

        $this->assertSame(
            1,
            Application::where('opportunity_id', $application->opportunity_id)
                ->where('academic_year_id', $application->academic_year_id)
                ->count()
        );
    }

    public function test_status_transition_follows_pipeline_and_logs(): void
    {
        $application = $this->draftApplication();

        $this->actingAs($this->superAdmin())
            ->patch(route('applications.status', $application), ['status' => 'submitted'])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertSame('submitted', $application->fresh()->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'application.status',
            'entity_type' => $application->getMorphClass(),
            'entity_id' => (string) $application->id,
            'module' => 'M04',
        ]);
    }

    public function test_enrolled_requires_decision_previous_stage(): void
    {
        $application = $this->draftApplication();

        $this->actingAs($this->superAdmin())
            ->patch(route('applications.status', $application), ['status' => 'enrolled'])
            ->assertRedirect()
            ->assertSessionHasErrors('status');

        $this->assertSame('draft', $application->fresh()->status);
    }

    public function test_terminal_status_cannot_regress(): void
    {
        $application = Application::where('status', 'enrolled')->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->patch(route('applications.status', $application), ['status' => 'interview'])
            ->assertRedirect()
            ->assertSessionHasErrors('status');

        $this->assertSame('enrolled', $application->fresh()->status);
    }

    public function test_decision_is_independent_of_documents_and_evaluation(): void
    {
        $application = Application::whereNotIn('status', ['enrolled', 'withdrawn'])->firstOrFail();

        $application->update(['status' => 'docs_review']);

        $this->actingAs($this->superAdmin())
            ->post(route('applications.decision', $application), ['decision_type' => 'accept'])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $application->refresh();
        $this->assertSame('decision', $application->status);
        $this->assertSame('accept', $application->decision_type);
        $this->assertNotNull($application->decided_at);
        $this->assertNotNull($application->seat_hold_until);
        $this->assertSame('decision', $application->opportunity->fresh()->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'application.decision',
            'entity_type' => $application->getMorphClass(),
            'entity_id' => (string) $application->id,
            'module' => 'M04',
        ]);
    }

    public function test_decision_rejects_invalid_type(): void
    {
        $application = Application::whereNull('decision_type')->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->post(route('applications.decision', $application), ['decision_type' => 'maybe'])
            ->assertRedirect()
            ->assertSessionHasErrors('decision_type');

        $this->assertNull($application->fresh()->decision_type);
    }

    public function test_document_status_update_is_audited(): void
    {
        $application = Application::firstOrFail();
        $document = $application->documents()->where('required', true)->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->patch(route('applications.documents.update', ['application' => $application, 'document' => $document]), [
                'status' => 'approved',
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertSame('approved', $document->fresh()->status);
        $this->assertNotNull($document->fresh()->approved_at);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'application.document',
            'module' => 'M04',
        ]);
    }

    public function test_scheduling_interview_moves_status_to_interview(): void
    {
        $application = $this->draftApplication();
        $application->update(['status' => 'submitted']);

        $this->actingAs($this->superAdmin())
            ->post(route('applications.interviews.store', $application), [
                'scheduled_at' => now()->addDays(2)->setTime(10, 0)->format('Y-m-d H:i'),
                'duration_minutes' => 30,
                'location' => 'مكتب القبول',
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertSame('interview', $application->fresh()->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'interview.scheduled',
            'module' => 'M04',
        ]);
    }

    public function test_lead_profile_application_tab_starts_new_application(): void
    {
        $lead = Opportunity::whereDoesntHave('applications')->firstOrFail();
        $year = AcademicYear::where('is_current', true)->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->get(route('leads.show', ['opportunity' => $lead, 'tab' => 'application']))
            ->assertOk()
            ->assertSee(__('messages.applications.form.title'))
            ->assertSee(__('messages.applications.form.lock'));

        $this->post(route('applications.store'), [
            'opportunity_id' => $lead->id,
            'academic_year_id' => $year->id,
        ])
            ->assertRedirect();

        $this->assertDatabaseHas('applications', [
            'opportunity_id' => $lead->id,
            'status' => 'draft',
        ]);
    }

    public function test_profile_is_denied_to_user_of_another_organization(): void
    {
        $otherOrg = Organization::create([
            'name' => 'منظمة أخرى',
            'slug' => 'other-apps-' . str()->random(6),
            'status' => 'active',
            'timezone' => 'Asia/Riyadh',
            'locale' => 'ar',
        ]);

        $otherUser = User::factory()->create([
            'organization_id' => $otherOrg->id,
            'is_active' => true,
        ]);

        $application = Application::firstOrFail();

        $this->actingAs($otherUser)
            ->get(route('applications.show', $application))
            ->assertStatus(403);
    }
}