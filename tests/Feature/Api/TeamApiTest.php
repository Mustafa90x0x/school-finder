<?php

namespace Tests\Feature\Api;

use App\Exceptions\ErrorCode;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\OrganizationSetting;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * M09 — الفريق والصلاحيات.
 *
 * الاختبارات هنا لا تكتفي بأن المسار يرد 200. أغلب ما تغطّيه
 * قواعدٌ لا يمكن تطبيقها بعد الاستجابة: قواعد تمنع القفل
 * (آخر مدير)، وقواعد تمنع تصعيداً (نطاق على فرع غير مملوك).
 */
class TeamApiTest extends ApiTestCase
{
    /* ------------------------------------------------------------------ */
    /* التبويبات */
    /* ------------------------------------------------------------------ */

    public function test_it_exposes_four_tabs_and_defaults_to_members(): void
    {
        $response = $this->getJson('/api/v1/team', $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.tab', 'members')
            ->assertJsonPath('meta.tabs', ['members', 'roles', 'scope', 'audit']);

        $response->assertJsonStructure([
            'data' => [
                'members' => [['id', 'name', 'email', 'is_active', 'roles']],
                'totals' => ['members', 'members_active'],
            ],
        ]);
    }

    public function test_each_tab_returns_its_own_payload(): void
    {
        $admin = $this->admin();

        $this->getJson('/api/v1/team?tab=roles', $admin)
            ->assertOk()
            ->assertJsonPath('meta.tab', 'roles')
            ->assertJsonStructure([
                'data' => [
                    'roles' => [['id', 'name', 'key', 'is_system', 'is_protected']],
                    'totals' => ['roles'],
                ],
            ]);

        $this->getJson('/api/v1/team?tab=scope', $admin)
            ->assertOk()
            ->assertJsonPath('meta.tab', 'scope')
            ->assertJsonStructure([
                'data' => [
                    'assignments' => [['id', 'user_id', 'role_id', 'branch_scope', 'covers_all_branches']],
                    'totals' => ['assignments'],
                ],
            ]);

        $this->getJson('/api/v1/team?tab=audit', $admin)
            ->assertOk()
            ->assertJsonPath('meta.tab', 'audit')
            ->assertJsonStructure([
                'data' => [
                    'audit_logs' => [['id', 'action', 'module', 'user']],
                    'totals' => ['audit'],
                ],
            ]);
    }

    public function test_an_unknown_tab_is_rejected_instead_of_silently_defaulting(): void
    {
        // الويب يبتلع قيمة غير معروفة ويرجع members. في الـ API
        // عميلٌ يخطئ في الاسم ويُجيب about ما لم يخطئ أصلاً، فيقرأ
        // قائمة أعضاء ويظنها سجل تدقيق.
        $this->getJson('/api/v1/team?tab=about', $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', ErrorCode::INVALID_FILTER)
            ->assertJsonPath('errors.0.field', 'tab');
    }

    public function test_the_filters_endpoint_offers_branches_modules_and_the_permission_catalog(): void
    {
        $this->getJson('/api/v1/team/filters', $this->admin())
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'branches' => [['id', 'name', 'code', 'is_active']],
                    'modules' => [['code', 'label']],
                    'permissions' => ['M09' => [['key', 'name', 'level']]],
                    'levels',
                    'protected_role_keys',
                ],
            ]);
    }

    /* ------------------------------------------------------------------ */
    /* الأعضاء */
    /* ------------------------------------------------------------------ */

    public function test_a_member_is_created_with_an_audit_row(): void
    {
        $response = $this->postJson('/api/v1/team/members', [
            'name' => 'Reception',
            'email' => 'reception@example.test',
            'locale' => 'ar',
        ], $this->admin())
            ->assertCreated()
            ->assertJsonPath('data.email', 'reception@example.test')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.roles', []);

        $member = User::where('email', 'reception@example.test')->firstOrFail();

        $this->assertSame($this->primaryOrg()->id, $member->organization_id);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'team.member_created',
            'module' => 'M09',
            'entity_id' => $member->id,
        ]);

        // No fixed initial credential any more: each member gets a unique
        // one, shown once. The old assertion checked the literal in
        // `schoolfinder.team.initial_password` — one credential in
        // every organization, which is why it is no longer a literal.
        $plain = $response->json('meta.initial_password');

        $this->assertNotNull($plain);
        $this->assertTrue($response->json('meta.initial_password_shown_once'));

        // The literal is gone from the config entirely: there is no
        // key to fall back to, so a generated password cannot equal a
        // shared default.
        $this->assertNull(config('schoolfinder.team.initial_password'));

        $this->assertTrue(Hash::check($plain, $member->password), 'الكلمة المعروضة لا تطابق المحفوظة.');
        $this->assertNotSame($plain, $member->password, 'الكلمة محفوظة كنصّ صريح.');
        $this->assertTrue($member->must_change_password, 'العلم لم يُضبط على كلمة مولَّدة.');

        // الكلمة في `meta` وحدها: `data` هو العضو، ووجودها فيه يجعلها
        // تسير مع كل قراءة لاحقة للعضو.
        $this->assertStringNotContainsString(
            $plain,
            (string) json_encode($response->json('data')),
            'الكلمة ظهرت داخل المورد نفسه.',
        );

        $this->assertNotNull($response->json('data.id'));
    }

    /**
     * كلمتان مختلفتان لعضوين: التوليد لكل عضو، لا كلمة مشتركة.
     */
    public function test_two_members_never_share_an_initial_password(): void
    {
        $headers = $this->admin();

        $first = $this->postJson('/api/v1/team/members', [
            'name' => 'First',
            'email' => 'first-member@example.test',
        ], $headers)->assertCreated();

        $second = $this->postJson('/api/v1/team/members', [
            'name' => 'Second',
            'email' => 'second-member@example.test',
        ], $headers)->assertCreated();

        $this->assertNotSame(
            $first->json('meta.initial_password'),
            $second->json('meta.initial_password'),
            'كلمتان مولَّدتان متطابقتان: التوليد لم يكن فريداً.',
        );
    }

    /**
     * مدير يحدّد كلمة مروره: لا تُولَّد ولا تُعرض، ولا يُطلب تغيير.
     */
    public function test_an_explicit_password_is_neither_generated_nor_flagged(): void
    {
        $response = $this->postJson('/api/v1/team/members', [
            'name' => 'Chosen',
            'email' => 'chosen-member@example.test',
            'password' => 'Str0ng-Chosen-Pass!',
        ], $this->admin())->assertCreated();

        $this->assertNull($response->json('meta.initial_password'));

        $member = User::where('email', 'chosen-member@example.test')->firstOrFail();

        $this->assertFalse($member->must_change_password);
        $this->assertTrue(Hash::check('Str0ng-Chosen-Pass!', $member->password));
    }

    public function test_member_creation_rejects_a_duplicate_email(): void
    {
        $this->postJson('/api/v1/team/members', [
            'name' => 'Clash',
            'email' => $this->primaryAdmin()->email,
        ], $this->admin())->assertStatus(422);
    }

    public function test_member_creation_rejects_a_short_password(): void
    {
        $this->postJson('/api/v1/team/members', [
            'name' => 'Weak',
            'email' => 'weak@example.test',
            'password' => 'short',
        ], $this->admin())->assertStatus(422);
    }

    public function test_a_stronger_password_policy_applies_to_creating_and_resetting(): void
    {
        // S11 password_min_length كان `min:8` مكتوباً في النقطتين،
        // فالمؤسسة ترفع السياسة إلى 12 ويقبل النظام 8 برضاً.
        OrganizationSetting::updateOrCreate(
            ['organization_id' => $this->primaryOrg()->id, 'key' => 'password_min_length'],
            ['group' => 's11', 'value' => 12, 'is_default' => false],
        );

        $this->postJson('/api/v1/team/members', [
            'name' => 'Weak',
            'email' => 'weak@example.test',
            'password' => 'eightchars',
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'password');

        $this->postJson('/api/v1/team/members', [
            'name' => 'Strong',
            'email' => 'strong@example.test',
            'password' => 'twelve-chars-1',
        ], $this->admin())->assertCreated();

        $this->postJson('/api/v1/team/members/'.$this->memberInPrimaryOrg()->id.'/password', [
            'password' => 'eightchars',
            'password_confirmation' => 'eightchars',
        ], $this->admin())->assertStatus(422);
    }

    public function test_the_password_policy_is_scoped_to_its_own_organization(): void
    {
        // مؤسسة تشدّد سياستها لا تشدّد مؤسسة أخرى.
        OrganizationSetting::updateOrCreate(
            ['organization_id' => $this->primaryOrg()->id, 'key' => 'password_min_length'],
            ['group' => 's11', 'value' => 12, 'is_default' => false],
        );

        $rival = $this->rivalTenant(['M09']);

        $this->postJson('/api/v1/team/members', [
            'name' => 'Rival Member',
            'email' => 'rival-'.random_int(1000, 9999).'@example.test',
            'password' => 'eightchars',
        ], $this->tokenFor($rival['user']))->assertCreated();
    }

    public function test_updating_a_member_changes_only_the_audited_fields(): void
    {
        $member = $this->memberInPrimaryOrg();

        $this->patchJson('/api/v1/team/members/'.$member->id, [
            'name' => 'Renamed Member',
            'locale' => 'en',
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed Member')
            ->assertJsonPath('data.locale', 'en');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'team.member_updated',
            'entity_id' => $member->id,
        ]);
    }

    public function test_member_state_is_set_absolutely_and_is_idempotent(): void
    {
        $member = $this->memberInPrimaryOrg();
        $headers = $this->admin();

        $this->patchJson('/api/v1/team/members/'.$member->id, ['is_active' => false], $headers)
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('audit_logs', ['action' => 'team.member_deactivated', 'entity_id' => $member->id]);

        // إعادة الطلب لا تبدّل ولا تكتب تدقيقاً. لو كان المسار
        // رمية نردّ لكان هذا الطلب يعيد التفعيل بصمت.
        $auditsBefore = AuditLog::where('entity_id', $member->id)->count();

        $this->patchJson('/api/v1/team/members/'.$member->id, ['is_active' => false], $headers)
            ->assertOk()
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('meta.unchanged', false);

        $this->assertSame($auditsBefore, AuditLog::where('entity_id', $member->id)->count());

        $this->patchJson('/api/v1/team/members/'.$member->id, ['is_active' => true], $headers)
            ->assertOk()
            ->assertJsonPath('data.is_active', true);
    }

    public function test_a_member_cannot_deactivate_themselves(): void
    {
        $admin = $this->primaryAdmin();

        $this->patchJson('/api/v1/team/members/'.$admin->id, ['is_active' => false], $this->admin())
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', ErrorCode::CANNOT_MODIFY_SELF);

        $this->assertTrue((bool) $admin->fresh()->is_active);
    }

    public function test_the_last_active_administrator_cannot_be_deactivated(): void
    {
        $admin = $this->primaryAdmin();
        $this->assertTrue($admin->isSuperAdmin());

        // فاعل آخر يملك m09.record ولا يملك دور «مدير عام»، وإلا
        // كان هو نفسه المدير الثاني فينجح التعطيل.
        $officer = $this->userWithPermissions([
            ['module' => 'M09', 'key' => 'm09.screen'],
            ['module' => 'M09', 'key' => 'm09.record'],
        ], $this->primaryOrg());

        $this->assertCount(1, User::where('organization_id', $this->primaryOrg()->id)
            ->where('is_active', true)
            ->whereHas('roleAssignments', fn ($q) => $q->whereHas('role', fn ($r) => $r->where('key', 'super-admin')))
            ->get());

        $this->patchJson('/api/v1/team/members/'.$admin->id, ['is_active' => false], $this->tokenFor($officer))
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', ErrorCode::LAST_ADMIN);

        $this->assertTrue((bool) $admin->fresh()->is_active);

        // بمدير نشط ثانٍ يصبح التعطيل ممكناً. القاعدة تُقاس
        // بالعدد لا بكون الفاعل مديراً.
        $second = $this->memberInPrimaryOrg();
        RoleUser::create([
            'organization_id' => $this->primaryOrg()->id,
            'user_id' => $second->id,
            'role_id' => Role::where('key', 'super-admin')->value('id'),
        ]);

        $this->patchJson('/api/v1/team/members/'.$admin->id, ['is_active' => false], $this->tokenFor($officer))
            ->assertOk()
            ->assertJsonPath('data.is_active', false);
    }

    public function test_a_password_reset_requires_confirmation_and_returns_no_secret(): void
    {
        $member = $this->memberInPrimaryOrg();

        $this->postJson('/api/v1/team/members/'.$member->id.'/password', [
            'password' => 'new-secret-1',
        ], $this->admin())->assertStatus(422);

        $response = $this->postJson('/api/v1/team/members/'.$member->id.'/password', [
            'password' => 'new-secret-1',
            'password_confirmation' => 'new-secret-1',
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.password_reset', true);

        // لا ترجع العضو ولا كلمة المرور: التسريب في السجلات.
        $this->assertNull($response->json('data'));
        $this->assertStringNotContainsString('new-secret-1', $response->getContent());

        $this->assertTrue(Hash::check('new-secret-1', $member->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'team.member_password_reset', 'entity_id' => $member->id]);
    }

    public function test_an_empty_member_patch_is_a_no_op_not_a_validation_error(): void
    {
        $member = $this->memberInPrimaryOrg();
        $before = $member->fresh()->only(['name', 'locale', 'is_active']);

        $this->patchJson('/api/v1/team/members/'.$member->id, [], $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.unchanged', true);

        $this->assertEquals($before, $member->fresh()->only(['name', 'locale', 'is_active']));
    }

    /* ------------------------------------------------------------------ */
    /* الأدوار */
    /* ------------------------------------------------------------------ */

    public function test_a_custom_role_is_created_with_a_derived_key(): void
    {
        $response = $this->postJson('/api/v1/team/roles', [
            'name' => 'Admissions Officer',
        ], $this->admin())
            ->assertCreated()
            ->assertJsonPath('data.key', 'admissions-officer')
            ->assertJsonPath('data.is_system', false)
            ->assertJsonPath('data.is_protected', false);

        $this->assertNotNull($response->json('data.id'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'team.role_created']);
    }

    public function test_a_duplicate_role_key_is_a_conflict(): void
    {
        $this->postJson('/api/v1/team/roles', ['name' => 'Anything', 'key' => 'admissions-officer'], $this->admin())
            ->assertCreated();

        $this->postJson('/api/v1/team/roles', ['name' => 'Other', 'key' => 'admissions-officer'], $this->admin())
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', ErrorCode::ROLE_KEY_EXISTS);
    }

    public function test_role_permissions_are_replaced_wholesale(): void
    {
        $role = $this->customRole();

        $this->putJson('/api/v1/team/roles/'.$role->id.'/permissions', [
            'permissions' => ['m09.members.manage', 'm09.audit.view'],
        ], $this->admin())
            ->assertOk();

        $this->assertEqualsCanonicalizing(
            ['m09.audit.view', 'm09.members.manage'],
            $this->getJson('/api/v1/team?tab=roles', $this->admin())
                ->json('data.roles.'.($this->roleIndex($role)).'.permissions'),
        );

        // القائمة كاملة: ما لم يُرسَل يُنزع. لا يظن العميل أنه أضاف.
        $this->putJson('/api/v1/team/roles/'.$role->id.'/permissions', [
            'permissions' => ['m09.audit.view'],
        ], $this->admin())->assertOk();

        $this->assertSame(
            ['m09.audit.view'],
            $this->getJson('/api/v1/team?tab=roles', $this->admin())
                ->json('data.roles.'.($this->roleIndex($role)).'.permissions'),
        );

        $this->putJson('/api/v1/team/roles/'.$role->id.'/permissions', [
            'permissions' => [],
        ], $this->admin())->assertOk();

        $this->assertSame([], $role->fresh()->permissions()->pluck('permissions.key')->all());
    }

    public function test_an_unknown_permission_key_is_named_instead_of_silently_dropped(): void
    {
        $role = $this->customRole();

        // خطأ إملائي في اسم الصلاحية. النسخة السابقة كانت whereIn
        // فتسقط المفتاح المجهول وترد 200، فيبقى الدور بلا
        // الصلاحية التي ظنّ العميل أنه أعطاها.
        $response = $this->putJson('/api/v1/team/roles/'.$role->id.'/permissions', [
            'permissions' => ['m09.member.manage'],
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'permissions');

        $this->assertStringContainsString(
            'm09.member.manage',
            $response->json('errors.0.messages.0'),
        );

        $this->assertSame([], $role->fresh()->permissions()->pluck('permissions.key')->all());
    }

    public function test_permissions_must_be_present_even_when_empty(): void
    {
        // الغياب ليس «لا صلاحيات»: يميّزه العميل. يبقى دور بلا
        // شيء قابل للكتابة، لا خطأ صياغة.
        $this->putJson('/api/v1/team/roles/'.$this->customRole()->id.'/permissions', [], $this->admin())
            ->assertStatus(422);
    }

    public function test_a_protected_role_cannot_be_updated_or_deleted(): void
    {
        $super = Role::where('key', 'super-admin')->firstOrFail();
        $this->assertTrue($super->is_system);

        // 409 لا 403: الطلب ليس خطأ صلاحية — الحارس قد يملك
        // m09.record كاملاً. الدور موجود، بل هو للقراءة فقط.
        $this->patchJson('/api/v1/team/roles/'.$super->id, ['name' => 'Hijacked'], $this->admin())
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', ErrorCode::PROTECTED_ROLE);

        $this->putJson('/api/v1/team/roles/'.$super->id.'/permissions', [
            'permissions' => ['m09.audit.view'],
        ], $this->admin())
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', ErrorCode::PROTECTED_ROLE);

        $this->deleteJson('/api/v1/team/roles/'.$super->id, [], $this->admin())
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', ErrorCode::PROTECTED_ROLE);

        $this->assertNotSame('Hijacked', $super->fresh()->name);
        $this->assertDatabaseHas('roles', ['id' => $super->id]);
    }

    public function test_an_assigned_role_cannot_be_deleted(): void
    {
        $role = $this->customRole();
        RoleUser::create([
            'organization_id' => $this->primaryOrg()->id,
            'user_id' => $this->memberInPrimaryOrg()->id,
            'role_id' => $role->id,
        ]);

        $this->deleteJson('/api/v1/team/roles/'.$role->id, [], $this->admin())
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', ErrorCode::ROLE_IN_USE);

        $this->assertDatabaseHas('roles', ['id' => $role->id]);
    }

    public function test_an_unassigned_role_is_deleted_with_its_audit_row(): void
    {
        $role = $this->customRole();

        $this->deleteJson('/api/v1/team/roles/'.$role->id, [], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.id', $role->id)
            ->assertJsonPath('meta.deleted', true);

        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'team.role_deleted', 'entity_id' => $role->id]);
    }

    /* ------------------------------------------------------------------ */
    /* نطاق الوصول */
    /* ------------------------------------------------------------------ */

    public function test_a_branch_list_narrows_the_scope(): void
    {
        $branches = Branch::where('organization_id', $this->primaryOrg()->id)->orderBy('id')->limit(2)->pluck('id');
        $member = $this->memberInPrimaryOrg();

        $this->postJson('/api/v1/team/scopes', [
            'user_id' => $member->id,
            'role_id' => $this->customRole()->id,
            'branches' => $branches->all(),
        ], $this->admin())
            ->assertCreated()
            ->assertJsonPath('data.covers_all_branches', false)
            ->assertJsonPath('data.branch_count', 2);

        $assignment = RoleUser::where('user_id', $member->id)->firstOrFail();

        // القائمة تأتي مصفوفة، والخدمة تقرأها مفاتيح كما في
        // الـ checkbox. لولا التحويل لكانت المفاتيح 0 و 1.
        $this->assertEqualsCanonicalizing(
            $branches->map(fn ($id) => (string) $id)->all(),
            $assignment->branch_scope,
        );
    }

    public function test_omitting_branches_means_every_branch(): void
    {
        $member = $this->memberInPrimaryOrg();

        $this->postJson('/api/v1/team/scopes', [
            'user_id' => $member->id,
            'role_id' => $this->customRole()->id,
        ], $this->admin())
            ->assertCreated()
            ->assertJsonPath('data.covers_all_branches', true)
            ->assertJsonPath('data.branch_count', null);
    }

    public function test_a_branch_belonging_to_another_organization_is_rejected_not_widened_to_all(): void
    {
        // أثمن اختبار في M09. النسخة السابقة كانت تُسقط كل
        // المعرّفات غير المملوكة ثم ترجع null، ودلالة null هي
        // «كل الفروع»: طلبٌ مرفوضٌ كان يمنح كل الصلاحيات.
        $rival = $this->rivalTenant(['M09']);
        $member = $this->memberInPrimaryOrg();
        $role = $this->customRole();

        $response = $this->postJson('/api/v1/team/scopes', [
            'user_id' => $member->id,
            'role_id' => $role->id,
            'branches' => [$rival['branch']->id],
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'branches');

        // يُسمّى المعرّف المرفوض: «خطأ في الإدخال» بلا تسمية لا
        // يصلح أصله أحد.
        $this->assertStringContainsString((string) $rival['branch']->id, $response->json('errors.0.messages.0'));

        $this->assertDatabaseMissing('role_user', ['user_id' => $member->id]);
    }

    public function test_a_branch_list_mixing_own_and_foreign_is_rejected_entirely(): void
    {
        $rival = $this->rivalTenant(['M09']);
        $own = Branch::where('organization_id', $this->primaryOrg()->id)->firstOrFail();
        $member = $this->memberInPrimaryOrg();

        $this->postJson('/api/v1/team/scopes', [
            'user_id' => $member->id,
            'role_id' => $this->customRole()->id,
            'branches' => [$own->id, $rival['branch']->id],
        ], $this->admin())->assertStatus(422);

        // لا حفظ جزئي: طلب واحد، لا صفّ بنصف ما طُلب.
        $this->assertDatabaseMissing('role_user', ['user_id' => $member->id]);
    }

    public function test_a_member_from_another_organization_cannot_receive_a_scope(): void
    {
        // كانت ثغرة كتابة عابرة للمستأجر: المتحكم كان يتحقق بـ
        // exists بلا مؤسسة، فينشئ صفاً organization_id فيه لك
        // و user_id لعضوهم — فينال عضوهم صلاحياتك.
        $rival = $this->rivalTenant(['M09']);
        $role = $this->customRole();

        $this->postJson('/api/v1/team/scopes', [
            'user_id' => $rival['user']->id,
            'role_id' => $role->id,
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'user_id');

        // لا صفّ يربط عضوهم بدورك: هذا ما كان يسرّب الصلاحيات.
        $this->assertDatabaseMissing('role_user', [
            'user_id' => $rival['user']->id,
            'role_id' => $role->id,
        ]);

        // ولا صفّ جديد باسم مؤسستك يشير إلى عضوهم.
        $this->assertSame(0, RoleUser::where('organization_id', $this->primaryOrg()->id)
            ->where('user_id', $rival['user']->id)
            ->count());
    }

    public function test_a_role_from_another_organization_cannot_be_assigned(): void
    {
        $rival = $this->rivalTenant(['M09']);

        $this->postJson('/api/v1/team/scopes', [
            'user_id' => $this->memberInPrimaryOrg()->id,
            'role_id' => $rival['role']->id,
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'role_id');
    }

    public function test_a_system_role_is_assignable_because_it_is_shared(): void
    {
        // الأدوار النظامية organization_id فيها فارغ، فشرط
        // العزل لازم أن ينفّذ orWhereNull وإلا صار «مدير عام»
        // غير متاح لأحد.
        $super = Role::where('key', 'super-admin')->firstOrFail();
        $this->assertNull($super->organization_id);

        $this->postJson('/api/v1/team/scopes', [
            'user_id' => $this->memberInPrimaryOrg()->id,
            'role_id' => $super->id,
        ], $this->admin())->assertCreated();
    }

    public function test_a_scope_is_updated_and_removed(): void
    {
        $member = $this->memberInPrimaryOrg();
        $role = $this->customRole();

        $assignmentId = $this->postJson('/api/v1/team/scopes', [
            'user_id' => $member->id,
            'role_id' => $role->id,
        ], $this->admin())->assertCreated()->json('data.id');

        $other = $this->customRole('Second Role');

        $this->patchJson('/api/v1/team/scopes/'.$assignmentId, [
            'role_id' => $other->id,
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.role_id', $other->id);

        $this->assertDatabaseHas('audit_logs', ['action' => 'team.scope_updated', 'entity_id' => $assignmentId]);

        $this->deleteJson('/api/v1/team/scopes/'.$assignmentId, [], $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.deleted', true);

        $this->assertDatabaseMissing('role_user', ['id' => $assignmentId]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'team.scope_removed', 'entity_id' => $assignmentId]);
    }

    public function test_the_last_super_admin_assignment_cannot_be_removed(): void
    {
        $admin = $this->primaryAdmin();

        $assignment = RoleUser::where('user_id', $admin->id)
            ->where('role_id', Role::where('key', 'super-admin')->value('id'))
            ->firstOrFail();

        $this->deleteJson('/api/v1/team/scopes/'.$assignment->id, [], $this->admin())
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', ErrorCode::LAST_ADMIN);

        $this->assertDatabaseHas('role_user', ['id' => $assignment->id]);
    }

    /* ------------------------------------------------------------------ */
    /* العزل */
    /* ------------------------------------------------------------------ */

    public function test_every_write_rejects_a_rival_record_with_404(): void
    {
        $rival = $this->rivalTenant(['M09']);
        $headers = $this->admin();

        $rivalMember = $rival['user'];
        $rivalRole = $rival['role'];
        $rivalScope = RoleUser::where('user_id', $rivalMember->id)->firstOrFail();

        $permissionCountBefore = $rivalRole->permissions()->count();

        // 404 لا 403: وجود السجل لا يُكشف لمستأجر آخر.
        $this->patchJson('/api/v1/team/members/'.$rivalMember->id, ['name' => 'Hijacked'], $headers)->assertNotFound();
        $this->postJson('/api/v1/team/members/'.$rivalMember->id.'/password', [
            'password' => 'stolen-123', 'password_confirmation' => 'stolen-123',
        ], $headers)->assertNotFound();
        $this->patchJson('/api/v1/team/roles/'.$rivalRole->id, ['name' => 'Hijacked'], $headers)->assertNotFound();
        $this->putJson('/api/v1/team/roles/'.$rivalRole->id.'/permissions', [
            'permissions' => ['m09.members.manage'],
        ], $headers)->assertNotFound();
        $this->deleteJson('/api/v1/team/roles/'.$rivalRole->id, [], $headers)->assertNotFound();
        $this->patchJson('/api/v1/team/scopes/'.$rivalScope->id, [
            'role_id' => $rivalRole->id,
        ], $headers)->assertNotFound();
        $this->deleteJson('/api/v1/team/scopes/'.$rivalScope->id, [], $headers)->assertNotFound();

        $this->assertNotSame('Hijacked', $rivalMember->fresh()->name);
        $this->assertNotSame('Hijacked', $rivalRole->fresh()->name);
        $this->assertTrue(Hash::check('password', $rivalMember->fresh()->password));
        $this->assertDatabaseHas('role_user', ['id' => $rivalScope->id]);
        $this->assertSame($permissionCountBefore, $rivalRole->fresh()->permissions()->count());
    }

    public function test_reads_never_include_a_rival_record(): void
    {
        $rival = $this->rivalTenant(['M09']);

        $memberIds = $this->getJson('/api/v1/team?tab=members', $this->admin())
            ->assertOk()
            ->json('data.members.*.id');

        $roleIds = $this->getJson('/api/v1/team?tab=roles', $this->admin())
            ->assertOk()
            ->json('data.roles.*.id');

        $scopeIds = $this->getJson('/api/v1/team?tab=scope', $this->admin())
            ->assertOk()
            ->json('data.assignments.*.id');

        $this->assertEmpty(array_intersect($memberIds, [$rival['user']->id]));
        $this->assertEmpty(array_intersect($roleIds, [$rival['role']->id]));
        $this->assertEmpty(array_intersect($scopeIds, [
            RoleUser::where('user_id', $rival['user']->id)->value('id'),
        ]));

        // الأدوار النظامية مشتركة فهي تظهر لينا وله — وهذا
        // مقصود، فوجودها لا يسرّب شيئاً من مؤسسته.
        $this->assertContains(
            Role::where('key', 'super-admin')->value('id'),
            $roleIds,
        );
    }

    public function test_the_audit_tab_cannot_leak_another_organizations_logs(): void
    {
        $rival = $this->rivalTenant(['M09']);

        AuditLog::create([
            'organization_id' => $rival['org']->id,
            'module' => 'M09',
            'action' => 'team.role_deleted',
            'entity_type' => 'role',
            'entity_id' => 999,
            'user_id' => $rival['user']->id,
        ]);

        $logs = $this->getJson('/api/v1/team?tab=audit', $this->admin())
            ->assertOk()
            ->json('data.audit_logs');

        // لا يُكشف سجل خارج مؤسستك: لا بالمعرّف ولا بمستخدمه.
        $this->assertNotContains(999, collect($logs)->pluck('entity_id')->all());
        $this->assertNotContains($rival['user']->id, collect($logs)->pluck('user_id')->all());

        // ولا تُسرَّب نسبةُ سجلٍ غريب لنا: العدّاد كلّه لنا.
        $this->assertSame(count($logs), AuditLog::where('organization_id', $this->primaryOrg()->id)->count());
    }

    /* ------------------------------------------------------------------ */
    /* الصلاحيات */
    /* ------------------------------------------------------------------ */

    public function test_reading_requires_the_screen_permission(): void
    {
        $user = $this->userWithPermissions([
            ['module' => 'M01', 'key' => 'm01.screen'],
        ], $this->primaryOrg());

        $this->getJson('/api/v1/team', $this->tokenFor($user))
            ->assertForbidden()
            ->assertJsonPath('errors.0.code', ErrorCode::NO_SCREEN_PERMISSION);
    }

    public function test_writing_requires_the_record_permission(): void
    {
        $user = $this->userWithPermissions([
            ['module' => 'M09', 'key' => 'm09.screen'],
        ], $this->primaryOrg());

        $headers = $this->tokenFor($user);

        // يقرأ…
        $this->getJson('/api/v1/team', $headers)->assertOk();

        // …ولا يكتب.
        $this->postJson('/api/v1/team/members', [
            'name' => 'Should Fail',
            'email' => 'nope@example.test',
        ], $headers)
            ->assertForbidden()
            ->assertJsonPath('errors.0.code', ErrorCode::NO_MODULE_PERMISSION)
            ->assertJsonPath('meta.required_permission', 'm09.record');

        $this->assertDatabaseMissing('users', ['email' => 'nope@example.test']);
    }

    public function test_guests_are_rejected_with_401(): void
    {
        $this->getJson('/api/v1/team')->assertUnauthorized();
        $this->postJson('/api/v1/team/members', ['name' => 'X', 'email' => 'x@example.test'])->assertUnauthorized();
    }

    /* ------------------------------------------------------------------ */
    /* مساعدات */
    /* ------------------------------------------------------------------ */

    private function memberInPrimaryOrg(): User
    {
        $user = User::create([
            'name' => 'Ordinary Member',
            'email' => 'member-'.Str::random(6).'@example.test',
            'password' => 'password',
            'organization_id' => $this->primaryOrg()->id,
            'is_active' => true,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    private function customRole(string $name = 'Custom Role'): Role
    {
        return Role::create([
            'organization_id' => $this->primaryOrg()->id,
            'name' => $name,
            'key' => Str::slug($name, '-').'-'.Str::random(4),
            'is_system' => false,
        ]);
    }

    /** موضع دور داخل قائمة تبويب الأدوار — الطلب يغيّر الحالة. */
    private function roleIndex(Role $role): int
    {
        $ids = collect($this->getJson('/api/v1/team?tab=roles', $this->admin())->json('data.roles'))
            ->pluck('id')
            ->all();

        return (int) array_search($role->id, $ids, true);
    }
}
