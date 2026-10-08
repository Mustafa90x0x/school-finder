<?php

namespace App\Services;

use App\Exceptions\DomainRuleViolation;
use App\Exceptions\ErrorCode;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use App\Support\NewMember;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * الفريق والصلاحيات M09 — الأعضاء والأدوار ونطاق الوصول وسجل التدقيق.
 * قواعد المرجع: الأدوار النظامية للقراءة فقط؛ لا تعطيل للمستخدم الحالي؛
 * لا إزالة لآخر تعيين مالك دور «مدير عام» (منع قفل النظام)؛
 * نطاق الوصول = كل الفروع أو قائمة فروع محددة.
 */
class TeamService
{
    public function __construct(private AuditLogService $audit)
    {
    }

    /* ------------------------------------------------------------------ */
    /* ثوابت                                                                */
    /* ------------------------------------------------------------------ */

    public static function levels(): array
    {
        return config('schoolfinder.team.levels', ['screen', 'record', 'link', 'export', 'document']);
    }

    public static function protectedRoleKeys(): array
    {
        return config('schoolfinder.team.protected_role_keys', ['super-admin', 'admissions-manager']);
    }

    public static function isProtectedRole(Role $role): bool
    {
        return $role->is_system || in_array($role->key, self::protectedRoleKeys(), true);
    }

    /* ------------------------------------------------------------------ */
    /* الأعضاء                                                              */
    /* ------------------------------------------------------------------ */

/**
     * إنشاء عضو.
     *
     * كلمة المرور الابتدائية **مولَّدة** ولا تُعطى من إعدادات.
     * الثابت `changeme123` كان يُسلَّم لكل عضو في كل مؤسسة: سرٌّ
     * واحد منشور في هذا المستودع، فدخول أي حساب موظف لا يحتاج
     * تخميناً. التوليد لكل عضو يزيل المعرفةَ المشتركة، والعرض
     * ولمرة واحدة يجعل التسليم ممكناً بلا حفظها.
     *
     * تُعاد الكلمة في `NewMember` ولا تُحفظ إلا مُجزَّأة. العمود
     * `must_change_password` يسجّل أن الكلمة مولَّدة، وفرض التغيير
     * سياسةُ مؤسسة لا قرارُ عمود.
     */
    public function createMember(User $actor, array $data): NewMember
    {
        $given = $data['password'] ?? null;

        // 16 محرفاً من `Str::password`:Signer random_bytes مقوَّى،
        // وطول يجعله خارج مدى القواميس القصيرة الشائعة.
        $initial = $given ?: Str::password(16, true, true, true, false);

        $user = User::create([
            'name' => $data['name'],
            'email' => Str::lower($data['email']),
            'password' => $initial,
            'locale' => $data['locale'] ?? 'ar',
            'is_active' => true,
            'must_change_password' => $given === null,
            'organization_id' => $actor->organization_id,
        ]);

        $this->audit->log(
            'team.member_created',
            'M09',
            $user->getMorphClass(),
            $user->getKey(),
            null,
            [
                'name' => $user->name,
                'email' => $user->email,
                // لا تُسجَّل الكلمة ولا أثر يشير إليها: سجل التدقيق
                // يُقرأ من위가 على نطاق واسع.
                'generated_password' => $given === null,
            ],
            $actor->id,
            $actor->organization_id,
        );

        return new NewMember($user, $given === null ? $initial : null);
    }

    public function updateMember(User $actor, User $user, array $data): User
    {
        $old = $user->only(['name', 'locale']);

        $user->update([
            'name' => $data['name'],
            'locale' => $data['locale'] ?? $old['locale'],
        ]);

        $new = $user->only(['name', 'locale']);

        if ($old !== $new) {
            $this->audit->log(
                'team.member_updated',
                'M09',
                $user->getMorphClass(),
                $user->getKey(),
                $old,
                $new,
                $actor->id,
                $actor->organization_id,
            );
        }

        return $user;
    }

