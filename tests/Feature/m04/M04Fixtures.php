<?php

namespace Tests\Feature\m04;

use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Branch;
use App\Models\Interview;
use App\Models\Opportunity;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;

/** مصنع بيانات صغير لاختبارات M04: طلب بحالة ومستندات وسجلّات تقييم محددة. */
trait M04Fixtures
{
    protected function m04Admin(): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $attrs
     * @param  array<int, array{0: bool, 1: string}>|null  $docs  [required, status]
     */
    protected function m04App(array $attrs = [], ?array $docs = null, ?Branch $branch = null): Application
    {
        $admin = $this->m04Admin();
        $branch ??= Branch::where('organization_id', $admin->organization_id)->orderBy('id')->firstOrFail();
        $year = AcademicYear::where('organization_id', $admin->organization_id)->value('id');
        $lead = Opportunity::create([
            'organization_id' => $admin->organization_id, 'branch_id' => $branch->id, 'academic_year_id' => $year,
            'status' => 'applied', 'grade' => 'KG2', 'first_name' => 'يوسف', 'last_name' => 'منصور',
            'phone' => '0100'.random_int(1000000, 9999999), 'source' => 'phone', 'guardian_name' => 'هالة منصور',
        ]);
        $app = Application::create([
            'organization_id' => $admin->organization_id, 'opportunity_id' => $lead->id, 'branch_id' => $branch->id,
            'academic_year_id' => $year, 'status' => 'docs_review', 'grade' => 'KG2', 'first_name' => 'يوسف',
            'last_name' => 'منصور', 'guardian_name' => 'هالة منصور', 'phone' => '0100000000', ...$attrs,
        ]);
        foreach ($docs ?? [[true, 'approved'], [true, 'approved'], [false, 'missing']] as $i => [$required, $status]) {
            ApplicationDocument::create([
                'organization_id' => $app->organization_id, 'application_id' => $app->id, 'key' => 'k'.$i,
                'name' => 'مستند '.($i + 1), 'required' => $required, 'status' => $status,
                'submitted_at' => $status === 'missing' ? null : now(),
                // مستند مرفوع = ملف مخزَّن اجتاز الفحص (الاعتماد يستلزم ملفًا يمكن فتحه).
                ...($status === 'missing' ? [] : [
                    'disk' => 'local', 'path' => 'documents/test/'.$app->id.'-k'.$i.'.pdf', 'mime_type' => 'application/pdf',
                    'scan_result' => \App\Services\DocumentScanResult::CLEAN, 'scanned_at' => now(),
                ]),
            ]);
        }

        return $app->fresh();
    }

    protected function m04Record(Application $app, string $kind, array $attrs = []): Interview
    {
        return Interview::create([
            'organization_id' => $app->organization_id, 'application_id' => $app->id, 'kind' => $kind,
            'scheduled_at' => now()->addDay(), 'duration_minutes' => 45, 'result' => 'pending', ...$attrs,
        ]);
    }

    /** طلب «جاهز للقرار»: مستندات معتمدة وكل المكوّنات المُفعَّلة مكتملة. */
    protected function m04ReadyForDecision(array $attrs = []): Application
    {
        $app = $this->m04App(['status' => 'decision', ...$attrs]);
        foreach (config('m04.assessment.enabled_default') as $kind) {
            $this->m04Record($app, $kind, ['result' => 'completed', 'attended_at' => now(), 'outcome' => 'مستوفٍ', 'recommendation' => 'recommended', 'outcome_recorded_at' => now()]);
        }

        return $app->fresh();
    }

    /** مستخدم بمفاتيح صلاحيات محددة ونطاق فروع محدد (null = كل الفروع). */
    protected function m04User(array $keys, ?array $branches = null): User
    {
        $admin = $this->m04Admin();
        $user = User::factory()->create(['organization_id' => $admin->organization_id, 'is_active' => true]);
        $role = Role::create(['key' => 'm04-'.str()->random(6), 'organization_id' => $admin->organization_id, 'name' => 'M04 test', 'is_system' => false]);
        $role->permissions()->sync(Permission::whereIn('key', $keys)->pluck('id'));
        RoleUser::create(['user_id' => $user->id, 'organization_id' => $admin->organization_id, 'role_id' => $role->id,
            'branch_scope' => $branches === null ? null : array_map('strval', $branches)]);

        return $user;
    }
}
