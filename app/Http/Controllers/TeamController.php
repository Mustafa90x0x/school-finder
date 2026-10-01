<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use App\Services\TeamService;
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

    public function index(Request $request): View
    {
        $user = $request->user();
        $orgId = $user->organization_id;

        $tabs = ['members', 'roles', 'scope', 'audit'];
        $tab = $request->query('tab', 'members');
        $tab = in_array($tab, $tabs, true) ? $tab : 'members';

        $members = User::where('organization_id', $orgId)
            ->with(['roleAssignments' => fn ($q) => $q->with('role:id,name,key,is_system')])
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.$request->query('q').'%')->orWhere('email', 'like', '%'.$request->query('q').'%')))
            ->orderBy('is_active', 'desc')
            ->orderBy('name')
            ->get();

        $roles = Role::withCount('permissions')
            ->withCount('assignments')
            ->with('permissions')
            ->where(fn ($q) => $q->where('organization_id', $orgId)->orWhereNull('organization_id'))
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get();

        $assignments = RoleUser::where('organization_id', $orgId)
            ->with(['user:id,name,email,is_active', 'role:id,name,key,is_system'])
            ->withCount('user')
            ->orderByDesc('id')
            ->get();

        $branches = Branch::where('organization_id', $orgId)
            ->orderBy('sort')
            ->orderBy('id')
            ->get();

        $moduleFilter = $request->query('module');
        $auditSearch = $request->query('search');
        $auditLogs = $this->team->auditLogs($orgId, $moduleFilter ?: null, $auditSearch ?: null);

        $isProtected = fn (Role $role) => TeamService::isProtectedRole($role);

        $totals = [
            'members' => $members->count(),
            'members_active' => $members->where('is_active', true)->count(),
            'roles' => $roles->where('is_system', false)->count(),
            'assignments' => $assignments->count(),
            'audit' => $auditLogs->count(),
        ];

        return view('team.index', [
            'tab' => $tab,
            'members' => $members,
            'roles' => $roles,
            'assignments' => $assignments,
            'branches' => $branches,
            'auditLogs' => $auditLogs,
            'moduleFilter' => $moduleFilter,
            'auditSearch' => $auditSearch,
            'modules' => config('schoolfinder.modules'),
            'permissionCatalog' => TeamService::permissionCatalog(),
            'levels' => TeamService::levels(),
            'isProtected' => $isProtected,
            'totals' => $totals,
            'search' => $request->query('q'),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* الأعضاء                                                              */
    /* ------------------------------------------------------------------ */

    public function storeMember(Request $request): RedirectResponse
    {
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

    public function storeRole(Request $request): RedirectResponse
    {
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
        if (TeamService::isProtectedRole($role) || $role->organization_id !== $request->user()->organization_id) {
            return $this->denyRecord();
        }

        $keys = array_keys($request->input('permissions', []));

        $this->team->syncRolePermissions($request->user(), $role, $keys);

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.team.role_permissions_toast')]);
    }

    public function destroyRole(Request $request, Role $role): RedirectResponse|Response
    {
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

    public function storeScope(Request $request): RedirectResponse
    {
        $data = $request->all();
        if (isset($data['branches']) && is_array($data['branches'])) {
            unset($data['branches']['_all']);
        }

        $validator = Validator::make($data, [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'branches' => ['nullable', 'array'],
            'branches.*' => ['integer', 'exists:branches,id'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'scope_form' => collect($validator->errors()->all())->implode(' • ')]);
        }

        try {
            $this->team->storeScope($request->user(), $validator->validated());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'scope_form' => collect($e->errors())->flatten()->implode(' • ')]);
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.team.scope_created_toast')]);
    }

    public function updateScope(Request $request, RoleUser $assignment): RedirectResponse|Response
    {
        if ($assignment->organization_id !== $request->user()->organization_id) {
            return $this->denyRecord();
        }

        $data = $request->all();
        if (isset($data['branches']) && is_array($data['branches'])) {
            unset($data['branches']['_all']);
        }

        $validator = Validator::make($data, [
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'branches' => ['nullable', 'array'],
            'branches.*' => ['integer', 'exists:branches,id'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'scope_form' => collect($validator->errors()->all())->implode(' • ')]);
        }

        try {
            $this->team->updateScope($request->user(), $assignment, $validator->validated());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'scope_form' => collect($e->errors())->flatten()->implode(' • ')]);
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.team.scope_updated_toast')]);
    }

    public function destroyScope(Request $request, RoleUser $assignment): RedirectResponse|Response
    {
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