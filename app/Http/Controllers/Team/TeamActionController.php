<?php

namespace App\Http\Controllers\Team;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Team\AuditTrailService;
use App\Services\Team\InvitationService;
use App\Services\Team\MemberLifecycleService;
use App\Services\Team\RoleInsightService;
use App\Support\M09M10\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * إجراءات شاشات M09 الجديدة (لوحة التصميم ص 53–56): حالة العضوية، إعادة توزيع العمل، الدعوات،
 * أثر تغيير الدور، والتصدير المسموح. كل إجراء: بوابة صلاحية + عزل مؤسسة + تحقق + تدقيق في الخدمة.
 */
class TeamActionController extends Controller
{
    public function __construct(
        private MemberLifecycleService $lifecycle,
        private InvitationService $invitations,
    ) {}

    /* ------------------------------------------------------------------ */
    /* حالة العضوية                                                          */
    /* ------------------------------------------------------------------ */

    public function status(Request $request, User $member, string $action): RedirectResponse|Response
    {
        if (! Access::can($request->user(), 'members')) {
            return Access::deny('members');
        }

        if ($member->organization_id !== $request->user()->organization_id) {
            return $this->outside();
        }

        $data = $request->validate([
            'reason' => [$action === 'revoke' ? 'required' : 'nullable', 'string', 'max:500'],
        ]);

        return $this->attempt(function () use ($request, $member, $action, $data) {
            match ($action) {
                'suspend' => $this->lifecycle->suspend($request->user(), $member, $data['reason'] ?? null),
                'revoke' => $this->lifecycle->revoke($request->user(), $member, $data['reason'] ?? null),
                'reactivate' => $this->lifecycle->reactivate($request->user(), $member, $data['reason'] ?? null),
            };

            return __('m09m10.members.toasts.'.$action, ['name' => $member->name]);
        }, 'member_form');
    }

    public function reassign(Request $request, User $member): RedirectResponse|Response
    {
        if (! Access::can($request->user(), 'members')) {
            return Access::deny('members');
        }

        if ($member->organization_id !== $request->user()->organization_id) {
            return $this->outside();
        }

        $data = $request->validate([
            'to_user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('organization_id', $request->user()->organization_id)],
        ]);

        return $this->attempt(function () use ($request, $member, $data) {
            $moved = $this->lifecycle->reassignWork($request->user(), $member, User::findOrFail($data['to_user_id']));

            return __('m09m10.members.toasts.reassigned', ['n' => array_sum($moved)]);
        }, 'member_form');
    }

