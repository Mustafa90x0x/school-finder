<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Exceptions\ErrorCode;
use App\Http\Api\ApiEnvelope;
use App\Http\Resources\AuditLogResource;
use App\Http\Resources\MemberResource;
use App\Http\Resources\RoleResource;
use App\Http\Resources\ScopeAssignmentResource;
use App\Models\Branch;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use App\Services\SettingService;
use App\Services\SubscriptionLimitWarning;
use App\Services\TeamService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * الفريق والصلاحيات — M09.
 *
 * أربعة تبويبات: members، roles، scope، audit — مطابقةً للويب.
 *
 * قرارات تختلف عمداً عن الويب:
 *
 * 1) لا يوجد «تبديل» في الـ API. POST /toggle بلا جسم هو رمي نرد:
 *    طلبان متزامنان يقلبان بعضهما. الحالة تُرسَل مطلقة في
 *    PATCH /members/{id} مع بقية حقول العضو، فيصير المسار
 *    قابلاً لإعادة الإرسال بلا أثر جانبي.
 *
 * 2) الصلاحيات تُطابق الويب تماماً: m09.screen للقراءة
 *    (بوابة المجموعة)، والكتابة m09.record أو المفتاح الإداري الأدق
 *    (m09.members.manage · m09.roles.manage · m09.scope.manage)،
 *    وتبويب التدقيق m09.audit.view أو m09.record — App\Support\M09M10\Access
 *    مصدر واحد للويب والـ API (لوحة التصميم ص 53–56).
 */
class TeamController extends ApiController
{
    public function __construct(
        private TeamService $team,
        private SubscriptionLimitWarning $limits,
    ) {}

    /* ------------------------------------------------------------------ */
    /* التبويبات */
    /* ------------------------------------------------------------------ */

    public function index(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M09', 'screen');

        $tab = $this->tab($request);

        return ApiEnvelope::item($this->{$tab}($request), [
            'tab' => $tab,
            'tabs' => $this->tabs(),
        ]);
    }

    public function filters(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M09', 'screen');

        $orgId = $this->organizationId($request);

        $permissionCatalog = [];

        foreach (TeamService::permissionCatalog() as $module => $permissions) {
            $permissionCatalog[$module] = $permissions
                ->map(fn ($permission) => [
                    'key' => $permission->key,
                    'name' => $permission->name,
                    'level' => $permission->level,
                ])
                ->values()
                ->all();
        }

        return ApiEnvelope::item([
            'branches' => Branch::where('organization_id', $orgId)
                ->orderBy('sort')
                ->orderBy('id')
                ->get(['id', 'name', 'code', 'is_active']),

            'modules' => collect(config('schoolfinder.modules'))
                ->map(fn ($label, $code) => ['code' => $code, 'label' => $label])
                ->values()
                ->all(),

            'permissions' => $permissionCatalog,
            'levels' => TeamService::levels(),
            'protected_role_keys' => TeamService::protectedRoleKeys(),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* الأعضاء */
    /* ------------------------------------------------------------------ */

    public function storeMember(Request $request): JsonResponse
    {
        $this->assertTeamWrite($request, 'members');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:120', Rule::unique('users', 'email')],
            'password' => ['nullable', ...app(SettingService::class)->passwordRules($request->user()->organization)],
            'locale' => ['nullable', Rule::in(['ar', 'en'])],
        ]);

        $created = $this->team->createMember($request->user(), $data);
        $member = $created->user;

        // `initial_password` لمرة واحدة: تُولَّد ولا تُحفظ إلا مجزّأة،
        // فبدون عرضها لا سبيل لتسليمها، والعرض مرة واحدة لا يجعلها
        // تُقرأ ثانية. مسؤوليتها على العميل: يسلّمها ثم يتخلّى عنها.
        $meta = ['id' => $member->id];

        if ($created->hasGeneratedPassword()) {
            $meta['initial_password'] = $created->initialPassword;
            $meta['initial_password_shown_once'] = true;
        }

        return ApiEnvelope::created(
            MemberResource::make($member->load('roleAssignments.role')),
            null,
            $meta + $this->limits->metaFor($request->user(), 'users'),
        );
    }

    /**
     * PATCH واحد لبيانات العضو وحالته.
     *
     * الدمج مقصود: فصل الحالة إلى مسار «تبديل» يجعل للعضو مسارين
     * متنافسين على نفس المورد، ويجعل العميل يختار بناءً على
     * عشوائية أيّهما يملك الآن. هنا الحقول كلها اختيارية ويكفي
     * إرسال واحد منها.
     */
    public function updateMember(Request $request, int $id): JsonResponse
    {
        $this->assertTeamWrite($request, 'members');

        $member = $this->findMember($request, $id);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'locale' => ['sometimes', 'nullable', Rule::in(['ar', 'en'])],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        // الطلب الفارغ ليس خطأ صياغة، بل لا عمل. 422 يجعل عميلاً
        // يعيد الإرسال بعد تسريب استعلام بلا حقول.
        if ($data === []) {
            return ApiEnvelope::item(
                MemberResource::make($member->load('roleAssignments.role')),
                ['unchanged' => true],
            );
        }

        if (array_key_exists('name', $data) || array_key_exists('locale', $data)) {
            $this->team->updateMember($request->user(), $member, [
                'name' => $data['name'] ?? $member->name,
                'locale' => $data['locale'] ?? $member->locale,
            ]);
        }

        // الخدمة توفّر toggle فقط، وهي رمية نردّ؛ نحوّلها إلى حالة
        // مطلقة ولا ننفّذها إن كانت مطابقة، فلا تكتب سطر تدقيق
        // لتغيير لم يحدث.
        if (array_key_exists('is_active', $data) && (bool) $data['is_active'] !== (bool) $member->is_active) {
            $this->team->toggleMember($request->user(), $member);
        }

        return ApiEnvelope::item(
            MemberResource::make($member->fresh()->load('roleAssignments.role')),
            ['unchanged' => false],
        );
    }

    public function resetMemberPassword(Request $request, int $id): JsonResponse
    {
        $this->assertTeamWrite($request, 'members');

        $member = $this->findMember($request, $id);

        $data = $request->validate([
            'password' => ['required', ...app(SettingService::class)->passwordRules($member->organization), 'confirmed'],
        ]);

        $this->team->resetPassword($request->user(), $member, $data['password']);

        // لا يُعاد العضو: كلمة المرور الجديدة تسريب محتمل في
        // السجلات، والعميل يملك مُعرّفه ولا يحتاج شيئاً غير ذلك.
        return ApiEnvelope::ok(['id' => $member->id, 'password_reset' => true]);
    }

    /* ------------------------------------------------------------------ */
    /* الأدوار */
    /* ------------------------------------------------------------------ */

    public function storeRole(Request $request): JsonResponse
    {
        $this->assertTeamWrite($request, 'roles');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'key' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9\-_]+$/'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $role = $this->team->createRole($request->user(), $data);

        return ApiEnvelope::created(
            RoleResource::make($role->loadCount('permissions')->loadCount('assignments')),
            null,
            ['id' => $role->id],
        );
    }

