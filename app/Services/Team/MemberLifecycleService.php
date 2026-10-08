<?php

namespace App\Services\Team;

use App\Exceptions\DomainRuleViolation;
use App\Exceptions\ErrorCode;
use App\Models\AuditLog;
use App\Models\Inquiry;
use App\Models\Opportunity;
use App\Models\OpportunityTask;
use App\Models\RoleUser;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Models\Visit;
use App\Services\AuditLogService;
use App\Services\InquiryService;
use App\Services\OpportunityService;
use App\Services\TaskService;
use App\Services\VisitService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * دورة حياة العضوية — M09 S01 (لوحة التصميم ص 53).
 *
 * الحالات: دعوة معلقة (TeamInvitation) · نشط · معلق · ملغى (User::membershipStatus()).
 * أثر التعليق أو الإلغاء:
 *  - النشاط التاريخي يبقى كما هو (لا حذف لسجل التدقيق ولا لما نفّذه).
 *  - الفرص والمواعيد والمهام والمحادثات المفتوحة تُنقل إلى مسؤول محدد (reassignWork) — لا تُترك بلا مسؤول.
 *  - الجلسات النشطة تُنهى: EnsureUserIsActive يُخرج الجلسة في الطلب التالي، وTokenService يرفض رموز الـ API.
 */
class MemberLifecycleService
{
    public function __construct(private AuditLogService $audit) {}

    public static function statuses(): array
    {
        return ['invited', 'active', 'suspended', 'revoked'];
    }

    /* ------------------------------------------------------------------ */
    /* الدليل                                                               */
    /* ------------------------------------------------------------------ */

    /**
     * صفوف شاشة الأعضاء: الأعضاء + الدعوات المعلقة في قائمة واحدة، مع المرشّحات الحقيقية.
     *
     * @param  array{status?: ?string, branch?: ?int, role?: ?int, q?: ?string}  $filters
     * @return array{rows: Collection, counts: array<string,int>}
     */
    public function directory(int $orgId, array $filters = []): array
    {
        $members = User::where('organization_id', $orgId)
            ->with(['roleAssignments' => fn ($q) => $q->where('organization_id', $orgId)->with('role:id,name,key,is_system,description')])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        $invites = TeamInvitation::where('organization_id', $orgId)
            ->where('status', 'pending')
            ->with('role:id,name,key')
            ->orderByDesc('id')
            ->get();

        $lastAudit = AuditLog::query()
            ->where('organization_id', $orgId)
            ->whereIn('user_id', $members->pluck('id'))
            ->groupBy('user_id')
            ->selectRaw('user_id, MAX(created_at) as last_at')
            ->pluck('last_at', 'user_id');

        $rows = collect();

        foreach ($members as $member) {
            $audit = $lastAudit[$member->id] ?? null;
            $audit = $audit ? \Illuminate\Support\Carbon::parse($audit) : null;
            $login = $member->last_login_at;
            $last = collect([$audit, $login])->filter()->sortDesc()->first();

            $rows->push((object) [
                'type' => 'member',
                'id' => $member->id,
                'model' => $member,
                'name' => $member->name,
                'email' => $member->email,
                'status' => $member->membershipStatus(),
                'roles' => $member->roleAssignments->map(fn ($a) => $a->role)->filter()->values(),
                'role_ids' => $member->roleAssignments->pluck('role_id')->map(fn ($v) => (int) $v)->all(),
                'scopes' => $member->roleAssignments->map(fn ($a) => $a->branch_scope),
                'last_activity_at' => $last,
                'never_signed_in' => $login === null && $audit === null,
            ]);
        }

        foreach ($invites as $invite) {
            $rows->push((object) [
                'type' => 'invitation',
                'id' => $invite->id,
                'model' => $invite,
                'name' => $invite->name,
                'email' => $invite->email,
                'status' => 'invited',
                'roles' => collect([$invite->role])->filter(),
                'role_ids' => [(int) $invite->role_id],
                'scopes' => collect([$invite->branch_scope]),
                'last_activity_at' => null,
                'never_signed_in' => true,
            ]);
        }

        $counts = [
            'all' => $rows->count(),
            'active' => $rows->where('status', 'active')->count(),
            'invited' => $rows->where('status', 'invited')->count(),
            'inactive' => $rows->whereIn('status', ['suspended', 'revoked'])->count(),
        ];

        $status = $filters['status'] ?? null;
        $branch = $filters['branch'] ?? null;
        $role = $filters['role'] ?? null;
        $q = trim((string) ($filters['q'] ?? ''));

        $filtered = $rows
            ->when($status === 'active', fn ($c) => $c->where('status', 'active'))
            ->when($status === 'invited', fn ($c) => $c->where('status', 'invited'))
            ->when($status === 'inactive', fn ($c) => $c->whereIn('status', ['suspended', 'revoked']))
            ->when($role, fn ($c) => $c->filter(fn ($r) => in_array((int) $role, $r->role_ids, true)))
            // الفرع: من نطاقه «كل الفروع» (null) يشمل كل فرع؛ وإلا يجب أن يرد الفرع في قائمته.
            ->when($branch, fn ($c) => $c->filter(fn ($r) => $r->scopes->contains(fn ($s) => $s === null || in_array((string) $branch, array_map('strval', (array) $s), true))))
            ->when($q !== '', fn ($c) => $c->filter(fn ($r) => str_contains(mb_strtolower($r->name.' '.$r->email), mb_strtolower($q))))
            ->values();

        return ['rows' => $filtered, 'counts' => $counts];
    }