    public function toggleMember(User $actor, User $user): User
    {
        if ($user->is($actor)) {
            throw DomainRuleViolation::make(
                ErrorCode::CANNOT_MODIFY_SELF,
                ['member_form' => __('messages.team.self_toggle_error')],
            );
        }

        $isActive = ! (bool) $user->is_active;

        // لا تعطيل لآخر عضو نشط يملك دور «مدير عام» في المؤسسة (منع قفل النظام).
        if (! $isActive && $user->isSuperAdmin()) {
            $activeAdmins = User::query()
                ->where('organization_id', $actor->organization_id)
                ->where('is_active', true)
                ->whereHas('roleAssignments', fn ($q) => $q->whereHas('role', fn ($r) => $r->where('key', 'super-admin')))
                ->count();

            if ($activeAdmins <= 1) {
                throw DomainRuleViolation::make(
                    ErrorCode::LAST_ADMIN,
                    ['member_form' => __('messages.team.last_admin_error')],
                );
            }
        }

        // M09 S01: التعطيل القديم = «معلق»، والتفعيل يمحو التعليق والإلغاء معاً.
        $user->forceFill([
            'is_active' => $isActive,
            'suspended_at' => $isActive ? null : now(),
            'revoked_at' => null,
        ])->save();

        $this->audit->log(
            $isActive ? 'team.member_activated' : 'team.member_deactivated',
            'M09',
            $user->getMorphClass(),
            $user->getKey(),
            ['is_active' => $isActive],
            ['is_active' => $isActive],
            $actor->id,
            $actor->organization_id,
        );

        return $user;
    }

    public function resetPassword(User $actor, User $user, string $password): User
    {
        $user->update(['password' => $password]);

        $this->audit->log(
            'team.member_password_reset',
            'M09',
            $user->getMorphClass(),
            $user->getKey(),
            ['note' => 'password_changed'],
            null,
            $actor->id,
            $actor->organization_id,
        );

        return $user;
    }

    /* ------------------------------------------------------------------ */
    /* الأدوار                                                              */
    /* ------------------------------------------------------------------ */

    public function createRole(User $actor, array $data): Role
    {
        $key = (string) Str::of($data['key'] ?? Str::slug($data['name'], '-'))->lower()->limit(40, '');

        $exists = Role::where('organization_id', $actor->organization_id)->where('key', $key)->exists();

        if ($exists) {
            throw DomainRuleViolation::make(
                ErrorCode::ROLE_KEY_EXISTS,
                ['role_form' => __('messages.team.role_key_exists')],
            );
        }

        $role = Role::create([
            'organization_id' => $actor->organization_id,
            'name' => $data['name'],
            'key' => $key,
            'description' => $data['description'] ?? null,
            'is_system' => false,
        ]);

        $this->audit->log(
            'team.role_created',
            'M09',
            $role->getMorphClass(),
            $role->getKey(),
            null,
            $role->only(['name', 'key', 'description']),
            $actor->id,
            $actor->organization_id,
        );

        return $role;
    }