    public function exportMembers(Request $request): Response
    {
        $user = $request->user();

        if (! Access::can($user, 'team_export')) {
            return Access::deny('team_export');
        }

        $rows = $this->lifecycle->directory($user->organization_id)['rows'];
        $branches = \App\Models\Branch::where('organization_id', $user->organization_id)->pluck('name', 'id');

        app(AuditLogService::class)->log('team.members_exported', 'M09', null, null, null,
            ['count' => $rows->count()], $user->id, $user->organization_id);

        return response()->streamDownload(function () use ($rows, $branches) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn ($c) => __('m09m10.members.export_cols.'.$c), ['name', 'email', 'role', 'scope', 'status', 'last_activity']));
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r->name, $r->email,
                    $r->roles->pluck('name')->implode('، '),
                    $r->scopes->map(fn ($s) => $s === null ? __('m09m10.common.all_branches') : collect($s)->map(fn ($id) => $branches[$id] ?? '#'.$id)->implode('، '))->implode(' | '),
                    __('m09m10.members.statuses.'.$r->status),
                    $r->last_activity_at?->format('Y-m-d H:i') ?? '',
                ]);
            }
            fclose($out);
        }, 'team-members-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /* ------------------------------------------------------------------ */
    /* الدعوات                                                              */
    /* ------------------------------------------------------------------ */

    public function invite(Request $request): RedirectResponse|Response
    {
        if (! Access::can($request->user(), 'members')) {
            return Access::deny('members');
        }

        $data = $this->validateInvitation($request, true);

        return $this->attempt(function () use ($request, $data) {
            [$invitation, $token] = $this->invitations->invite($request->user(), $data);
            $this->flashLink($request, $invitation, $token);

            return __('m09m10.invitations.toasts.created', ['email' => $invitation->email]);
        }, 'invite_form', true);
    }

    public function updateInvitation(Request $request, TeamInvitation $invitation): RedirectResponse|Response
    {
        if (! Access::can($request->user(), 'members')) {
            return Access::deny('members');
        }

        if ($invitation->organization_id !== $request->user()->organization_id) {
            return $this->outside();
        }

        $data = $this->validateInvitation($request, false);

        return $this->attempt(function () use ($request, $invitation, $data) {
            $this->invitations->update($request->user(), $invitation, $data);

            return __('m09m10.invitations.toasts.updated');
        }, 'invite_form');
    }

    public function resendInvitation(Request $request, TeamInvitation $invitation): RedirectResponse|Response
    {
        if (! Access::can($request->user(), 'members')) {
            return Access::deny('members');
        }

        if ($invitation->organization_id !== $request->user()->organization_id) {
            return $this->outside();
        }

        return $this->attempt(function () use ($request, $invitation) {
            $token = $this->invitations->resend($request->user(), $invitation);
            $this->flashLink($request, $invitation, $token);

            return __('m09m10.invitations.toasts.resent', ['email' => $invitation->email]);
        }, 'member_form');
    }

    public function revokeInvitation(Request $request, TeamInvitation $invitation): RedirectResponse|Response
    {
        if (! Access::can($request->user(), 'members')) {
            return Access::deny('members');
        }

        if ($invitation->organization_id !== $request->user()->organization_id) {
            return $this->outside();
        }

        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;

        return $this->attempt(function () use ($request, $invitation, $reason) {
            $this->invitations->revoke($request->user(), $invitation, $reason);

            return __('m09m10.invitations.toasts.revoked');
        }, 'member_form');
    }

    /* ------------------------------------------------------------------ */
    /* الأدوار — أثر التغيير                                                 */
    /* ------------------------------------------------------------------ */

    /** معاينة أثر استبدال صلاحيات الدور قبل الحفظ (JSON للحوار؛ قراءة صرفة). */
    public function roleImpact(Request $request, Role $role): Response
    {
        $orgId = $request->user()->organization_id;

        if ($role->organization_id !== null && $role->organization_id !== $orgId) {
            return response()->json(['message' => __('messages.team.role_outside_organization')], 404);
        }

        $keys = $request->validate(['permissions' => ['present', 'array'], 'permissions.*' => ['string', 'max:80']])['permissions'];
        $impact = app(RoleInsightService::class)->impact($orgId, $role, $keys);

        return response()->json([
            'added' => $impact['added'],
            'removed' => $impact['removed'],
            'unknown' => $impact['unknown'],
            'affected_count' => $impact['affected_count'],
            'affected' => $impact['affected']->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values(),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* سجل التدقيق — تصدير                                                   */
    /* ------------------------------------------------------------------ */

    public function exportAudit(Request $request, AuditTrailService $trail): Response
    {
        $user = $request->user();

        if (! Access::can($user, 'audit')) {
            return Access::deny('audit');
        }

        if (! Access::can($user, 'team_export')) {
            return Access::deny('team_export');
        }

        $filters = $request->validate([
            'actor' => ['nullable', 'integer'],
            'action' => ['nullable', 'string', 'max:120'],
            'module' => ['nullable', Rule::in(array_keys(config('schoolfinder.modules')))],
            'period' => ['nullable', Rule::in(array_merge(['all'], array_map('strval', config('m09m10.audit.periods'))))],
        ]);
        $period = $filters['period'] ?? (string) config('m09m10.audit.default_period');
        $filters['period'] = $period === 'all' ? null : (int) $period;

        $logs = $trail->withLabels($trail->query($user, $filters)->with('user:id,name')->latest('created_at')->latest('id')->limit(5000)->get());

        // التصدير نفسه يُسجَّل في السجل (لوحة التصميم ص 56 «ويُسجل هو نفسه في السجل»).
        app(AuditLogService::class)->log('team.audit_exported', 'M09', null, null, null,
            ['count' => $logs->count(), 'filters' => array_filter($filters)], $user->id, $user->organization_id);

        return response()->streamDownload(function () use ($logs) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn ($c) => __('m09m10.audit.cols.'.$c), ['time', 'actor', 'action', 'record', 'change', 'reason']));
            foreach ($logs as $log) {
                fputcsv($out, [
                    $log->created_at?->format('Y-m-d H:i'),
                    $log->user?->name ?? __('m09m10.audit.system'),
                    AuditTrailService::actionLabel($log->action),
                    $log->entity_label ?? '',
                    AuditTrailService::changeSummary($log),
                    AuditTrailService::reason($log) ?? '',
                ]);
            }
            fclose($out);
        }, 'audit-log-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /* ------------------------------------------------------------------ */

    private function validateInvitation(Request $request, bool $create): array
    {
        $orgId = $request->user()->organization_id;

        $rules = [
            'name' => [$create ? 'required' : 'nullable', 'string', 'max:120'],
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $orgId))],
            'all_branches' => ['nullable', 'boolean'],
            'branches' => ['nullable', 'array'],
            'branches.*' => ['integer'],
        ];

        if ($create) {
            $rules['email'] = ['required', 'email', 'max:120'];
            $rules['locale'] = ['nullable', Rule::in(['ar', 'en'])];
        }

        $data = $request->validate($rules);
        $data['all_branches'] = (bool) ($data['all_branches'] ?? false);
        $data['branches'] = $data['branches'] ?? [];

        return $data;
    }

    /** الرابط سرّ لمرة واحدة: في وميض الجلسة فقط، لا يُحفظ ولا يُسجَّل. */
    private function flashLink(Request $request, TeamInvitation $invitation, string $token): void
    {
        $request->session()->flash('sf_invite_link_once', [
            'email' => $invitation->email,
            'url' => route('team.invitations.accept', ['token' => $token]),
        ]);
    }

    private function attempt(callable $fn, string $bag, bool $withInput = false): RedirectResponse
    {
        try {
            $message = $fn();
        } catch (ValidationException $e) {
            $back = back()->withErrors([...$e->errors(), $bag => collect($e->errors())->flatten()->implode(' • ')]);

            return $withInput ? $back->withInput() : $back;
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => $message]);
    }

    private function outside(): Response
    {
        return response()->view('errors.permission', ['module' => 'M09', 'requiredPermission' => 'm09.record', 'record' => true], 403);
    }
}
