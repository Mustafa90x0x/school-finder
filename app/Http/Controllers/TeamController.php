<?php

namespace App\Http\Controllers;

use App\Http\Requests\Team\ScopeAssignmentRequest;
use App\Models\Branch;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use App\Services\TeamService;
use App\Support\M09M10\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class TeamController extends Controller
{
    public function __construct(private TeamService $team)
    {
    }

    private function denyRecord(): Response
    {
        return response()->view('errors.permission', [
            'module' => 'M09',
            'requiredPermission' => 'm09.record',
            'record' => true,
        ], 403);
    }

    /* ------------------------------------------------------------------ */
    /* القائمة (4 تبويبات)                                                  */
    /* ------------------------------------------------------------------ */

    public function index(Request $request): View|Response
    {
        $user = $request->user();
        $orgId = $user->organization_id;

        $tabs = ['members', 'roles', 'scope', 'audit'];
        $tab = $request->query('tab', 'members');
        $tab = in_array($tab, $tabs, true) ? $tab : 'members';

        $roles = Role::with('permissions:id,key,name,module,level')
            ->where(fn ($q) => $q->where('organization_id', $orgId)->orWhereNull('organization_id'))
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get();

        $branches = Branch::where('organization_id', $orgId)->orderBy('sort')->orderBy('id')->get();

        $data = [
            'tab' => $tab,
            'roles' => $roles,
            'branches' => $branches,
            'isProtected' => fn (Role $role) => TeamService::isProtectedRole($role),
            'can' => [
                'members' => Access::can($user, 'members'),
                'roles' => Access::can($user, 'roles'),
                'scope' => Access::can($user, 'scope'),
                'audit' => Access::can($user, 'audit'),
                'export' => Access::can($user, 'team_export'),
            ],
        ];

        $data += match ($tab) {
            'members' => $this->membersTab($request),
            'roles' => $this->rolesTab($request, $roles),
            'scope' => $this->scopeTab($request, $roles, $branches),
            'audit' => $this->auditTab($request),
        };

        return view('team.index', $data);
    }

    private function membersTab(Request $request): array
    {
        $orgId = $request->user()->organization_id;
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['all', 'active', 'invited', 'inactive'])],
            'branch' => ['nullable', 'integer'],
            'role' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:120'],
        ]);

        $lifecycle = app(\App\Services\Team\MemberLifecycleService::class);
        $directory = $lifecycle->directory($orgId, $filters);

        return [
            'rows' => $directory['rows'],
            'counts' => $directory['counts'],
            'filters' => $filters + ['status' => 'all'],
            'filtered' => collect($filters)->except('status')->filter()->isNotEmpty() || (($filters['status'] ?? 'all') !== 'all'),
            'inactiveWork' => $lifecycle->inactiveWithWork($orgId)->filter(fn ($r) => $r['work']['total'] > 0 || $r['member']->membershipStatus() === 'suspended')->values(),
            'activeMembers' => User::where('organization_id', $orgId)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'invitationTtl' => config('m09m10.invitations.ttl_hours'),
        ];
    }

    private function rolesTab(Request $request, $roles): array
    {
        $orgId = $request->user()->organization_id;

        return [
            'holderCounts' => app(\App\Services\Team\RoleInsightService::class)->activeHolderCounts($orgId),
            'permissionCatalog' => TeamService::permissionCatalog(),
            'modules' => config('schoolfinder.modules'),
            'impactRole' => $request->filled('impact') ? $roles->firstWhere('id', (int) $request->query('impact')) : null,
            'impactHolders' => $request->filled('impact') && ($r = $roles->firstWhere('id', (int) $request->query('impact')))
                ? app(\App\Services\Team\RoleInsightService::class)->activeHolders($orgId, $r) : collect(),
            'impactHistory' => $request->filled('impact')
                ? \App\Models\AuditLog::where('organization_id', $orgId)->where('entity_type', (new Role)->getMorphClass())
                    ->where('entity_id', (string) (int) $request->query('impact'))->with('user:id,name')->latest('id')->limit(5)->get()
                : collect(),
        ];
    }

    private function scopeTab(Request $request, $roles, $branches): array
    {
        $orgId = $request->user()->organization_id;
        $insight = app(\App\Services\Team\RoleInsightService::class);

        $testRole = $request->filled('test_role')
            ? $roles->firstWhere('id', (int) $request->query('test_role'))
            : $roles->first(fn ($r) => $r->key !== 'super-admin') ?? $roles->first();
        $testBranch = $request->filled('test_branch') ? $branches->firstWhere('id', (int) $request->query('test_branch')) : null;

        return [
            'summary' => $insight->scopeSummary($orgId),
            'assignments' => RoleUser::where('organization_id', $orgId)
                ->with(['user:id,name,email,is_active', 'role:id,name,key,is_system'])
                ->orderByDesc('id')->get(),
            'members' => User::where('organization_id', $orgId)->orderBy('name')->get(['id', 'name', 'is_active']),
            'testRole' => $testRole,
            'testBranch' => $testBranch,
            'simulation' => $testRole ? $insight->simulate($orgId, $testRole, $testBranch) : null,
            'editAssignment' => $request->filled('edit') ? RoleUser::where('organization_id', $orgId)->with(['user:id,name', 'role:id,name'])->find((int) $request->query('edit')) : null,
        ];
    }

    private function auditTab(Request $request): array
    {
        $user = $request->user();

        if (! Access::can($user, 'audit')) {
            return ['auditDenied' => true];
        }

        $filters = $request->validate([
            'actor' => ['nullable', 'integer'],
            'action' => ['nullable', 'string', 'max:120'],
            'module' => ['nullable', Rule::in(array_keys(config('schoolfinder.modules')))],
            'period' => ['nullable', Rule::in(array_merge(['all'], array_map('strval', config('m09m10.audit.periods'))))],
            'search' => ['nullable', 'string', 'max:120'],
        ]);
        $filters['period'] ??= (string) config('m09m10.audit.default_period');
        $query = $filters;
        $query['period'] = $filters['period'] === 'all' ? null : (int) $filters['period'];

        $trail = app(\App\Services\Team\AuditTrailService::class);

        return [
            'auditDenied' => false,
            'auditFilters' => $filters,
            'auditLogs' => $trail->paginate($user, $query, (int) config('m09m10.audit.per_page')),
            'auditHasAny' => $trail->hasAny($user->organization_id),
            'auditActors' => $trail->actors($user),
            'auditActions' => $trail->actions($user),
            'modules' => config('schoolfinder.modules'),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* الأعضاء                                                              */
    /* ------------------------------------------------------------------ */

    public function storeMember(Request $request): RedirectResponse|Response
    {
        // M09: إجراء إداري — m09.record أو m09.members.manage (App\Support\M09M10\Access).
        if (! Access::can($request->user(), 'members')) {
            return Access::deny('members');
        }

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:120', Rule::unique('users', 'email')],
            'password' => ['nullable', 'string', 'min:8', 'max:100'],
            'locale' => ['nullable', Rule::in(['ar', 'en'])],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'member_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        $created = $this->team->createMember($request->user(), $validator->validated());

        // الكلمة المولَّدة تُعرض مرة واحدة في وميض الجلسة، لأنها
        // ليست محفوظة ولا يمكن استرجاعها بعد. `sf_password_once`
        // تُقرأ في العرض ثم تُنسى — لا تُ flashes طال العمر.
        if ($created->hasGeneratedPassword()) {
            $request->session()->flash('sf_password_once', $created->initialPassword);
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.team.member_created_toast')]);
    }

    public function updateMember(Request $request, User $member): RedirectResponse|Response
    {
        // M09: إجراء إداري — m09.record أو m09.members.manage (App\Support\M09M10\Access).
        if (! Access::can($request->user(), 'members')) {
            return Access::deny('members');
        }

        if ($member->organization_id !== $request->user()->organization_id) {
            return $this->denyRecord();
        }

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:120'],
            'locale' => ['nullable', Rule::in(['ar', 'en'])],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'member_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        $this->team->updateMember($request->user(), $member, $validator->validated());

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.team.member_updated_toast')]);
    }

    public function toggleMember(Request $request, User $member): RedirectResponse|Response
    {
        // M09: إجراء إداري — m09.record أو m09.members.manage (App\Support\M09M10\Access).
        if (! Access::can($request->user(), 'members')) {
            return Access::deny('members');
        }

        if ($member->organization_id !== $request->user()->organization_id) {
            return $this->denyRecord();
        }

        try {
            $this->team->toggleMember($request->user(), $member);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'member_form' => collect($e->errors())->flatten()->implode(' • ')]);
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => $member->is_active ? __('messages.team.member_activated_toast') : __('messages.team.member_deactivated_toast')]);
    }

    public function resetMemberPassword(Request $request, User $member): RedirectResponse|Response
    {
        // M09: إجراء إداري — m09.record أو m09.members.manage (App\Support\M09M10\Access).
        if (! Access::can($request->user(), 'members')) {
            return Access::deny('members');
        }

        if ($member->organization_id !== $request->user()->organization_id) {
            return $this->denyRecord();
        }

        $validator = Validator::make($request->all(), [
            'password' => ['required', 'string', 'min:8', 'max:100', 'confirmed'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'member_form' => collect($validator->errors()->all())->implode(' • ')]);
        }

        $this->team->resetPassword($request->user(), $member, $validator->validated()['password']);

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.team.member_password_toast')]);
    }

    /* ------------------------------------------------------------------ */
    /* الأدوار                                                              */
    /* ------------------------------------------------------------------ */

    public function storeRole(Request $request): RedirectResponse|Response
    {
        // M09: إجراء إداري — m09.record أو m09.roles.manage (App\Support\M09M10\Access).
        if (! Access::can($request->user(), 'roles')) {
            return Access::deny('roles');
        }

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:120'],
            'key' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9\-_]+$/'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'role_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        try {
            $this->team->createRole($request->user(), $validator->validated());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'role_form' => collect($e->errors())->flatten()->implode(' • ')])->withInput();
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.team.role_created_toast')]);
    }

    public function updateRole(Request $request, Role $role): RedirectResponse|Response
    {
        // M09: إجراء إداري — m09.record أو m09.roles.manage (App\Support\M09M10\Access).
        if (! Access::can($request->user(), 'roles')) {
            return Access::deny('roles');
        }

        if (TeamService::isProtectedRole($role) || $role->organization_id !== $request->user()->organization_id) {
            return $this->denyRecord();
        }

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'role_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        $this->team->updateRole($request->user(), $role, $validator->validated());

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.team.role_updated_toast')]);
    }

    public function syncRolePermissions(Request $request, Role $role): RedirectResponse|Response
    {
        // M09: إجراء إداري — m09.record أو m09.roles.manage (App\Support\M09M10\Access).
        if (! Access::can($request->user(), 'roles')) {
            return Access::deny('roles');
        }

        if (TeamService::isProtectedRole($role) || $role->organization_id !== $request->user()->organization_id) {
            return $this->denyRecord();
        }

        $keys = array_keys($request->input('permissions', []));

        $this->team->syncRolePermissions($request->user(), $role, $keys);

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.team.role_permissions_toast')]);
    }

    public function destroyRole(Request $request, Role $role): RedirectResponse|Response
    {
        // M09: إجراء إداري — m09.record أو m09.roles.manage (App\Support\M09M10\Access).
        if (! Access::can($request->user(), 'roles')) {
            return Access::deny('roles');
        }

        if (TeamService::isProtectedRole($role) || $role->organization_id !== $request->user()->organization_id) {
            return $this->denyRecord();
        }

        try {
            $this->team->deleteRole($request->user(), $role);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'role_form' => collect($e->errors())->flatten()->implode(' • ')]);
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.team.role_deleted_toast')]);
    }

    /* ------------------------------------------------------------------ */
    /* نطاق الوصول                                                          */
    /* ------------------------------------------------------------------ */

    public function storeScope(ScopeAssignmentRequest $request): RedirectResponse|Response
    {
        // M09: إجراء إداري — m09.record أو m09.scope.manage (App\Support\M09M10\Access).
        if (! Access::can($request->user(), 'scope')) {
            return Access::deny('scope');
        }

        try {
            $this->team->storeScope($request->user(), $request->scopeData());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'scope_form' => collect($e->errors())->flatten()->implode(' • ')]);
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.team.scope_created_toast')]);
    }

    public function updateScope(ScopeAssignmentRequest $request, RoleUser $assignment): RedirectResponse|Response
    {
        // M09: إجراء إداري — m09.record أو m09.scope.manage (App\Support\M09M10\Access).
        if (! Access::can($request->user(), 'scope')) {
            return Access::deny('scope');
        }

        if ($assignment->organization_id !== $request->user()->organization_id) {
            return $this->denyRecord();
        }

        try {
            $this->team->updateScope($request->user(), $assignment, $request->scopeData());
        } catch (\Illuminate\Validation\ValidationException $e) {
            // withInput: عند تعارض التحرير تعرض الشاشة «نسختك» بجانب المحفوظ (M09 S03).
            return back()->withErrors([...$e->errors(), 'scope_form' => collect($e->errors())->flatten()->implode(' • ')])->withInput();
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.team.scope_updated_toast')]);
    }

    public function destroyScope(Request $request, RoleUser $assignment): RedirectResponse|Response
    {
        // M09: إجراء إداري — m09.record أو m09.scope.manage (App\Support\M09M10\Access).
        if (! Access::can($request->user(), 'scope')) {
            return Access::deny('scope');
        }

        if ($assignment->organization_id !== $request->user()->organization_id) {
            return $this->denyRecord();
        }

        try {
            $this->team->removeScope($request->user(), $assignment);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'scope_form' => collect($e->errors())->flatten()->implode(' • ')]);
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.team.scope_removed_toast')]);
    }
}