    public function updateRole(Request $request, int $id): JsonResponse
    {
        $this->assertTeamWrite($request, 'roles');

        $role = $this->findRole($request, $id);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->team->updateRole($request->user(), $role, $data);

        return ApiEnvelope::item(
            RoleResource::make($role->fresh()->loadCount('permissions')->loadCount('assignments')),
        );
    }

    /**
     * استبدال كامل لمفاتيح صلاحيات الدور.
     *
     * POST لا PATCH لأن المفتاح «هو القائمة كلها»: إرساله قائمة
     * جزئية يوهم العميل أنه أضاف صلاحية، بينما الخدمة تزامن فتنزع
     * كل ما لم يُذكر.
     */
    public function syncRolePermissions(Request $request, int $id): JsonResponse
    {
        $this->assertTeamWrite($request, 'roles');

        $role = $this->findRole($request, $id);

        $data = $request->validate([
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'max:120'],
        ]);

        $this->team->syncRolePermissions($request->user(), $role, $data['permissions']);

        return ApiEnvelope::item(
            RoleResource::make($role->fresh()->load('permissions')->loadCount('permissions')->loadCount('assignments')),
        );
    }

    public function destroyRole(Request $request, int $id): JsonResponse
    {
        $this->assertTeamWrite($request, 'roles');

        $role = $this->findRole($request, $id);

        $this->team->deleteRole($request->user(), $role);

        return ApiEnvelope::item(['id' => $role->id], ['deleted' => true]);
    }

    /* ------------------------------------------------------------------ */
    /* نطاق الوصول */
    /* ------------------------------------------------------------------ */

    public function storeScope(Request $request): JsonResponse
    {
        $this->assertTeamWrite($request, 'scope');

        $data = $this->validateScope($request);

        $assignment = $this->team->storeScope($request->user(), $data);

        return $this->withScopeDeprecation($request, ApiEnvelope::created(
            ScopeAssignmentResource::make($assignment->load('user', 'role')),
            null,
            ['id' => $assignment->id],
        ));
    }

    public function updateScope(Request $request, int $id): JsonResponse
    {
        $this->assertTeamWrite($request, 'scope');

        $assignment = $this->findScope($request, $id);

        $data = $this->validateScope($request, requireUser: false);

        $this->team->updateScope($request->user(), $assignment, $data);

        return ApiEnvelope::item(
            ScopeAssignmentResource::make($assignment->fresh()->load('user', 'role')),
        );
    }

    public function destroyScope(Request $request, int $id): JsonResponse
    {
        $this->assertTeamWrite($request, 'scope');

        $assignment = $this->findScope($request, $id);

        $this->team->removeScope($request->user(), $assignment);

        return ApiEnvelope::item(['id' => $assignment->id], ['deleted' => true]);
    }

    /* ------------------------------------------------------------------ */
    /* تبويبات القراءة */
    /* ------------------------------------------------------------------ */

    /**
     * @return array<int, array<string, mixed>>
     */
    private function members(Request $request): array
    {
        $search = $request->query('q');

        $members = User::where('organization_id', $this->organizationId($request))
            ->with(['roleAssignments' => fn ($q) => $q->with('role:id,name,key,is_system')])
            ->when($search, fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.$search.'%')
                ->orWhere('email', 'like', '%'.$search.'%')))
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        return [
            'members' => MemberResource::collection($members)->resolve($request),
            'totals' => [
                'members' => $members->count(),
                'members_active' => $members->where('is_active', true)->count(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function roles(Request $request): array
    {
        $orgId = $this->organizationId($request);

        $roles = Role::withCount('permissions')
            ->withCount('assignments')
            ->with('permissions')
            ->where(fn ($q) => $q->where('organization_id', $orgId)->orWhereNull('organization_id'))
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get();

        return [
            'roles' => RoleResource::collection($roles)->resolve($request),
            'totals' => [
                'roles' => $roles->where('is_system', false)->count(),
                'roles_system' => $roles->where('is_system', true)->count(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function scope(Request $request): array
    {
        $assignments = $this->orgScopedQuery($request, RoleUser::class)
            ->with(['user:id,name,email,is_active', 'role:id,name,key,is_system'])
            ->orderByDesc('id')
            ->get();

        return [
            'assignments' => ScopeAssignmentResource::collection($assignments)->resolve($request),
            'totals' => ['assignments' => $assignments->count()],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function audit(Request $request): array
    {
        // «قراءة سجل التدقيق تحتاج تفويضًا إداريًا خاصًا» (لوحة التصميم ص 56) — كما في الويب.
        if (! \App\Support\M09M10\Access::can($request->user(), 'audit')) {
            throw ApiException::forbidden(ErrorCode::NO_MODULE_PERMISSION, [
                'reason' => ErrorCode::NO_MODULE_PERMISSION,
                'module' => 'M09',
                'required_permission' => 'm09.audit.view',
            ]);
        }

        $request->validate([
            'module' => ['sometimes', 'string', Rule::in(array_keys(config('schoolfinder.modules')))],
            'search' => ['sometimes', 'nullable', 'string', 'max:120'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:200'],
        ]);

        $logs = $this->team->auditLogs(
            $this->organizationId($request),
            $request->query('module'),
            $request->query('search'),
            (int) $request->query('limit', 200),
        );

        return [
            'audit_logs' => AuditLogResource::collection($logs)->resolve($request),
            'totals' => ['audit' => $logs->count()],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* مساعدات */
    /* ------------------------------------------------------------------ */

    /**
     * كتابة M09: m09.record (العقد القائم) أو المفتاح الإداري الأدق للمجال (m09.{area}.manage) —
     * القاعدة نفسها في الويب (App\Support\M09M10\Access). الرفض يبقى يسمّي m09.record كما كان.
     */
    private function assertTeamWrite(Request $request, string $area): void
    {
        if (\App\Support\M09M10\Access::can($request->user(), $area)) {
            return;
        }

        $this->assertLevel($request, 'M09');
    }

    private function tabs(): array
    {
        return ['members', 'roles', 'scope', 'audit'];
    }

    private function tab(Request $request): string
    {
        $tab = (string) $request->query('tab', 'members');

        // الويب يبتلع القيمة غير المعروفة ويرجع members؛ في الـ
        // API صمتٌ كهذا يجعل عميلاً يعرض تبويب members وهو يظنه
        // طلب audit.
        if (! in_array($tab, $this->tabs(), true)) {
            $this->failFilter('tab');
        }

        return $tab;
    }

    /**
     * جلب عضو داخل مؤسسة الفاعل.
     *
     * الجلب بـ organization_id جزء من الاستعلام لا فحص لاحق:
     * implicit binding كان سيحمّل صفّ مؤسسة أخرى بلا ترشيح ثم
     * يترك الفصل لـ authorizeRecord. الفصل داخل الاستعلام لا يترك
     * نافذة إن أُهمل الفحص يوماً.
     */
    private function findMember(Request $request, int $id): User
    {
        $member = User::where('organization_id', $this->organizationId($request))
            ->whereKey($id)
            ->first();

        if ($member === null) {
            throw ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => 'member', 'module' => 'M09']);
        }

        return $member;
    }

    /**
     * جلب دور قابل للتعديل داخل مؤسسة الفاعل.
     *
     * الأدوار النظامية (organization_id فارغة) مشتركة بين كل
     * المؤسسات، فلا عزل على مُعرّفها: هي تُقرأ وتُدرَج للجميع.
     *
     * المحميّة (نظامي أو مفتاح محمي) تُحَرَس في الخدمة وحدها حتى
     * لا يسكت أحدهما إذا تغيّر isProtectedRole. يعيد الويب 403
     * بلا سبب مذكور، والـ API يعيد 409 بالمفتاح — والسبب أدقّ:
     * الدور موجود ومعروف، بل هو للقراءة فقط.
     */
    private function findRole(Request $request, int $id): Role
    {
        $role = Role::whereKey($id)
            ->where(fn ($q) => $q->where('organization_id', $this->organizationId($request))
                ->orWhereNull('organization_id'))
            ->first();

        if ($role === null) {
            throw ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => 'role', 'module' => 'M09']);
        }

        return $role;
    }

    private function findScope(Request $request, int $id): RoleUser
    {
        $assignment = $this->orgScopedQuery($request, RoleUser::class)
            ->whereKey($id)
            ->first();

        if ($assignment === null) {
            throw ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => 'scope', 'module' => 'M09']);
        }

        return $assignment;
    }

    /**
     * branches تأتي قائمة معرّفات، والخدمة تقرأها مفاتيح (نموذج
     * الـ checkbox في الويب). التحويل هنا حتى لا يحمل العميل
     * على حفظ صيغة Blade: لو أُرسلت [3, 5] إلى array_keys لكانت
     * المفاتيح 0 و 1، فلا يُطابَق فرع ويُسقَط الكل فينتهي
     * الطلب بـ null أي «كل الفروع».
     *
     * S-1 (docs/PHASE_1_IMPLEMENTATION.md): دلالة نطاق الفروع في /api/v1:
     *  - all_branches: true                ← كل الفروع (الإشارة الصريحة الجديدة).
     *  - branches: [3, 5]                  ← هذه الفروع وحدها.
     *  - branches: []                      ← 422؛ القائمة الفارغة لا تمنح أي فرع ولا كل الفروع.
     *  - branches غائبة أو null عند PATCH  ← النطاق الحالي يبقى كما هو.
     *  - branches غائبة أو null عند POST   ← كل الفروع: عقد قديم مُختبَر
     *    (test_omitting_branches_means_every_branch) أُبقي حتى لا ينكسر عميل
     *    قائم، وهو مُهمَل (Deprecation header). العملاء الجدد يرسلون all_branches.
     *
     * @return array<string, mixed>
     */
    private function validateScope(Request $request, bool $requireUser = true): array
    {
        $orgId = $this->organizationId($request);

        $rules = [
            'all_branches' => ['sometimes', 'boolean'],
            'branches' => ['sometimes', 'nullable', 'array'],
            'branches.*' => ['integer', 'min:1'],
        ];

        if ($requireUser) {
            $rules['user_id'] = ['required', 'integer', Rule::exists('users', 'id')
                ->where('organization_id', $orgId)];
        }

        $rules['role_id'] = ['required', 'integer', Rule::exists('roles', 'id')
            ->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $orgId))];

        $data = $request->validate($rules);

        $all = (bool) ($data['all_branches'] ?? false);
        $omitted = ! array_key_exists('branches', $data) || $data['branches'] === null;

        if ($omitted) {
            unset($data['branches']);

            // العقد القديم لـ POST وحده؛ PATCH بلا branches يُبقي النطاق كما هو (TeamService).
            if ($requireUser && ! $all) {
                $all = true;
                $request->attributes->set('sf.deprecated_branches_omitted', true);
            }
        } else {
            $data['branches'] = collect($data['branches'])
                ->filter(fn ($id) => $id !== null)
                ->mapWithKeys(fn ($id) => [(string) $id => true])
                ->all();
        }

        $data['all_branches'] = $all;

        return $data;
    }

    /** يعلّم الاستجابة حين اعتمد الطلب على العقد المُهمَل (POST بلا branches ولا all_branches). */
    private function withScopeDeprecation(Request $request, JsonResponse $response): JsonResponse
    {
        if ($request->attributes->get('sf.deprecated_branches_omitted')) {
            $response->headers->set('Deprecation', 'true');
            $response->headers->set('X-SF-Deprecation', 'team.scopes: omitted "branches" means all branches; send "all_branches": true explicitly.');
        }

        return $response;
    }
}
