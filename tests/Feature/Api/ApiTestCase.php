<?php

namespace Tests\Feature\Api;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * أرضية مشتركة لاختبارات الـ API.
 *
 *وجودها لسبب واحد: كل اختبار وحدة كان يحتاج المصادقة وبناء
 * المستأجر الثاني، ونسخ الكود في ثلاثة ملفات يعني أن إصلاحاً في
 * العزل قد يُطبَّق على ملف ويُنسى في اثنين — والأسوأ أن اختبار
 * العزل نفسه يتكرر بقobacterium مختلفة.
 */
abstract class ApiTestCase extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    /**
     * ترويسة مصادقة لمستخدم بعينه.
     *
     * @return array<string, string>
     */
    protected function tokenFor(User $user): array
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertCreated()->json('data.access_token');

        return ['Authorization' => 'Bearer '.$token];
    }

    /** مدير المؤسسة المزروعة (super-admin ⇒ كل الصلاحيات). */
    protected function admin(array $headers = null): array
    {
        return $headers ?? $this->tokenFor($this->primaryAdmin());
    }

    protected function primaryAdmin(): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
    }

    protected function primaryOrg(): Organization
    {
        return Organization::firstOrFail();
    }

    protected function branch(?Organization $org = null): Branch
    {
        $org ??= $this->primaryOrg();

        return Branch::where('organization_id', $org->id)->orderBy('id')->firstOrFail();
    }

    protected function year(?Organization $org = null): AcademicYear
    {
        $org ??= $this->primaryOrg();

        return AcademicYear::where('organization_id', $org->id)->orderBy('id')->firstOrFail();
    }

    protected function opportunity(?Organization $org = null): Opportunity
    {
        $org ??= $this->primaryOrg();

        return Opportunity::where('organization_id', $org->id)->orderBy('id')->firstOrFail();
    }

    /**
     * فرصة جديدة بعلامة فريدة (هاتف فريد) — تجعل البحث يتقيّد
     * ببيانات الاختبار، فلا يعتمد على بذور عشوائية.
     */
    protected function freshOpportunity(?Organization $org = null, array $attrs = []): Opportunity
    {
        $org ??= $this->primaryOrg();
        $branch = $attrs['branch_id'] ?? $this->branch($org)->id;
        $year = $attrs['academic_year_id'] ?? $this->year($org)->id;

        return Opportunity::create([
            'organization_id' => $org->id,
            'branch_id' => $branch,
            'academic_year_id' => $year,
            'status' => $attrs['status'] ?? 'new',
            'grade' => $attrs['grade'] ?? 'الأول الابتدائي',
            'first_name' => $attrs['first_name'] ?? 'Client',
            'last_name' => $attrs['last_name'] ?? 'Marker',
            'phone' => $attrs['phone'] ?? '05'.random_int(10000000, 99999999),
            'source' => $attrs['source'] ?? (config('schoolfinder.opportunity.channels')[0] ?? 'whatsapp'),
        ]);
    }

    /**
     * زيارة على فرصة جديدة — تُرجَع مع فرصةها ليبقى الربط واضحاً.
     *
     * @return array{0: Visit, 1: Opportunity}
     */
    protected function visit(array $attrs = [], array $opportunityAttrs = []): array
    {
        $opportunity = $this->freshOpportunity(
            $attrs['organization_id'] ?? null,
            $opportunityAttrs,
        );

        $visit = Visit::create([
            'organization_id' => $opportunity->organization_id,
            'opportunity_id' => $opportunity->id,
            'branch_id' => $opportunity->branch_id,
            'scheduled_at' => $attrs['scheduled_at'] ?? now()->addDay(),
            'duration_minutes' => $attrs['duration_minutes'] ?? 45,
            'location' => $attrs['location'] ?? 'مبنى الإدارة',
            'responsible_id' => $attrs['responsible_id'] ?? null,
            'status' => $attrs['status'] ?? 'scheduled',
            'result' => $attrs['result'] ?? 'pending',
            'cancel_reason' => $attrs['cancel_reason'] ?? null,
            'notes' => $attrs['notes'] ?? null,
        ]);

        return [$visit, $opportunity];
    }

    /**
     * مستخدم داخل المؤسسة المزروعة، دوره مقيّد بفروع بعينها.
     *
     * غرضه واحد: إثبات أن التجميعات محصورة بنطاق المستخدم. الدور
     * الفائق لا يصلح دليلاً هنا — يمرّ منه coversAllBranches إلى
     * «كل الفروع» قبل أي where، فلو مرّ الاختبار على مدير فائق
     * لاختبر شيئاً غير ما يُفترض.
     *
     * branch_scope = null يعني «كل الفروع»، فمصفوفة المعرّفات هي
     * الطريقة الوحيدة لقصر النطاق. تمرير null هنا يعطي نتيجة معكوسة
     * تماماً لما يُفترض.
     *
     * @param  array<int, int>  $branchIds
     * @param  array<int, string>  $permissionKeys
     */
    protected function branchScopedUser(array $branchIds, array $permissionKeys, ?Organization $org = null): User
    {
        $org ??= $this->primaryOrg();

        $user = User::create([
            'name' => 'Branch Scoped',
            'email' => 'scoped-'.substr(md5($org->id.implode(',', $branchIds)), 0, 8).'@example.test',
            'password' => 'password',
            'organization_id' => $org->id,
            'is_active' => true,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $role = Role::create([
            'organization_id' => $org->id,
            'name' => 'Branch Scoped Role',
            'key' => 'branch-scoped-'.$user->id,
            'is_system' => false,
        ]);

        $role->permissions()->attach(
            Permission::whereIn('key', $permissionKeys)->pluck('id'),
        );

        RoleUser::create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'role_id' => $role->id,
            'branch_scope' => array_map('strval', $branchIds),
        ]);

        return $user;
    }

    /**
     * مستخدم بمؤسسة ودور يحمل مفاتيح صلاحيات محدّدة لا أكثر.
     *
     * الفارق عن super-admin: الاختبارات التي تفحص رفض مستوى
     * صلاحيات تحتاج مستخدماً *ينقصه* مفتاح بعينه. المدير الفائق
     * يتجاوز كل فحص فلا يصلح دليلاً.
     *
     * @param  array<int, array{module: string, key: string}>  $permissions
     *
     * المؤسسة قابلة للتحديد لأن M11 و M09 يقرآن ويكتبان بيانات
     * مؤسستك أنت: مستخدم ناقص الصلاحية في مؤسسة أخرى يمرّ على
     * القارئ (بيانات مؤسسته هي، فارغة) فيبدو كأنه قارئ داخل
     * مؤسستك بينما هو في غيرها — وغيابُ ذاك يجعل رفض الكتابة
     * ناتجاً عن المؤسسة لا عن الصلاحية.
     */
    protected function userWithPermissions(array $permissions, ?Organization $organization = null): User
    {
        $org = $organization ?? Organization::create([
            'name' => 'Scoped School',
            'slug' => 'scoped-'.substr(md5(json_encode($permissions)), 0, 8),
            'status' => 'active',
            'timezone' => 'Asia/Riyadh',
            'locale' => 'ar',
        ]);

        $user = User::create([
            'name' => 'Scoped User',
            'email' => 'scoped-'.substr(md5(json_encode($permissions).$org->id), 0, 8).'@example.test',
            'password' => 'password',
            'organization_id' => $org->id,
            'is_active' => true,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $role = Role::create([
            'organization_id' => $org->id,
            'name' => 'Scoped Role',
            'key' => 'scoped-role',
            'is_system' => false,
        ]);

        $keys = array_column($permissions, 'key');

        $role->permissions()->attach(
            Permission::whereIn('key', $keys)->pluck('id'),
        );

        RoleUser::create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'role_id' => $role->id,
        ]);

        return $user;
    }

    /**
     * مؤسسة منافسة كاملة: فرع، سنة، فرصة، مستخدم بدور يحمل نفس
     * صلاحيات M01–M05 التي يملكها المدير عندنا.
     *
     * @param  array<int, string>  $modules
     * @return array{org: Organization, branch: Branch, year: AcademicYear, user: User, role: Role, opportunity: Opportunity}
     */
    protected function rivalTenant(array $modules = ['M01', 'M02', 'M03', 'M04', 'M05']): array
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
        // بصمت، وتطلبها واجهة الـ API.
        $user->forceFill(['email_verified_at' => now()])->save();

        $role = Role::create([
            'organization_id' => $org->id,
            'name' => 'Rival Manager',
            'key' => 'rival-manager',
            'is_system' => false,
        ]);

        // نفس الصلاحيات: بدونها الاختبار يمرّ لسبب خاطئ (403 من
        // الوحدة لا 404 من العزل).
        $role->permissions()->attach(
            Permission::whereIn('module', $modules)->pluck('id'),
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
}
