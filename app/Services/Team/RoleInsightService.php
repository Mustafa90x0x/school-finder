<?php

namespace App\Services\Team;

use App\Models\Branch;
use App\Models\Opportunity;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use App\Services\PermissionScopeService;
use Illuminate\Support\Collection;

/**
 * الأدوار — M09 S02/S03 (ص 54–55): أثر التغيير قبل الحفظ، و«اختبار عرض الدور».
 *
 * كلاهما قراءة صرفة: لا يمنح المختبِر أي صلاحية، ولا يكتب شيئاً.
 */
class RoleInsightService
{
    /**
     * أعضاء نشطون يحملون الدور داخل المؤسسة (الأدوار النظامية مشتركة، فالعزل بالتعيين).
     *
     * @return Collection<int, User>
     */
    public function activeHolders(int $orgId, Role $role): Collection
    {
        return User::where('organization_id', $orgId)
            ->where('is_active', true)
            ->whereHas('roleAssignments', fn ($q) => $q->where('organization_id', $orgId)->where('role_id', $role->id))
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
    }

    /** @return array<int, int> role_id => عدد الأعضاء النشطين */
    public function activeHolderCounts(int $orgId): array
    {
        return RoleUser::query()
            ->where('role_user.organization_id', $orgId)
            ->join('users', 'users.id', '=', 'role_user.user_id')
            ->where('users.is_active', true)
            ->groupBy('role_user.role_id')
            ->selectRaw('role_user.role_id, COUNT(DISTINCT role_user.user_id) as c')
            ->pluck('c', 'role_user.role_id')
            ->map(fn ($c) => (int) $c)
            ->all();
    }

    /**
     * أثر استبدال صلاحيات الدور بالقائمة $keys: ما يُضاف، ما يُزال، ومن يتأثر — قبل الحفظ.
     *
     * @param  array<int, string>  $keys
     * @return array{added: array, removed: array, unknown: array, affected: Collection, affected_count: int}
     */
    public function impact(int $orgId, Role $role, array $keys): array
    {
        $current = $role->permissions()->pluck('permissions.key')->all();
        $keys = array_values(array_unique($keys));
        $known = Permission::whereIn('key', $keys)->pluck('name', 'key');
        $names = Permission::whereIn('key', array_merge($keys, $current))->pluck('name', 'key');

        $added = array_values(array_diff($known->keys()->all(), $current));
        $removed = array_values(array_diff($current, $keys));
        sort($added);
        sort($removed);

        $affected = $this->activeHolders($orgId, $role);

        return [
            'added' => array_map(fn ($k) => ['key' => $k, 'name' => $names[$k] ?? $k], $added),
            'removed' => array_map(fn ($k) => ['key' => $k, 'name' => $names[$k] ?? $k], $removed),
            'unknown' => array_values(array_diff($keys, $known->keys()->all())),
            'affected' => $affected,
            'affected_count' => $affected->count(),
        ];
    }

    /**
     * «اختبار عرض الدور»: ما يراه عضو بهذا الدور ضمن هذا الفرع (أو كل الفروع) — بالقواعد الفعلية للنظام.
     *
     * @return array{modules: array<int,string>, rows: array<int, array{key:string, allowed:bool, value:string}>}
     */
    public function simulate(int $orgId, Role $role, ?Branch $branch): array
    {
        $keys = $role->key === 'super-admin'
            ? Permission::pluck('key')->all()
            : $role->permissions()->pluck('permissions.key')->all();
        $has = fn (string $k) => in_array($k, $keys, true);
        // اسم الإذن بالعربية (من جدول الصلاحيات) بدل مفتاحه الخام.
        $permName = fn (string $k) => Permission::where('key', $k)->value('name') ?? $k;

        $modules = collect(array_keys(config('schoolfinder.modules', [])))
            ->filter(fn ($code) => $has(PermissionScopeService::permissionKey($code)))
            ->values()->all();

        $total = Opportunity::where('organization_id', $orgId)->count();
        $inScope = $branch ? Opportunity::where('organization_id', $orgId)->where('branch_id', $branch->id)->count() : $total;
        $where = $branch ? __('m09m10.scope.tester.in_branch', ['branch' => $branch->name]) : __('m09m10.scope.tester.all_branches');

        $rows = [];

        $rows[] = $has('m02.screen')
            ? ['key' => 'visible_leads', 'allowed' => true, 'value' => __('m09m10.scope.tester.leads_value', ['n' => $inScope, 'total' => $total, 'where' => $where])]
            : ['key' => 'visible_leads', 'allowed' => false, 'value' => __('m09m10.scope.tester.needs', ['key' => $permName('m02.screen')])];

        $rows[] = $has('m04.screen')
            ? ['key' => 'issue_decision', 'allowed' => true, 'value' => __('m09m10.scope.tester.decision_value', ['where' => $where])]
            : ['key' => 'issue_decision', 'allowed' => false, 'value' => __('m09m10.scope.tester.needs', ['key' => $permName('m04.screen')])];

        $rows[] = $has('m02.screen')
            ? ['key' => 'guardian_phone', 'allowed' => true, 'value' => __('m09m10.scope.tester.phone_value')]
            : ['key' => 'guardian_phone', 'allowed' => false, 'value' => __('m09m10.scope.tester.hidden')];

        $rows[] = $has('m02.export')
            ? ['key' => 'download_leads', 'allowed' => true, 'value' => __('m09m10.scope.tester.export_value', ['where' => $where])]
            : ['key' => 'download_leads', 'allowed' => false, 'value' => __('m09m10.scope.tester.export_denied')];

        $rows[] = $has('m04.document')
            ? ['key' => 'documents', 'allowed' => true, 'value' => __('m09m10.scope.tester.documents_value')]
            : ['key' => 'documents', 'allowed' => false, 'value' => __('m09m10.scope.tester.needs', ['key' => $permName('m04.document')])];

        return ['modules' => $modules, 'module_names' => array_map(fn ($code) => __('messages.module.'.$code), $modules), 'rows' => $rows];
    }

    /**
     * ملخص «نطاق الوصول» للمؤسسة: من يغطي كل الفروع، ومن بفروع محددة.
     *
     * @return array{all: Collection, limited: Collection, branches: Collection, export_roles: Collection, document_roles: Collection}
     */
    public function scopeSummary(int $orgId): array
    {
        $assignments = RoleUser::where('organization_id', $orgId)
            ->with(['user:id,name,is_active', 'role:id,name,key'])
            ->get()
            ->filter(fn ($a) => $a->user?->is_active);

        $roles = Role::where(fn ($q) => $q->where('organization_id', $orgId)->orWhereNull('organization_id'))->with('permissions:id,key')->get();

        return [
            'all' => $assignments->filter(fn ($a) => $a->branch_scope === null)->values(),
            'limited' => $assignments->filter(fn ($a) => $a->branch_scope !== null)->values(),
            'branches' => Branch::where('organization_id', $orgId)->orderBy('sort')->orderBy('id')->get(['id', 'name']),
            'export_roles' => $roles->filter(fn ($r) => $r->key === 'super-admin' || $r->permissions->contains(fn ($p) => str_ends_with($p->key, '.export')))->values(),
            'document_roles' => $roles->filter(fn ($r) => $r->key === 'super-admin' || $r->permissions->contains(fn ($p) => str_ends_with($p->key, '.document')))->values(),
        ];
    }
}
