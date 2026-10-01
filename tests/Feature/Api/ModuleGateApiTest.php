<?php

namespace Tests\Feature\Api;

use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;

/**
 * بوابة صلاحية الشاشة تحت /api.
 *
 * هذا الملف موجود لسبب واحد: كانت مجموعات /api تستخدم alias الويب
 * 'module' الذي يردّ بصفحة Blade عند الرفض. النتيجة أن عميلاً بلا
 * واجهة كان يحصل على HTML 403 لمسار واحد وJSON لمسار آخر داخل نفس
 * العقد — يكسر أي عميل يقرأ errors[].code.
 *
 * الاختبار يثبت الإصلاح لا نيّته: كل refusal يجب أن يكون JSON بنفس
 * الغلاف، ويحمل reason و required_permission ليعرف العميل أي صلاحية
 * ينقصه بالضبط.
 */
class ModuleGateApiTest extends ApiTestCase
{
    public function test_a_missing_module_permission_is_refused_as_json_not_html(): void
    {
        $headers = $this->tokenFor($this->userWithOnly(['M02']));

        foreach ([
            ['/api/v1/applications', 'M04', 'm04.screen'],
            ['/api/v1/visits', 'M03', 'm03.screen'],
            ['/api/v1/seats', 'M05', 'm05.screen'],
        ] as [$url, $module, $required]) {
            $response = $this->getJson($url, $headers);

            $response->assertStatus(403)
                ->assertHeader('content-type', 'application/json')
                ->assertJsonPath('data', null)
                ->assertJsonPath('errors.0.code', 'no_screen_permission')
                ->assertJsonPath('meta.reason', 'no_screen_permission')
                ->assertJsonPath('meta.module', $module)
                ->assertJsonPath('meta.required_permission', $required);
        }
    }

    public function test_a_granted_module_permission_passes_through_the_same_gate(): void
    {
        $headers = $this->tokenFor($this->userWithOnly(['M02']));

        // نفس البوابة، مسار يُسمح به: 200 لا 403. بلا هذا يمرّ
        // الاختبار السابق لو كانت البوابة ترفض كل شيء.
        $this->getJson('/api/v1/leads', $headers)->assertOk();
    }

    public function test_the_gate_refuses_every_verb_in_the_group_not_just_the_list(): void
    {
        $headers = $this->tokenFor($this->userWithOnly(['M02']));

        // الفحص على مستوى المجموعة لا على index وحده: قراءة المسار
        // المملوك وحدها كانت ستمرّ بينما الكتابة تسقط في الخدمة.
        $this->postJson('/api/v1/visits', ['opportunity_id' => 1, 'scheduled_at' => now()], $headers)
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'no_screen_permission');
    }

    public function test_a_guest_reaching_a_module_group_is_unauthorized_not_forbidden(): void
    {
        // 401 لا 403: لا رمز أصلاً، فلا معنى للكلام عن صلاحية موديول.
        $this->getJson('/api/v1/applications')
            ->assertStatus(401)
            ->assertJsonPath('errors.0.code', 'unauthenticated');
    }

    /**
     * m01.screen مفتاح مزروع وممنوح للدورين النظاميين، ومع ذلك كانت
     * اللوحة كانت الموديول الوحيد بلا بوابة شاشة: كل من يملك M02 يقرأ
     * عدّادات المؤسسة كلها. الأرقام كانت فارغة في نسخة الويب فلم
     * يُلحظ، وصارت حقيقية في الـ API فظهر الخلل.
     */
    public function test_the_dashboard_is_gated_like_every_other_module(): void
    {
        $headers = $this->tokenFor($this->userWithOnly(['M02']));

        foreach (['/api/v1/dashboard', '/api/v1/dashboard/kpis'] as $url) {
            $this->getJson($url, $headers)
                ->assertStatus(403)
                ->assertHeader('content-type', 'application/json')
                ->assertJsonPath('errors.0.code', 'no_screen_permission')
                ->assertJsonPath('meta.module', 'M01')
                ->assertJsonPath('meta.required_permission', 'm01.screen');
        }
    }

    public function test_the_dashboard_opens_for_a_user_holding_the_screen_permission(): void
    {
        $headers = $this->tokenFor($this->userWithOnly(['M01']));

        $this->getJson('/api/v1/dashboard', $headers)->assertOk();
        $this->getJson('/api/v1/dashboard/kpis', $headers)->assertOk();
    }

    /**
     * مستخدم بمؤسسة ودور صلاحيات محدّدة تماماً.
     *
     * @param  array<int, string>  $modules
     */
    private function userWithOnly(array $modules): User
    {
        $org = Organization::create([
            'name' => 'Gate School',
            'slug' => 'gate-school',
            'status' => 'active',
            'timezone' => 'Asia/Riyadh',
            'locale' => 'ar',
        ]);

        $user = User::create([
            'name' => 'Gate User',
            // أحرف صغيرة: login يوحّد البريد بـ Str::lower قبل البحث،
            // فـ 'M02' بأحرف كبيرة تفشل المصادقة وتخفي سبب الرفض.
            'email' => 'gate-'.strtolower(implode('-', $modules)).'@example.test',
            'password' => 'password',
            'organization_id' => $org->id,
            'is_active' => true,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $role = Role::create([
            'organization_id' => $org->id,
            'name' => 'Gate Role',
            'key' => 'gate-role',
            'is_system' => false,
        ]);

        $role->permissions()->attach(
            Permission::whereIn('module', $modules)->pluck('id'),
        );

        RoleUser::create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'role_id' => $role->id,
        ]);

        return $user;
    }
}