    /* ------------------------------------------------------------------ */
    /* الحالة                                                               */
    /* ------------------------------------------------------------------ */

    public function suspend(User $actor, User $member, ?string $reason = null): User
    {
        return $this->deactivate($actor, $member, 'suspended', $reason);
    }

    public function revoke(User $actor, User $member, ?string $reason = null): User
    {
        return $this->deactivate($actor, $member, 'revoked', $reason);
    }

    public function reactivate(User $actor, User $member, ?string $reason = null): User
    {
        $from = $member->membershipStatus();

        if ($from === 'active') {
            throw DomainRuleViolation::make('MEMBER_ALREADY_ACTIVE', ['member_form' => __('m09m10.members.errors.already_active')]);
        }

        $member->forceFill(['is_active' => true, 'suspended_at' => null, 'revoked_at' => null])->save();

        $this->audit->log('team.member_reactivated', 'M09', $member->getMorphClass(), $member->getKey(),
            ['status' => $from], ['status' => 'active', 'reason' => $reason], $actor->id, $actor->organization_id);

        return $member->fresh();
    }

    private function deactivate(User $actor, User $member, string $to, ?string $reason): User
    {
        if ($member->is($actor)) {
            throw DomainRuleViolation::make(ErrorCode::CANNOT_MODIFY_SELF, ['member_form' => __('messages.team.self_toggle_error')]);
        }

        $from = $member->membershipStatus();

        if ($from === $to) {
            throw DomainRuleViolation::make('MEMBER_STATUS_UNCHANGED', ['member_form' => __('m09m10.members.errors.already_'.$to)]);
        }

        // آخر مدير عام نشط لا يُعلَّق ولا يُلغى (منع قفل النظام) — القاعدة نفسها في TeamService::toggleMember.
        if ($member->is_active && $member->isSuperAdmin()) {
            $activeAdmins = User::query()
                ->where('organization_id', $actor->organization_id)
                ->where('is_active', true)
                ->whereHas('roleAssignments', fn ($q) => $q->whereHas('role', fn ($r) => $r->where('key', 'super-admin')))
                ->count();

            if ($activeAdmins <= 1) {
                throw DomainRuleViolation::make(ErrorCode::LAST_ADMIN, ['member_form' => __('messages.team.last_admin_error')]);
            }
        }

        $member->forceFill([
            'is_active' => false,
            'suspended_at' => $to === 'suspended' ? now() : $member->suspended_at,
            'revoked_at' => $to === 'revoked' ? now() : null,
        ])->save();

        // رموز الـ API تُرفض لغير النشط في TokenService؛ وجلسة الويب تُنهى في الطلب التالي (EnsureUserIsActive).
        $this->audit->log($to === 'revoked' ? 'team.member_revoked' : 'team.member_suspended', 'M09',
            $member->getMorphClass(), $member->getKey(),
            ['status' => $from], ['status' => $to, 'reason' => $reason, 'open_work' => $this->openWork($member)['total']],
            $actor->id, $actor->organization_id);

        return $member->fresh();
    }

    /* ------------------------------------------------------------------ */
    /* العمل المفتوح وإعادة التوزيع                                          */
    /* ------------------------------------------------------------------ */

    /**
     * ما بقي مفتوحاً باسم العضو، وما نفّذه تاريخياً (يبقى كما هو).
     *
     * @return array{opportunities:int, tasks:int, inquiries:int, visits:int, total:int, history:int}
     */
    public function openWork(User $member): array
    {
        $orgId = $member->organization_id;

        $opportunities = Opportunity::where('organization_id', $orgId)->where('assigned_to', $member->id)
            ->where('outcome', 'open')->count();
        $tasks = OpportunityTask::where('organization_id', $orgId)->where('assigned_to', $member->id)
            ->whereIn('status', TaskService::activeStatuses())->count();
        $inquiries = Inquiry::where('organization_id', $orgId)->where('assigned_to', $member->id)
            ->whereNull('parent_id')->whereIn('processing_status', ['new', 'in_progress', 'replied'])->count();
        $visits = Visit::where('organization_id', $orgId)->where('responsible_id', $member->id)
            ->whereIn('status', $this->openVisitStatuses())->count();
        $history = AuditLog::where('organization_id', $orgId)->where('user_id', $member->id)->count();

        return [
            'opportunities' => $opportunities,
            'tasks' => $tasks,
            'inquiries' => $inquiries,
            'visits' => $visits,
            'total' => $opportunities + $tasks + $inquiries + $visits,
            'history' => $history,
        ];
    }

