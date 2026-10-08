<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\Branch;
use App\Models\Inquiry;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use App\Services\DashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M01 الرئيسية (تصميم S01): العمل المطلوب اليوم، الملخصات، النطاق، وإخفاء روابط الموديولات غير المتاحة. */
class DashboardM01Test extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function admin(): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
    }

    private function lead(array $overrides = []): Opportunity
    {
        $admin = $this->admin();
        $branch = Branch::where('organization_id', $admin->organization_id)->firstOrFail();

        return Opportunity::create([
            'organization_id' => $admin->organization_id,
            'branch_id' => $branch->id,
            'academic_year_id' => AcademicYear::where('organization_id', $admin->organization_id)->value('id'),
            'status' => 'new',
            'grade' => 'KG1',
            'first_name' => 'طفل',
            'last_name' => 'اختبار',
            'phone' => '0100'.random_int(1000000, 9999999),
            'source' => 'phone',
            ...$overrides,
        ]);
    }

    public function test_dashboard_renders_the_design_sections_with_live_numbers(): void
    {
        $admin = $this->admin();
        $this->lead(['assigned_to' => null]);
        $this->lead(['assigned_to' => $admin->id, 'next_follow_up_at' => now()->subDay()]);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(__('messages.dashboard.work.title'))
            ->assertSee(__('messages.dashboard.work.unassigned'))
            ->assertSee(__('messages.dashboard.pipeline.title'))
            ->assertSee(__('messages.dashboard.visits.title'))
            ->assertSee(__('messages.dashboard.applications.title'))
            ->assertSee(__('messages.dashboard.seats.title'))
            ->assertSee(__('messages.dashboard.campaigns.title'))
            ->assertSee(__('messages.dashboard.actions.add_lead'))
            ->assertSee(__('messages.dashboard.defs.lead_def'))
            ->assertSee(e(route('leads.index', ['assignee' => 'none'])), false)
            ->assertSee(e(route('leads.index', ['tab' => 'followups', 'due' => 1])), false);
    }

    public function test_work_counters_follow_their_definitions(): void
    {
        $admin = $this->admin();
        $unassigned = $this->lead(['assigned_to' => null, 'created_at' => now()->subDays(2)]);
        $this->lead(['assigned_to' => null, 'status' => 'rejected']); // نهائية — لا تُحسب
        $overdue = $this->lead(['assigned_to' => $admin->id, 'next_follow_up_at' => now()->subHours(3)]);
        $this->lead(['assigned_to' => $admin->id, 'next_follow_up_at' => now()->addDay()]);
        // m01m02: «مهام متأخرة» صارت تُقرأ من المهام (C-4) لا من next_follow_up_at.
        \App\Models\OpportunityTask::create(['organization_id' => $admin->organization_id, 'opportunity_id' => $overdue->id, 'title' => 'متابعة',
            'due_at' => now()->subHours(3), 'status' => 'open', 'assigned_to' => $admin->id, 'created_by' => $admin->id]);

        $in = Inquiry::create(['organization_id' => $admin->organization_id, 'opportunity_id' => $unassigned->id, 'channel' => 'whatsapp', 'direction' => 'in', 'content' => 'سؤال']);
        $answered = Inquiry::create(['organization_id' => $admin->organization_id, 'opportunity_id' => $overdue->id, 'channel' => 'whatsapp', 'direction' => 'in', 'content' => 'سؤال آخر']);
        Inquiry::create(['organization_id' => $admin->organization_id, 'opportunity_id' => $overdue->id, 'channel' => 'whatsapp', 'direction' => 'out', 'content' => 'رد', 'parent_id' => $answered->id]);

        $seeded = app(DashboardService::class)->build($admin, null);
        $base = $this->baseline();

        $this->assertSame($base['unassigned'] + 1, $seeded['work']['unassigned']['count']);
        $this->assertSame($base['inquiries'] + 1, $seeded['work']['inquiries']['count']);
        $this->assertSame($base['overdue'] + 1, $seeded['work']['overdue']['count']);
        $this->assertNotNull($seeded['work']['unassigned']['hint']);
        $this->assertNotNull($seeded['work']['overdue']['hint']);
        $this->assertSame($in->id, $in->fresh()->id);
    }

    /** الأرقام قبل إضافات الاختبار — تُحسب على بيانات العرض نفسها بدل افتراض صفر. */
    private function baseline(): array
    {
        $terminal = \App\Services\OpportunityService::terminalStages();
        $orgId = $this->admin()->organization_id;

        return [
            'unassigned' => Opportunity::where('organization_id', $orgId)->whereNotIn('status', $terminal)->whereNull('assigned_to')->where('first_name', '!=', 'طفل')->count(),
            'inquiries' => Inquiry::where('organization_id', $orgId)->where('direction', 'in')->whereDoesntHave('replies')
                ->whereHas('opportunity', fn ($q) => $q->whereNotIn('status', $terminal)->where('first_name', '!=', 'طفل'))->count(),
            'overdue' => \App\Models\OpportunityTask::where('organization_id', $orgId)->whereIn('status', ['open', 'in_progress'])->where('due_at', '<', now())
                ->whereHas('opportunity', fn ($q) => $q->where('outcome', 'open')->where('first_name', '!=', 'طفل'))->count(),
        ];
    }

    public function test_applications_summary_counts_accepted_and_enrolled(): void
    {
        $admin = $this->admin();
        $year = AcademicYear::where('organization_id', $admin->organization_id)->where('is_current', true)->first()
            ?? AcademicYear::where('organization_id', $admin->organization_id)->firstOrFail();
        $before = app(DashboardService::class)->build($admin, $year)['applications'];

        foreach ([['decision', 'accept'], ['enrolled', 'accept'], ['decision', null], ['draft', null]] as [$status, $decision]) {
            $lead = $this->lead();
            Application::create([
                'organization_id' => $admin->organization_id, 'opportunity_id' => $lead->id, 'branch_id' => $lead->branch_id,
                'academic_year_id' => $year->id, 'status' => $status, 'decision_type' => $decision, 'grade' => 'KG1', 'first_name' => 'طفل',
            ]);
        }

        $after = app(DashboardService::class)->build($admin, $year)['applications'];
        $this->assertSame($before['drafts'] + 1, $after['drafts']);
        $this->assertSame($before['submitted'] + 3, $after['submitted']);
        $this->assertSame($before['awaiting'] + 1, $after['awaiting']);
        $this->assertSame($before['accepted'] + 2, $after['accepted']);
        $this->assertSame($before['enrolled'] + 1, $after['enrolled']);
    }

    public function test_other_organization_data_is_not_counted(): void
    {
        $admin = $this->admin();
        $before = app(DashboardService::class)->build($admin, null)['work']['unassigned']['count'];

        $other = Organization::create(['name' => 'أخرى', 'slug' => 'other-'.str()->random(5), 'status' => 'active', 'timezone' => 'Africa/Cairo', 'locale' => 'ar']);
        $branch = Branch::create(['organization_id' => $other->id, 'name' => 'فرع', 'code' => 'B1', 'status' => 'active']);
        $year = AcademicYear::create(['organization_id' => $other->id, 'name' => '2026', 'code' => 'Y1', 'is_current' => true, 'sort' => 1]);
        Opportunity::create(['organization_id' => $other->id, 'branch_id' => $branch->id, 'academic_year_id' => $year->id, 'status' => 'new', 'grade' => 'KG1', 'first_name' => 'غريب', 'phone' => '0111111111', 'source' => 'other']);

        $this->assertSame($before, app(DashboardService::class)->build($admin, null)['work']['unassigned']['count']);
    }

    public function test_links_to_modules_outside_the_users_permissions_are_hidden(): void
    {
        $admin = $this->admin();
        $role = Role::create(['key' => 'm01-only-'.str()->random(4), 'organization_id' => $admin->organization_id, 'name' => 'رئيسية فقط', 'is_system' => false]);
        $role->permissions()->sync(Permission::whereIn('key', ['m01.screen', 'm03.screen'])->pluck('id'));
        $user = User::factory()->create(['organization_id' => $admin->organization_id, 'is_active' => true]);
        RoleUser::create(['user_id' => $user->id, 'organization_id' => $admin->organization_id, 'role_id' => $role->id, 'branch_scope' => null]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(__('messages.dashboard.visits.calendar'))
            ->assertDontSee(__('messages.dashboard.actions.add_lead'))
            ->assertDontSee(__('messages.dashboard.pipeline.board'))
            ->assertDontSee(__('messages.dashboard.campaigns.results'));
    }
}
