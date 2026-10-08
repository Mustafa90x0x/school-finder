<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Exceptions\ErrorCode;
use App\Http\Api\ApiEnvelope;
use App\Models\Branch;
use App\Models\Role;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Services\Team\AuditTrailService;
use App\Services\Team\InvitationService;
use App\Services\Team\MemberLifecycleService;
use App\Services\Team\RoleInsightService;
use App\Support\M09M10\Access;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * M09 — شاشات لوحة التصميم (ص 53–56) عبر /api/v1: دليل الأعضاء بحالات العضوية، دورة الحياة
 * (تعليق/إلغاء/إعادة تفعيل)، العمل المفتوح وإعادة توزيعه، الدعوات، أثر تغيير الدور، اختبار عرض الدور،
 * وسجل التدقيق المرقّم بمرشّحاته. الصلاحيات نفسها في الويب (App\Support\M09M10\Access).
 */
class TeamAccessController extends ApiController
{
    public function __construct(
        private MemberLifecycleService $lifecycle,
        private InvitationService $invitations,
        private RoleInsightService $insight,
    ) {}

    public function directory(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M09', 'screen');

        $filters = $request->validate([
            'status' => ['sometimes', Rule::in(['all', 'active', 'invited', 'inactive'])],
            'branch' => ['sometimes', 'integer'],
            'role' => ['sometimes', 'integer'],
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);

        $dir = $this->lifecycle->directory($this->organizationId($request), $filters);

        return ApiEnvelope::item([
            'rows' => $dir['rows']->map(fn ($r) => [
                'type' => $r->type,
                'id' => $r->id,
                'name' => $r->name,
                'email' => $r->email,
                'status' => $r->status,
                'roles' => $r->roles->map(fn ($role) => ['id' => $role->id, 'name' => $role->name, 'key' => $role->key])->values(),
                'branch_scopes' => $r->scopes->values(),
                'last_activity_at' => $r->last_activity_at?->toIso8601String(),
            ])->values(),
            'counts' => $dir['counts'],
            'invitation_ttl_hours' => config('m09m10.invitations.ttl_hours'),
        ]);
    }

    public function status(Request $request, int $id, string $action): JsonResponse
    {
        $this->assertAbility($request, 'members');
        $member = $this->findMember($request, $id);

        $data = $request->validate([
            'reason' => [$action === 'revoke' ? 'required' : 'nullable', 'string', 'max:500'],
        ]);

        $member = match ($action) {
            'suspend' => $this->lifecycle->suspend($request->user(), $member, $data['reason'] ?? null),
            'revoke' => $this->lifecycle->revoke($request->user(), $member, $data['reason'] ?? null),
            'reactivate' => $this->lifecycle->reactivate($request->user(), $member, $data['reason'] ?? null),
        };

        return ApiEnvelope::item(['id' => $member->id, 'status' => $member->membershipStatus()]);
    }

    public function openWork(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M09', 'screen');

        return ApiEnvelope::item($this->lifecycle->openWork($this->findMember($request, $id)));
    }

    public function reassign(Request $request, int $id): JsonResponse
    {
        $this->assertAbility($request, 'members');
        $member = $this->findMember($request, $id);

        $data = $request->validate([
            'to_user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('organization_id', $this->organizationId($request))],
        ]);

        $moved = $this->lifecycle->reassignWork($request->user(), $member, User::findOrFail($data['to_user_id']));

        return ApiEnvelope::item(['moved' => $moved]);
    }

    public function storeInvitation(Request $request): JsonResponse
    {
        $this->assertAbility($request, 'members');

        $orgId = $this->organizationId($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:120'],
            'locale' => ['sometimes', Rule::in(['ar', 'en'])],
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $orgId))],
            'all_branches' => ['sometimes', 'boolean'],
            'branches' => ['sometimes', 'array'],
            'branches.*' => ['integer'],
        ]);

        [$invitation, $token] = $this->invitations->invite($request->user(), $data);

        // رابط القبول سرّ يُعاد مرة واحدة ولا يُحفظ إلا مُجزّأ — مسؤولية تسليمه على العميل.
        return ApiEnvelope::created($this->invitationPayload($invitation), null, [
            'accept_url' => route('team.invitations.accept', ['token' => $token]),
            'accept_url_shown_once' => true,
        ]);
    }

    public function updateInvitation(Request $request, int $id): JsonResponse
    {
        $this->assertAbility($request, 'members');

        $orgId = $this->organizationId($request);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $orgId))],
            'all_branches' => ['sometimes', 'boolean'],
            'branches' => ['sometimes', 'array'],
            'branches.*' => ['integer'],
        ]);

        return ApiEnvelope::item($this->invitationPayload($this->invitations->update($request->user(), $this->findInvitation($request, $id), $data)));
    }

    public function resendInvitation(Request $request, int $id): JsonResponse
    {
        $this->assertAbility($request, 'members');
        $invitation = $this->findInvitation($request, $id);
        $token = $this->invitations->resend($request->user(), $invitation);

        return ApiEnvelope::item($this->invitationPayload($invitation->fresh()), [
            'accept_url' => route('team.invitations.accept', ['token' => $token]),
            'accept_url_shown_once' => true,
        ]);
    }

    public function revokeInvitation(Request $request, int $id): JsonResponse
    {
        $this->assertAbility($request, 'members');

        $data = $request->validate(['reason' => ['sometimes', 'nullable', 'string', 'max:500']]);

        return ApiEnvelope::item($this->invitationPayload($this->invitations->revoke($request->user(), $this->findInvitation($request, $id), $data['reason'] ?? null)));
    }

    public function roleImpact(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M09', 'screen');

        $data = $request->validate([
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'max:80'],
        ]);

        $impact = $this->insight->impact($this->organizationId($request), $this->findRole($request, $id), $data['permissions']);

        return ApiEnvelope::item([
            'added' => $impact['added'],
            'removed' => $impact['removed'],
            'unknown' => $impact['unknown'],
            'affected_count' => $impact['affected_count'],
            'affected' => $impact['affected']->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values(),
        ]);
    }

    public function simulate(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M09', 'screen');

        $orgId = $this->organizationId($request);
        $data = $request->validate([
            'branch_id' => ['sometimes', 'nullable', 'integer', Rule::exists('branches', 'id')->where('organization_id', $orgId)],
        ]);

        $branch = isset($data['branch_id']) ? Branch::find($data['branch_id']) : null;

        return ApiEnvelope::item($this->insight->simulate($orgId, $this->findRole($request, $id), $branch));
    }

    public function audit(Request $request, AuditTrailService $trail): JsonResponse
    {
        $this->assertLevel($request, 'M09', 'screen');
        $this->assertAbility($request, 'audit');

        $filters = $request->validate([
            'actor' => ['sometimes', 'integer'],
            'action' => ['sometimes', 'string', 'max:120'],
            'module' => ['sometimes', Rule::in(array_keys(config('schoolfinder.modules')))],
            'period' => ['sometimes', 'integer', Rule::in(config('m09m10.audit.periods'))],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $page = $trail->paginate($request->user(), $filters, (int) ($filters['per_page'] ?? config('m09m10.audit.per_page')));

        return ApiEnvelope::paginated($page, collect($page->items())->map(fn ($log) => [
            'id' => $log->id,
            'created_at' => $log->created_at?->toIso8601String(),
            'actor' => $log->user ? ['id' => $log->user->id, 'name' => $log->user->name] : null,
            'action' => $log->action,
            'action_label' => AuditTrailService::actionLabel($log->action),
            'module' => $log->module,
            'entity_type' => $log->entity_type,
            'entity_id' => $log->entity_id,
            'entity_label' => $log->entity_label,
            'change' => AuditTrailService::changeSummary($log),
            'reason' => AuditTrailService::reason($log),
        ])->values());
    }

    /* ------------------------------------------------------------------ */

    private function assertAbility(Request $request, string $ability): void
    {
        if (! Access::can($request->user(), $ability)) {
            throw ApiException::forbidden(ErrorCode::NO_MODULE_PERMISSION, [
                'reason' => ErrorCode::NO_MODULE_PERMISSION,
                'module' => 'M09',
                'required_permission' => Access::REQUIRED[$ability],
            ]);
        }
    }

    private function findMember(Request $request, int $id): User
    {
        return User::where('organization_id', $this->organizationId($request))->whereKey($id)->first()
            ?? throw ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => 'member', 'module' => 'M09']);
    }

    private function findInvitation(Request $request, int $id): TeamInvitation
    {
        return TeamInvitation::where('organization_id', $this->organizationId($request))->whereKey($id)->first()
            ?? throw ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => 'invitation', 'module' => 'M09']);
    }

    private function findRole(Request $request, int $id): Role
    {
        return Role::whereKey($id)->where(fn ($q) => $q->where('organization_id', $this->organizationId($request))->orWhereNull('organization_id'))->first()
            ?? throw ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => 'role', 'module' => 'M09']);
    }

    private function invitationPayload(TeamInvitation $i): array
    {
        return [
            'id' => $i->id,
            'name' => $i->name,
            'email' => $i->email,
            'role_id' => $i->role_id,
            'branch_scope' => $i->branch_scope,
            'status' => $i->status,
            'send_count' => $i->send_count,
            'expires_at' => $i->expires_at?->toIso8601String(),
        ];
    }
}
