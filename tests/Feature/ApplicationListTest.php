<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Branch;
use App\Models\Opportunity;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use App\Services\ApplicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M04 S01 — قائمة الطلبات: شريط الحالات، الأعمدة المشتقة، المرشحات، التصدير. */
class ApplicationListTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function admin(): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
    }

    private function application(array $overrides = [], array $docs = []): Application
    {
        $admin = $this->admin();
        $branch = Branch::where('organization_id', $admin->organization_id)->firstOrFail();
        $year = AcademicYear::where('organization_id', $admin->organization_id)->value('id');
        $lead = Opportunity::create([
            'organization_id' => $admin->organization_id, 'branch_id' => $branch->id, 'academic_year_id' => $year,
            'status' => 'applied', 'grade' => 'KG2', 'first_name' => 'جنى', 'last_name' => 'النجار', 'phone' => '0100'.random_int(1000000, 9999999),
            'source' => 'phone', 'guardian_name' => 'طارق النجار',
        ]);
        $a = Application::create([
            'organization_id' => $admin->organization_id, 'opportunity_id' => $lead->id, 'branch_id' => $branch->id, 'academic_year_id' => $year,
            'status' => 'submitted', 'grade' => 'KG2', 'first_name' => 'جنى', 'last_name' => 'النجار', 'guardian_name' => 'طارق النجار',
            ...$overrides,
        ]);
        foreach ($docs as $i => [$name, $status]) {
            ApplicationDocument::create(['organization_id' => $admin->organization_id, 'application_id' => $a->id, 'key' => 'd'.$i, 'name' => $name, 'required' => true, 'status' => $status]);
        }

        return $a->load(['documents', 'interviews', 'opportunity']);
    }

    public function test_list_renders_status_bar_filters_and_derived_columns(): void
    {
        $a = $this->application([], [['شهادة الميلاد', 'missing']]);

        $this->actingAs($this->admin())
            ->get(route('applications.index'))
            ->assertOk()
            ->assertSee(__('messages.applications.list.s_needs_completion'))
            // لوحة التصميم ص 6: العروض = مراحل المعالجة الثماني (بلا «عروض أخرى»).
            ->assertSee(__('m04.stage.needs_completion'))
            ->assertSee(__('messages.applications.list.col_next'))
            ->assertSee($a->reference)
            ->assertSee(__('messages.applications.list.p_needs_completion'))
            ->assertSee(__('m04.next.request_completion'))
            ->assertSee('شهادة الميلاد')
            ->assertSee(__('messages.applications.list.export'))
            ->assertDontSee(__('messages.applications.kpi_all'));
    }

    public function test_derived_list_state_follows_the_definitions(): void
    {
        $draft = ApplicationService::listState($this->application(['status' => 'draft']));
        $this->assertSame('draft', $draft['processing']['key']);
        $this->assertNull($draft['decision']);
        $this->assertNull($draft['enrollment']);

        $review = ApplicationService::listState($this->application(['status' => 'docs_review'], [['صورة الهوية', 'approved']]));
        $this->assertSame('in_review', $review['processing']['key']);
        $this->assertSame(__('messages.applications.list.n_docs'), $review['next']);
        $this->assertSame(__('messages.applications.list.m_none'), $review['missing']['label']);

        $two = ApplicationService::listState($this->application([], [['أ', 'missing'], ['ب', 'rejected']]));
        $this->assertSame('needs_completion', $two['processing']['key']);
        $this->assertSame('red', $two['missing']['color']);

        $pending = ApplicationService::listState($this->application(['status' => 'decision']));
        $this->assertSame('processed', $pending['processing']['key']);
        $this->assertSame(__('messages.applications.list.d_pending'), $pending['decision']['label']);
        $this->assertSame(__('messages.applications.list.n_decision'), $pending['next']);

        $accepted = ApplicationService::listState($this->application(['status' => 'decision', 'decision_type' => 'accept', 'seat_hold_until' => now()->addDays(3)]));
        $this->assertSame(__('messages.applications.list.e_in_progress'), $accepted['enrollment']['label']);
        $this->assertSame(__('messages.applications.list.n_enrollment'), $accepted['next']);

        $wait = ApplicationService::listState($this->application(['status' => 'decision', 'decision_type' => 'waitlist']));
        $this->assertSame(__('messages.applications.list.e_not_started'), $wait['enrollment']['label']);
        $this->assertSame(__('messages.applications.list.n_seat'), $wait['next']);

        $enrolled = ApplicationService::listState($this->application(['status' => 'enrolled', 'decision_type' => 'accept']));
        $this->assertSame(__('messages.applications.list.e_enrolled'), $enrolled['enrollment']['label']);
        $this->assertNull($enrolled['next']);

        $withdrawn = ApplicationService::listState($this->application(['status' => 'withdrawn']));
        $this->assertSame('withdrawn', $withdrawn['processing']['key']);
        $this->assertNull($withdrawn['missing']);
    }

    public function test_status_bar_filters_use_derived_statuses(): void
    {
        $needs = $this->application([], [['أ', 'missing']]);
        $clean = $this->application([], [['أ', 'approved']]);
        $accepted = $this->application(['status' => 'decision', 'decision_type' => 'accept']);
        $this->actingAs($this->admin());

        $this->get(route('applications.index', ['status' => 'needs_completion']))->assertOk()
            ->assertSee($needs->reference)->assertDontSee($clean->reference)->assertDontSee($accepted->reference);

        $this->get(route('applications.index', ['status' => 'accepted']))->assertOk()
            ->assertSee($accepted->reference)->assertDontSee($needs->reference);

        $this->get(route('applications.index', ['status' => 'awaiting_decision']))->assertOk()
            ->assertDontSee($accepted->reference);

        $this->get(route('applications.index', ['source' => 'phone', 'grade' => 'KG2']))->assertOk()
            ->assertSee($needs->reference);
        $this->get(route('applications.index', ['source' => 'email']))->assertOk()
            ->assertDontSee($needs->reference);
    }

    public function test_export_requires_permission_and_streams_csv(): void
    {
        $admin = $this->admin();
        $a = $this->application();

        $res = $this->actingAs($admin)->get(route('applications.export'));
        $res->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString($a->reference, $res->streamedContent());
        $this->assertDatabaseHas('audit_logs', ['action' => 'applications.exported', 'module' => 'M04']);

        $role = Role::create(['key' => 'm04-view-'.str()->random(4), 'organization_id' => $admin->organization_id, 'name' => 'عرض', 'is_system' => false]);
        $role->permissions()->sync(Permission::whereIn('key', ['m04.screen', 'm04.record'])->pluck('id'));
        $viewer = User::factory()->create(['organization_id' => $admin->organization_id, 'is_active' => true]);
        RoleUser::create(['user_id' => $viewer->id, 'organization_id' => $admin->organization_id, 'role_id' => $role->id, 'branch_scope' => null]);

        // لوحة التصميم: الزر الممنوع يظهر معطّلًا ومعه سببه ولا يختفي.
        $this->actingAs($viewer)->get(route('applications.index'))->assertOk()->assertSee(__('m04.why.no_export_permission'))
            ->assertDontSee(route('applications.export'), false);
        $this->actingAs($viewer)->get(route('applications.export'))->assertStatus(403);
    }
}