    /**
     * نقل العمل المفتوح إلى مسؤول نشط في المؤسسة نفسها، عبر خدمات الموديولات (قواعدها وتدقيقها):
     * الفرص (ومهامها تتبعها — TaskService::followOpportunityAssignee) · المحادثات · المواعيد القادمة.
     *
     * @return array{opportunities:int, tasks:int, inquiries:int, visits:int}
     */
    public function reassignWork(User $actor, User $from, User $to): array
    {
        if ($from->organization_id !== $actor->organization_id || $to->organization_id !== $actor->organization_id) {
            throw DomainRuleViolation::make(ErrorCode::NOT_FOUND, ['to_user_id' => __('messages.team.user_outside_organization')], 404);
        }

        if ($from->is($to)) {
            throw DomainRuleViolation::make('REASSIGN_SAME_MEMBER', ['to_user_id' => __('m09m10.members.errors.reassign_same')], 422);
        }

        if (! $to->is_active) {
            throw DomainRuleViolation::make('REASSIGN_TARGET_INACTIVE', ['to_user_id' => __('m09m10.members.errors.reassign_inactive')], 422);
        }

        $before = $this->openWork($from);

        DB::transaction(function () use ($actor, $from, $to) {
            $opps = app(OpportunityService::class);
            Opportunity::where('organization_id', $actor->organization_id)->where('assigned_to', $from->id)
                ->where('outcome', 'open')->get()
                ->each(fn (Opportunity $o) => $opps->assign($actor, $o, $to->id));

            // مهام بقيت باسمه على فرص ليست له (حالات قديمة) — تُنقل مع سجلها.
            OpportunityTask::where('organization_id', $actor->organization_id)->where('assigned_to', $from->id)
                ->whereIn('status', TaskService::activeStatuses())->get()
                ->each(function (OpportunityTask $t) use ($actor, $from, $to) {
                    $t->forceFill(['assigned_to' => $to->id])->save();
                    $this->audit->log('task.reassigned', 'M02', $t->getMorphClass(), $t->id,
                        ['assigned_to' => $from->id], ['assigned_to' => $to->id, 'opportunity_id' => $t->opportunity_id, 'via' => 'team_reassign'],
                        $actor->id, $actor->organization_id);
                });

            $inq = app(InquiryService::class);
            Inquiry::where('organization_id', $actor->organization_id)->where('assigned_to', $from->id)
                ->whereNull('parent_id')->whereIn('processing_status', ['new', 'in_progress', 'replied'])->get()
                ->each(fn (Inquiry $i) => $inq->assign($actor, $i, $to->id));

            Visit::where('organization_id', $actor->organization_id)->where('responsible_id', $from->id)
                ->whereIn('status', $this->openVisitStatuses())->get()
                ->each(function (Visit $v) use ($actor, $from, $to) {
                    $v->forceFill(['responsible_id' => $to->id])->save();
                    $this->audit->log('visit.reassigned', 'M03', $v->getMorphClass(), $v->id,
                        ['responsible_id' => $from->id], ['responsible_id' => $to->id, 'branch_id' => $v->branch_id, 'via' => 'team_reassign'],
                        $actor->id, $actor->organization_id);
                });
        });

        $moved = collect($before)->only(['opportunities', 'tasks', 'inquiries', 'visits'])->all();

        $this->audit->log('team.work_reassigned', 'M09', $from->getMorphClass(), $from->getKey(),
            ['assigned_to' => $from->id], ['assigned_to' => $to->id, 'moved' => $moved], $actor->id, $actor->organization_id);

        return $moved;
    }

    /** @return array<int, string> */
    private function openVisitStatuses(): array
    {
        return collect(VisitService::statuses())->filter(fn ($s) => ! ($s['terminal'] ?? false))->keys()->all();
    }

    /**
     * أعضاء غير نشطين بقي باسمهم عمل مفتوح — يُعرض لكلٍّ شريط «إعادة توزيع العمل».
     *
     * @return Collection<int, array{member: User, work: array}>
     */
    public function inactiveWithWork(int $orgId): Collection
    {
        return User::where('organization_id', $orgId)->where('is_active', false)->orderBy('name')->get()
            ->map(fn (User $u) => ['member' => $u, 'work' => $this->openWork($u)])
            ->values();
    }
}
