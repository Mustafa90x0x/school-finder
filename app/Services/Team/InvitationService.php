<?php

namespace App\Services\Team;

use App\Exceptions\DomainRuleViolation;
use App\Models\Branch;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * دعوات الأعضاء — M09 S01 (ص 53).
 *
 * «الدعوة تحدد الدور والنطاق مسبقًا، ولا تمنح صلاحية قبل قبولها»:
 *  - لا مستخدم ولا تعيين نطاق قبل القبول؛ القبول يُنشئهما معاً من الدعوة.
 *  - الرمز سرّ يُعرض مرة واحدة ويُحفظ مُجزّأ (sha256). «إعادة الإرسال» تُصدر رمزاً جديداً وتُبطل القديم.
 *  - مدة الصلاحية config('m09m10.invitations.ttl_hours') — null = قرار منصة معلق (بلا انتهاء).
 *  - التسليم: لا مزوّد بريد موصول في هذه النسخة؛ الرابط يُسلَّم للمدعو يدوياً.
 *  - حدود التفويض (DelegationGuard) تنطبق على دور الدعوة ونطاقها كما تنطبق على الإسناد المباشر.
 */
class InvitationService
{
    public function __construct(private AuditLogService $audit, private DelegationGuard $guard) {}

    /**
     * @param  array{name:string,email:string,locale?:?string,role_id:int,all_branches?:bool,branches?:array}  $data
     * @return array{0: TeamInvitation, 1: string}
     */
    public function invite(User $actor, array $data): array
    {
        $email = Str::lower(trim($data['email']));

        if (User::where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => [__('m09m10.invitations.errors.email_taken')]]);
        }

        if (TeamInvitation::where('organization_id', $actor->organization_id)->where('email', $email)->where('status', 'pending')->exists()) {
            throw DomainRuleViolation::make('INVITATION_PENDING', ['email' => __('m09m10.invitations.errors.already_pending')]);
        }

        $role = $this->usableRole($actor, (int) $data['role_id']);
        $scope = $this->branchScope($actor->organization_id, $data);

        $this->guard->assertCanGrantRole($actor, $role);
        $this->guard->assertCanGrantBranches($actor, $scope);

        $token = $this->newToken();

        $invitation = TeamInvitation::create([
            'organization_id' => $actor->organization_id,
            'name' => $data['name'],
            'email' => $email,
            'locale' => $data['locale'] ?? 'ar',
            'role_id' => $role->id,
            'branch_scope' => $scope,
            'token_hash' => hash('sha256', $token),
            'status' => 'pending',
            'invited_by' => $actor->id,
            'send_count' => 1,
            'last_sent_at' => now(),
            'expires_at' => $this->expiry(),
        ]);

        $this->audit->log('team.invitation_created', 'M09', $invitation->getMorphClass(), $invitation->id, null,
            ['email' => $email, 'role_id' => $role->id, 'branch_scope' => $scope], $actor->id, $actor->organization_id);

        return [$invitation, $token];
    }

    /** «إعادة الإرسال»: رمز جديد يُبطل السابق، ومدة صلاحية جديدة إن ضُبطت. */
    public function resend(User $actor, TeamInvitation $invitation): string
    {
        $this->assertPending($invitation);

        $token = $this->newToken();

        $invitation->forceFill([
            'token_hash' => hash('sha256', $token),
            'send_count' => $invitation->send_count + 1,
            'last_sent_at' => now(),
            'expires_at' => $this->expiry(),
        ])->save();

        $this->audit->log('team.invitation_resent', 'M09', $invitation->getMorphClass(), $invitation->id,
            ['send_count' => $invitation->send_count - 1], ['send_count' => $invitation->send_count], $actor->id, $actor->organization_id);

        return $token;
    }

    /** تعديل دور الدعوة ونطاقها قبل قبولها. */
    public function update(User $actor, TeamInvitation $invitation, array $data): TeamInvitation
    {
        $this->assertPending($invitation);

        $role = $this->usableRole($actor, (int) $data['role_id']);
        $scope = $this->branchScope($actor->organization_id, $data);

        $this->guard->assertCanGrantRole($actor, $role);
        $this->guard->assertCanGrantBranches($actor, $scope);

        $old = $invitation->only(['name', 'role_id', 'branch_scope']);

        $invitation->update([
            'name' => $data['name'] ?? $invitation->name,
            'role_id' => $role->id,
            'branch_scope' => $scope,
        ]);

        $this->audit->log('team.invitation_updated', 'M09', $invitation->getMorphClass(), $invitation->id,
            $old, $invitation->only(['name', 'role_id', 'branch_scope']), $actor->id, $actor->organization_id);

        return $invitation->fresh();
    }

    public function revoke(User $actor, TeamInvitation $invitation, ?string $reason = null): TeamInvitation
    {
        $this->assertPending($invitation);

        $invitation->forceFill(['status' => 'revoked', 'revoked_at' => now()])->save();

        $this->audit->log('team.invitation_revoked', 'M09', $invitation->getMorphClass(), $invitation->id,
            ['status' => 'pending'], ['status' => 'revoked', 'reason' => $reason], $actor->id, $actor->organization_id);

        return $invitation;
    }

    /** دعوة صالحة للقبول بالرمز، أو null (مجهول/مقبول/ملغى/منتهٍ) — بلا تمييز يكشف للزائر أيّها. */
    public function findUsable(string $token): ?TeamInvitation
    {
        $invitation = TeamInvitation::where('token_hash', hash('sha256', $token))->first();

        if ($invitation === null || ! $invitation->isPending() || $invitation->isExpired()) {
            return null;
        }

        return $invitation;
    }

    /** القبول: يُنشئ المستخدم وتعيينه بالدور والنطاق المحفوظين، ثم تُغلق الدعوة. */
    public function accept(string $token, string $password): User
    {
        return DB::transaction(function () use ($token, $password) {
            $invitation = $this->findUsable($token);

            if ($invitation === null) {
                throw ValidationException::withMessages(['token' => [__('m09m10.invitations.errors.invalid_link')]]);
            }

            if (User::where('email', $invitation->email)->exists()) {
                throw ValidationException::withMessages(['token' => [__('m09m10.invitations.errors.email_taken')]]);
            }

            $user = User::create([
                'name' => $invitation->name,
                'email' => $invitation->email,
                'password' => $password,
                'locale' => $invitation->locale,
                'is_active' => true,
                'must_change_password' => false,
                'organization_id' => $invitation->organization_id,
            ]);

            // Repair Phase 0 (DEP-07): البريد ثابت في الدعوة التي أصدرها مدير
            // مخوَّل ولا يُعدَّل عند القبول، والرمز (48 محرفاً، مُجزَّأ، لمرة
            // واحدة، بصلاحية زمنية) يثبت أن القابل استلم الرابط المخصص لهذا
            // العنوان. لذلك يُعلَّم البريد موثَّقاً هنا؛ وإلا رفض الـ API (و
            // مسارات الويب المحمية بـ verified) كل عضو مدعو بـ email_unverified.
            // شرط التحقق نفسه (SF_API_REQUIRE_VERIFIED) لم يتغير.
            $user->forceFill(['email_verified_at' => now()])->save();

            RoleUser::create([
                'organization_id' => $invitation->organization_id,
                'user_id' => $user->id,
                'role_id' => $invitation->role_id,
                'branch_scope' => $invitation->branch_scope,
            ]);

            $invitation->forceFill(['status' => 'accepted', 'accepted_at' => now(), 'accepted_user_id' => $user->id])->save();

            $this->audit->log('team.invitation_accepted', 'M09', $invitation->getMorphClass(), $invitation->id,
                ['status' => 'pending'], ['status' => 'accepted', 'user_id' => $user->id, 'role_id' => $invitation->role_id, 'branch_scope' => $invitation->branch_scope],
                $user->id, $invitation->organization_id);

            return $user;
        });
    }

    /* ------------------------------------------------------------------ */

    private function assertPending(TeamInvitation $invitation): void
    {
        if (! $invitation->isPending()) {
            throw DomainRuleViolation::make('INVITATION_NOT_PENDING', ['invitation' => __('m09m10.invitations.errors.not_pending')]);
        }
    }

    private function newToken(): string
    {
        return Str::random(48);
    }

    private function expiry(): ?\Illuminate\Support\Carbon
    {
        $ttl = config('m09m10.invitations.ttl_hours');

        return $ttl ? now()->addHours((int) $ttl) : null;
    }

    private function usableRole(User $actor, int $roleId): Role
    {
        $role = Role::whereKey($roleId)
            ->where(fn ($q) => $q->where('organization_id', $actor->organization_id)->orWhereNull('organization_id'))
            ->first();

        if ($role === null) {
            throw ValidationException::withMessages(['role_id' => [__('messages.team.role_outside_organization')]]);
        }

        return $role;
    }

    /**
     * دلالة S-1 نفسها: all_branches صريح ← null؛ قائمة غير فارغة من فروع المؤسسة ← هي؛ الفراغ مرفوض.
     *
     * @return array<int, string>|null
     */
    private function branchScope(int $orgId, array $data): ?array
    {
        $all = (bool) ($data['all_branches'] ?? false);
        $ids = array_values(array_unique(array_map('strval', array_filter((array) ($data['branches'] ?? []), fn ($v) => $v !== null && $v !== ''))));

        if ($all) {
            if ($ids !== []) {
                throw ValidationException::withMessages(['branches' => [__('messages.team.branches_all_conflict')]]);
            }

            return null;
        }

        if ($ids === []) {
            throw ValidationException::withMessages(['branches' => [__('messages.team.branches_required')]]);
        }

        $valid = Branch::where('organization_id', $orgId)->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (string) $id)->all();

        if (count($valid) !== count($ids)) {
            throw ValidationException::withMessages(['branches' => [__('messages.team.branches_outside_organization', ['ids' => implode(', ', array_diff($ids, $valid))])]]);
        }

        return array_values($valid);
    }
}
