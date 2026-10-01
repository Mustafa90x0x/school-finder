<?php

namespace Tests\Feature\Api;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * عزل المستأجر عبر الـ API.
 *
 * هذا أهم ملف اختبارات في المشروع. البقية تتحقق أن المسارات تقرأ
 * وتكتب؛ هذا يتحقق أن المستأجرين لا يرون بعضهم. البذور تزرع مؤسسة
 * واحدة، فيُبنى مستأجر ثانٍ هنا — لولا ذلك لكان كل اختبار عزل
 * «ينجح» بلا ما يختبر شيئاً.
 */
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function primaryOrg(): Organization
    {
        return Organization::firstOrFail();
    }

    /** مؤسسة ثانية كاملة: فرع، سنة، فرصة، ومستخدم بصلاحية كاملة. */
    private function rivalTenant(): array
    {
        $org = Organization::create([
            'name' => 'Rival School',
            'slug' => 'rival-school',
            'status' => 'active',
            'timezone' => 'Asia/Riyadh',
            'locale' => 'en',
        ]);

        $branch = Branch::create([
            'organization_id' => $org->id,
            'name' => 'Rival Branch',
            'code' => 'RIV',
        ]);

        $year = AcademicYear::create([
            'organization_id' => $org->id,
            'name' => 'Rival 2026',
            'code' => 'RIV2026',
            'starts_at' => now()->startOfYear()->toDateString(),
            'ends_at' => now()->endOfYear()->toDateString(),
            'is_current' => true,
            'sort' => 1,
        ]);

        $user = User::create([
            'name' => 'Rival Admin',
            'email' => 'rival@example.test',
            'password' => 'password',
            'organization_id' => $org->id,
            'is_active' => true,
        ]);

        // email_verified_at ليست mass-assignable، فـ create يهملها
        // بصمت. تطلبها واجهة الـ API، فنثبتها صراحة.
        $user->forceFill(['email_verified_at' => now()])->save();

        // دور داخل المؤسسة المنافسة، لا خارجها: هذا ما يجعل
        // الاختبار صعباً — نفس الصلاحيات بالضبط، مؤسستان فقط.
        $role = Role::create([
            'organization_id' => $org->id,
            'name' => 'Rival Manager',
            'key' => 'rival-manager',
            'is_system' => false,
        ]);

        // نفس صلاحيات M02 التي يملكها المدير عندنا. بدونها
        // الاختبار يمرّ لسبب خاطئ: 403 من الوحدة لا 404 من العزل.
        $role->permissions()->attach(
            \App\Models\Permission::whereIn('module', ['M01', 'M02'])->pluck('id'),
        );

        RoleUser::create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'role_id' => $role->id,
        ]);

        $opportunity = Opportunity::create([
            'organization_id' => $org->id,
            'branch_id' => $branch->id,
            'academic_year_id' => $year->id,
            'status' => 'new',
            'grade' => 'Rival Grade',
            'first_name' => 'Rival',
            'last_name' => 'Student',
            'phone' => '0509999999',
            'source' => config('schoolfinder.opportunity.channels')[0] ?? 'whatsapp',
        ]);

        return compact('org', 'branch', 'year', 'user', 'role', 'opportunity');
    }

    /** @return array<string, string> */
    private function tokenFor(User $user): array
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertCreated()->json('data.access_token');

        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_a_rival_tenant_is_created_with_its_own_scoped_data(): void
    {
        $rival = $this->rivalTenant();

        $this->assertNotSame($this->primaryOrg()->id, $rival['org']->id);
        $this->assertSame(0, Opportunity::where('organization_id', $this->primaryOrg()->id)
            ->whereKey($rival['opportunity']->id)->count());
    }

    public function test_a_list_never_leaks_another_tenants_rows(): void
    {
        $rival = $this->rivalTenant();

        $mine = $this->getJson('/api/v1/leads', $this->tokenFor($this->primaryAdmin()))
            ->assertOk()
            ->json('data.*.id');

        $this->assertNotContains($rival['opportunity']->id, $mine);

        $theirs = $this->getJson('/api/v1/leads', $this->tokenFor($rival['user']))
            ->assertOk()
            ->json('data.*.id');

        $this->assertSame([$rival['opportunity']->id], $theirs);
    }

    public function test_reading_a_rival_record_is_404_never_403(): void
    {
        $rival = $this->rivalTenant();

        $response = $this->getJson('/api/v1/leads/'.$rival['opportunity']->id, $this->tokenFor($this->primaryAdmin()));

        // 403 كان سيثبت أن السجل موجود لمؤسسة أخرى.
        $response->assertNotFound()
            ->assertJsonPath('errors.0.code', 'not_found');
    }

    public function test_writing_a_rival_record_is_refused_not_silently_applied(): void
    {
        $rival = $this->rivalTenant();

        $before = $rival['opportunity']->fresh()->first_name;

        $this->patchJson(
            '/api/v1/leads/'.$rival['opportunity']->id,
            ['first_name' => 'Hijacked'],
            $this->tokenFor($this->primaryAdmin()),
        )->assertNotFound();

        $this->assertSame($before, $rival['opportunity']->fresh()->first_name);
    }

    public function test_a_rival_cannot_create_into_our_branches(): void
    {
        $rival = $this->rivalTenant();
        $ourBranch = Branch::where('organization_id', $this->primaryOrg()->id)->firstOrFail();
        $ourYear = AcademicYear::where('organization_id', $this->primaryOrg()->id)->firstOrFail();

        $this->postJson('/api/v1/leads', [
            'branch_id' => $ourBranch->id,
            'academic_year_id' => $ourYear->id,
            'grade' => 'Injected',
            'first_name' => 'Injected',
            'phone' => '0500000111',
            'source' => config('schoolfinder.opportunity.channels')[0] ?? 'whatsapp',
        ], $this->tokenFor($rival['user']))
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'branch_id');

        $this->assertSame(
            0,
            Opportunity::where('first_name', 'Injected')->where('organization_id', $this->primaryOrg()->id)->count(),
        );
    }

    public function test_me_reports_only_my_own_organization(): void
    {
        $rival = $this->rivalTenant();

        $this->getJson('/api/v1/me', $this->tokenFor($rival['user']))
            ->assertOk()
            ->assertJsonPath('data.organization.id', $rival['org']->id)
            ->assertJsonPath('data.organization.name', 'Rival School');
    }

    public function test_me_branches_returns_only_my_branches(): void
    {
        $rival = $this->rivalTenant();

        $response = $this->getJson('/api/v1/me/branches', $this->tokenFor($rival['user']))->assertOk();

        $this->assertSame([$rival['branch']->id], array_column($response->json('data'), 'id'));
    }

    public function test_dashboard_counts_exclude_other_tenants(): void
    {
        $rival = $this->rivalTenant();

        $ours = $this->getJson('/api/v1/dashboard/kpis', $this->tokenFor($this->primaryAdmin()))
            ->assertOk()
            ->json('data.leads.total');

        $theirs = $this->getJson('/api/v1/dashboard/kpis', $this->tokenFor($rival['user']))
            ->assertOk()
            ->json('data.leads.total');

        $this->assertSame(1, $theirs);
        $this->assertSame(Opportunity::where('organization_id', $this->primaryOrg()->id)->count(), $ours);
    }

    private function primaryAdmin(): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
    }
}