    public function updateRole(User $actor, Role $role, array $data): Role
    {
        // كان يُرجع الدور بلا عمل عند ROLE محمي. صمتٌ في صنف خدمة
        // يُستدعى من مسار يظن أنه كتب: الـ API كان سيرد 200 ببيانات
        // لم تتغيّر، فلا يعرف العميل أن دوره للقراءة فقط.
        if (self::isProtectedRole($role)) {
            throw DomainRuleViolation::make(
                ErrorCode::PROTECTED_ROLE,
                ['role_form' => __('messages.team.role_protected_error')],
            );
        }

        $old = $role->only(['name', 'description']);

        $role->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
        ]);

        $this->audit->log(
            'team.role_updated',
            'M09',
            $role->getMorphClass(),
            $role->getKey(),
            $old,
            $role->only(['name', 'description']),
            $actor->id,
            $actor->organization_id,
        );

        return $role;
    }

    public function syncRolePermissions(User $actor, Role $role, array $permissionKeys): Role
    {
        if (self::isProtectedRole($role)) {
            throw DomainRuleViolation::make(
                ErrorCode::PROTECTED_ROLE,
                ['role_form' => __('messages.team.role_protected_error')],
            );
        }

        $old = $role->permissions()->pluck('permissions.key')->sort()->values()->all();

        // مفتاح مجهول كان يُسقط بصمت: whereIn يمرّر الموجود فقط،
        // فخطأ إملائي في اسم الصلاحية (m09.member.manage بدل
        // m09.members.manage) كان يُنقص الدور بلا خطأ، وتردّ
        // الواجهة 200 بينما العضو لا يستطيع الإدارة. الآن يُسمّى.
        $known = Permission::whereIn('key', $permissionKeys)
            ->pluck('key', 'id');

        // يُزامَن بالمفاتيح المعروفة نفسها لا بما رُدّ من قاعدة
        // البيانات: مزامنة مدخلات الطلب مباشرةً كانت تمرّر مفتاحاً
        // نصياً في عمود permission_id، فلا يبقى خطأ صامتاً فحسب بل
        // خطأ قاعدة بيانات.
        $unknown = array_values(array_diff($permissionKeys, $known->values()->all()));

        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'permissions' => [__('messages.team.unknown_permission_keys', ['keys' => implode(', ', $unknown)])],
            ]);
        }

        // حدود التفويض: لا يُضاف إلى دور مفتاح لا يملكه الفاعل (الإزالة لا تمنح شيئاً فلا تُقيَّد).
        app(Team\DelegationGuard::class)->assertCanGrantKeys($actor, array_values(array_diff($known->values()->all(), $old)));

        $role->permissions()->sync($known->keys()->all());

        $new = $role->permissions()->pluck('permissions.key')->sort()->values()->all();

        if ($old !== $new) {
            $this->audit->log(
                'team.role_permissions_updated',
                'M09',
                $role->getMorphClass(),
                $role->getKey(),
                ['permissions' => $old],
                ['permissions' => $new],
                $actor->id,
                $actor->organization_id,
            );
        }

        return $role;
    }

    public function deleteRole(User $actor, Role $role): void
    {
        if (self::isProtectedRole($role)) {
            throw DomainRuleViolation::make(
                ErrorCode::PROTECTED_ROLE,
                ['role_form' => __('messages.team.role_protected_error')],
            );
        }

        if (RoleUser::where('role_id', $role->id)->exists()) {
            throw DomainRuleViolation::make(
                ErrorCode::ROLE_IN_USE,
                ['role_form' => __('messages.team.role_assigned_error')],
            );
        }

        $this->audit->log(
            'team.role_deleted',
            'M09',
            $role->getMorphClass(),
            $role->getKey(),
            $role->only(['name', 'key']),
            null,
            $actor->id,
            $actor->organization_id,
        );

        $role->delete();
    }

    /* ------------------------------------------------------------------ */
    /* نطاق الوصول                                                          */
    /* ------------------------------------------------------------------ */

    public function storeScope(User $actor, array $data): RoleUser
    {
        $userId = $data['user_id'];
        $roleId = $data['role_id'];

        $this->assertOwnMember($actor, $userId);
        $role = $this->assertUsableRole($actor, $roleId);

        $branchScope = $this->resolveBranchScope($actor->organization_id, $data);

        $guard = app(Team\DelegationGuard::class);
        $guard->assertCanGrantRole($actor, $role);
        $guard->assertCanGrantBranches($actor, $branchScope);

        // لا فحص آخر مدير هنا عمداً. إنشاءُ تعيين «مدير عام» يزيد
        // عدد المديرين، فلا يمكن أن يقفل النظام. الفحص في
        // التحديث والحذف فقط. وكان وجوده هنا مميتاً: guardLastAdmin
        // يستثني id التعيين بـ «!= null»، و SQL لا يطابق أي صف مع
        // NULL، فأي إنشاء بدور مدير عام كان يرتدّ دائماً.
        $assignment = RoleUser::create([
            'organization_id' => $actor->organization_id,
            'user_id' => $userId,
            'role_id' => $roleId,
            'branch_scope' => $branchScope,
        ]);

        $this->audit->log(
            'team.scope_created',
            'M09',
            $assignment->getMorphClass(),
            $assignment->getKey(),
            null,
            [
                'user_id' => $userId,
                'role_id' => $roleId,
                'branch_scope' => $branchScope,
            ],
            $actor->id,
            $actor->organization_id,
        );

        return $assignment;
    }

    public function updateScope(User $actor, RoleUser $assignment, array $data): RoleUser
    {
        $old = $assignment->only(['user_id', 'role_id', 'branch_scope']);

        $this->assertOwnMember($actor, $old['user_id']);
        $role = $this->assertUsableRole($actor, $data['role_id']);

        $branchScope = $this->resolveBranchScope($actor->organization_id, $data, $assignment);

        // تعارض تحرير متزامن (M09 S03): إن حمل الطلب نسخة السجل التي فُتحت ثم عدّلها غيره، لا يُكتب فوقها.
        if (! empty($data['expected_updated_at'])
            && optional($assignment->updated_at)->toIso8601String() !== \Illuminate\Support\Carbon::parse($data['expected_updated_at'])->toIso8601String()) {
            throw \App\Exceptions\DomainRuleViolation::make('EDIT_CONFLICT', [
                'scope_conflict' => __('m09m10.scope.conflict_error'),
            ]);
        }

        $guard = app(Team\DelegationGuard::class);
        if ((int) $role->id !== (int) $assignment->role_id) {
            $guard->assertCanGrantRole($actor, $role);
        }
        if ($branchScope !== $assignment->branch_scope) {
            $guard->assertCanGrantBranches($actor, $branchScope);
        }

        $this->guardLastAdmin($actor, $role, $assignment);

        $assignment->update([
            'role_id' => $data['role_id'],
            'branch_scope' => $branchScope,
        ]);

        $this->audit->log(
            'team.scope_updated',
            'M09',
            $assignment->getMorphClass(),
            $assignment->getKey(),
            $old,
            $assignment->only(['user_id', 'role_id', 'branch_scope']),
            $actor->id,
            $actor->organization_id,
        );

        return $assignment->fresh();
    }

    public function removeScope(User $actor, RoleUser $assignment): void
    {
        $role = $assignment->role;

        $this->guardLastAdmin($actor, $role, $assignment);

        $this->audit->log(
            'team.scope_removed',
            'M09',
            $assignment->getMorphClass(),
            $assignment->getKey(),
            $assignment->only(['user_id', 'role_id', 'branch_scope']),
            null,
            $actor->id,
            $actor->organization_id,
        );

        $assignment->delete();
    }

    /* ------------------------------------------------------------------ */
    /* سجل التدقيق                                                          */
    /* ------------------------------------------------------------------ */

    public function auditLogs(int $organizationId, ?string $module = null, ?string $search = null, int $limit = 200)
    {
        return AuditLog::query()
            ->where('organization_id', $organizationId)
            ->when($module && isset(config('schoolfinder.modules')[$module]), fn ($q) => $q->where('module', $module))
            ->when($search, fn ($q) => $q->where(function ($w) use ($search) {
                $w->where('action', 'like', "%{$search}%")
                    ->orWhere('entity_type', 'like', "%{$search}%")
                    ->orWhere('entity_id', 'like', "%{$search}%");
            }))
            ->with('user:id,name,email')
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /* ------------------------------------------------------------------ */
    /* مساعدون                                                              */
    /* ------------------------------------------------------------------ */

    /**
     * S-1 (docs/PDF_PAGES_1_26_AUDIT.md §6): نطاق الفروع لا يتسع إلى «كل الفروع» إلا بإشارة صريحة.
     *
     * دلالة branch_scope: null = كل فروع المؤسسة، [..] = هذه الفروع وحدها. لذا:
     *  - all_branches = true            ← null (كل الفروع)، ولا يجتمع مع قائمة فروع.
     *  - branches قائمة غير فارغة         ← تلك الفروع بعد التحقق أنها كلها للمؤسسة.
     *  - branches حاضرة وفارغة            ← مرفوضة (422) — الفراغ لا يوسّع الصلاحية أبداً.
     *  - branches غائبة عند التحديث       ← يبقى النطاق الحالي كما هو (تحديث الدور وحده لا يوسّع).
     *  - branches غائبة عند الإنشاء       ← مرفوضة؛ واجهة /api/v1 تترجم الغياب صراحةً إلى
     *                                       all_branches قبل الوصول هنا (عقد قديم موثّق، انظر
     *                                       Api\V1\TeamController::validateScope).
     *
     * $branchInput بصيغة الـ checkbox في الويب: المفاتيح معرّفات الفروع.
     *
     * @param  array{all_branches?: bool, branches?: array<int|string, mixed>|null}  $data
     */
    private function resolveBranchScope(int $organizationId, array $data, ?RoleUser $current = null): ?array
    {
        $all = (bool) ($data['all_branches'] ?? false);
        $provided = array_key_exists('branches', $data) && $data['branches'] !== null;
        $branchInput = $provided ? (array) $data['branches'] : [];
        unset($branchInput['_all']);
        $branchIds = array_keys($branchInput);

        if ($all) {
            if ($branchIds !== []) {
                throw ValidationException::withMessages([
                    'branches' => [__('messages.team.branches_all_conflict')],
                ]);
            }

            return null;
        }

        if (! $provided) {
            if ($current !== null) {
                return $current->branch_scope;
            }

            throw ValidationException::withMessages([
                'branches' => [__('messages.team.branches_required')],
            ]);
        }

        if ($branchIds === []) {
            throw ValidationException::withMessages([
                'branches' => [__('messages.team.branches_required')],
            ]);
        }

        $requested = array_values(array_unique(array_map('strval', $branchIds)));

        $valid = Branch::where('organization_id', $organizationId)
            ->whereIn('id', $requested)
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->values()
            ->all();

        // لا إسقاط صامت لمعرّفات غير صالحة. النسخة السابقة كانت
        // ترجع $valid ?: null، ودلالة null هي «كل الفروع». أي أن
        // طلب نطاق على فرع من مؤسسة أخرى — أو على معرّف غير
        // موجود — كان يُسقط كل المعرّفات فيرجع null، فيمنح كل
        // الفروع: رفضٌ يولّدصلاحيات. الآن يُسمّى المعرّف المرفوض.
        if (count($valid) !== count($requested)) {
            $rejected = array_values(array_diff($requested, $valid));

            throw ValidationException::withMessages([
                'branches' => [__('messages.team.branches_outside_organization', ['ids' => implode(', ', $rejected)])],
            ]);
        }

        return $valid;
    }

    /**
     * العضو يجب أن يكون من مؤسسة الفاعل.
     *
     * الفحص هنا في الخدمة لا في المتحكم مقصود: المتحكم يُنشئ
     * الصفّ بـ organization_id الخاص بالفاعل بينما user_id يأتي من
     * الطلب. فمستخدم مُعرّف من مؤسسة أخرى كان يُقبل، فيصير
     * سجلٌ في مؤسستك يشير إلى عضو من مؤسسة أخرى — ويتسع الخطر
     * معه: PermissionScopeService يقرأ roleAssignments بفلتر
     * المؤسسة، فيمنح ذلك العضو صلاحياتك وهو ليس في مؤسستك.
     */
    private function assertOwnMember(User $actor, int $userId): User
    {
        $user = User::where('organization_id', $actor->organization_id)
            ->whereKey($userId)
            ->first();

        if ($user === null) {
            throw ValidationException::withMessages([
                'user_id' => [__('messages.team.user_outside_organization')],
            ]);
        }

        return $user;
    }

    /**
     * الدور إمّا نظامي (organization_id فارغ) أو من مؤسسة الفاعل.
     *
     * الأدوار النظامية مشتركة بين كل المؤسسات، فشرط orWhereNull
     * ليس تنازلاً: هو ما يجعل «مدير عام» متاحاً لكل مستأجر.
     */
    private function assertUsableRole(User $actor, int $roleId): Role
    {
        $role = Role::whereKey($roleId)
            ->where(fn ($q) => $q->where('organization_id', $actor->organization_id)
                ->orWhereNull('organization_id'))
            ->first();

        if ($role === null) {
            throw ValidationException::withMessages([
                'role_id' => [__('messages.team.role_outside_organization')],
            ]);
        }

        return $role;
    }

    /**
     * الحارس نفسه يجب أن يبقى صحيحاً لو مُرّر $existing=null يوماً.
     * «id != NULL» لا يطابق أي صف في SQL، فيصير الاستثناء مُبطلاً
     * ويمنع التفعيل شرطاً غير موجود.
     */
    private function guardLastAdmin(User $actor, ?Role $role, ?RoleUser $existing): void
    {
        $isSuperAssignment = $role?->key === 'super-admin'
            || ($existing && $existing->role?->key === 'super-admin');

        if (! $isSuperAssignment) {
            return;
        }

        $otherActiveSuper = RoleUser::query()
            ->where('organization_id', $actor->organization_id)
            ->when($existing !== null, fn ($q) => $q->where('role_user.id', '!=', $existing->id))
            ->whereHas('role', fn ($r) => $r->where('key', 'super-admin'))
            ->whereHas('user', fn ($u) => $u->where('is_active', true))
            ->exists();

        if (! $otherActiveSuper) {
            throw DomainRuleViolation::make(
                ErrorCode::LAST_ADMIN,
                ['scope_form' => __('messages.team.last_admin_error')],
            );
        }
    }

    public static function permissionCatalog(): \Illuminate\Support\Collection
    {
        return Permission::query()
            ->orderBy('module')
            ->orderBy('level')
            ->get()
            ->groupBy('module');
    }
}