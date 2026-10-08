<?php

namespace App\Services;

use App\Exceptions\DomainRuleViolation;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Capacity;
use App\Models\DiscountEntitlement;
use App\Models\DiscountRule;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * الخصومات والمنح (لوحة التصميم M05 S04).
 *
 * قواعد التصميم:
 * - القيم والشروط غير المضبوطة تبقى بين قوسين؛ لا تُفترض نسب أو حدود (الحقول null).
 * - القاعدة تُعتمد قبل أن تُربط بأي طلب، والاعتماد يحتاج القيمة وشروط الأهلية وحدود الاستخدام.
 * - المعتمدة لا تُعدَّل في مكانها؛ تُستبدل بإصدار جديد (مسودة supersedes_id) — اعتماده يجعل السابقة «سابقة».
 * - لا يُعلَّم خصم «مطبق» وشرطه غير متحقق؛ ما لا يُثبت من السجل يبقى «بانتظار إثبات».
 * - الخصم يُقرأ مع إصدار الرسوم الذي حفظه الطلب، لا مع أحدث إصدار.
 * - الاعتماد والربط والإثبات بالصلاحية المالية (m05.finance.manage)، وكلها في سجل التدقيق.
 */
class DiscountService
{
    public const NOT_DRAFT = 'discount_rule_not_draft';

    public const NOT_APPROVED = 'discount_rule_not_approved';

    public const INCOMPLETE = 'discount_rule_incomplete';

    public const LIMIT_REACHED = 'discount_limit_reached';

    public const OUT_OF_RULE_SCOPE = 'discount_out_of_rule_scope';

    public const ALREADY_LINKED = 'discount_already_linked';

    public const NOT_PENDING = 'discount_entitlement_not_pending';

    public const NOTE_REQUIRED = 'discount_note_required';

    public const DRAFT_EXISTS = 'discount_rule_draft_exists';

    public const EDIT_CONFLICT = 'edit_conflict';

    public function __construct(private AuditLogService $audit) {}

    /* ------------------------------------------------------------------ */
    /* عرض القاعدة (القوسان حيث لا قيمة)                                    */
    /* ------------------------------------------------------------------ */

    public static function valueLabel(DiscountRule $rule, string $currency = ''): string
    {
        if ($rule->value === null) {
            return __('m05.discounts.bracket.value');
        }

        $n = rtrim(rtrim(number_format((float) $rule->value, 2, '.', ','), '0'), '.');

        return $rule->kind === 'fixed'
            ? trim($n.' '.$currency)
            : __('m05.discounts.value_percent', ['value' => $n]);
    }

    public static function eligibilityLabel(DiscountRule $rule): string
    {
        if (filled($rule->eligibility_text)) {
            return $rule->eligibility_text;
        }

        return match ($rule->eligibility) {
            'siblings' => $rule->eligibility_min_children
                ? __('m05.discounts.elig.siblings', ['n' => $rule->eligibility_min_children])
                : __('m05.discounts.bracket.eligibility'),
            'early_payment' => $rule->eligibility_deadline
                ? __('m05.discounts.elig.early_payment', ['date' => self::date($rule->eligibility_deadline)])
                : __('m05.discounts.bracket.eligibility'),
            'staff' => __('m05.discounts.elig.staff'),
            default => __('m05.discounts.bracket.eligibility'),
        };
    }

    public static function limitLabel(DiscountRule $rule): string
    {
        return match ($rule->usage_limit) {
            'per_family' => $rule->usage_limit_count
                ? __('m05.discounts.limit.per_family', ['n' => $rule->usage_limit_count])
                : __('m05.discounts.bracket.limit_family'),
            'per_application' => __('m05.discounts.limit.per_application'),
            'per_year' => $rule->usage_limit_count
                ? __('m05.discounts.limit.per_year', ['n' => $rule->usage_limit_count])
                : __('m05.discounts.bracket.limit_year'),
            'unlimited' => __('m05.discounts.limit.unlimited'),
            default => __('m05.discounts.bracket.limit'),
        };
    }

    /** كيف يُتحقَّق من الأهلية (بطاقة التصميم). */
    public static function verificationLabel(DiscountRule $rule): string
    {
        return match ($rule->eligibility) {
            'siblings' => __('m05.discounts.verify.siblings'),
            'early_payment' => $rule->eligibility_deadline
                ? __('m05.discounts.verify.early_payment', ['date' => self::date($rule->eligibility_deadline)])
                : __('m05.discounts.bracket.eligibility'),
            'staff' => __('m05.discounts.bracket.staff_proof'),
            default => __('m05.discounts.bracket.eligibility'),
        };
    }

    /**
     * ما يمنع اعتماد القاعدة. فارغ = جاهزة.
     *
     * @return array<int, string>
     */
    public static function approvalGaps(DiscountRule $rule): array
    {
        $gaps = [];

        if ($rule->value === null) {
            $gaps[] = __('m05.discounts.gap.value');
        }

        if ($rule->eligibility === 'siblings' && ! $rule->eligibility_min_children) {
            $gaps[] = __('m05.discounts.gap.min_children');
        }

        if ($rule->eligibility === 'early_payment' && ! $rule->eligibility_deadline) {
            $gaps[] = __('m05.discounts.gap.deadline');
        }

        if ($rule->eligibility === 'other' && blank($rule->eligibility_text)) {
            $gaps[] = __('m05.discounts.gap.eligibility');
        }

        if ($rule->usage_limit === null
            || (in_array($rule->usage_limit, ['per_family', 'per_year'], true) && ! $rule->usage_limit_count)) {
            $gaps[] = __('m05.discounts.gap.limit');
        }

        return $gaps;
    }

    /* ------------------------------------------------------------------ */
    /* القواعد                                                              */
    /* ------------------------------------------------------------------ */

    public function create(User $user, array $data): DiscountRule
    {
        $rule = DiscountRule::create($this->normalize($data) + [
            'organization_id' => $user->organization_id,
            'status' => 'draft',
            'version' => 1,
            'created_by' => $user->id,
        ]);

        $this->audit->log('discount_rule.created', 'M05', $rule->getMorphClass(), $rule->id,
            null, $rule->only(['name', 'kind', 'value', 'eligibility', 'usage_limit']), $user->id, $user->organization_id);

        return $rule->fresh();
    }

    public function update(User $user, DiscountRule $rule, array $data, ?int $lockVersion = null): DiscountRule
    {
        $this->assertDraft($rule);
        $this->assertLock($rule, $lockVersion);

        $old = $rule->only(['name', 'kind', 'value', 'eligibility', 'usage_limit', 'usage_limit_count']);
        $rule->update($this->normalize($data) + ['lock_version' => $rule->lock_version + 1]);

        $this->audit->log('discount_rule.updated', 'M05', $rule->getMorphClass(), $rule->id,
            $old, $rule->only(array_keys($old)), $user->id, $user->organization_id);

        return $rule->fresh();
    }

    public function approve(User $user, DiscountRule $rule, ?int $lockVersion = null): DiscountRule
    {
        $this->assertDraft($rule);
        $this->assertLock($rule, $lockVersion);

        $gaps = self::approvalGaps($rule);

        if ($gaps !== []) {
            throw DomainRuleViolation::make(self::INCOMPLETE, ['rule' => implode(' · ', $gaps)]);
        }

        DB::transaction(function () use ($user, $rule) {
            if ($rule->supersedes_id) {
                DiscountRule::whereKey($rule->supersedes_id)->where('status', 'approved')->update(['status' => 'superseded']);
            }

            $rule->update([
                'status' => 'approved',
                'approved_at' => now(),
                'approved_by' => $user->id,
                'lock_version' => $rule->lock_version + 1,
            ]);
        });

        $this->audit->log('discount_rule.approved', 'M05', $rule->getMorphClass(), $rule->id,
            ['status' => 'draft'], ['status' => 'approved', 'supersedes_id' => $rule->supersedes_id], $user->id, $user->organization_id);

        return $rule->fresh();
    }

    /** «تُستبدل بإصدار جديد»: مسودة منسوخة من قاعدة معتمدة. */
    public function newVersion(User $user, DiscountRule $rule): DiscountRule
    {
        if ($rule->status !== 'approved') {
            throw DomainRuleViolation::make(self::NOT_APPROVED, ['rule' => __('m05.discounts.why.version_needs_approved')]);
        }

        if (DiscountRule::where('supersedes_id', $rule->id)->where('status', 'draft')->exists()) {
            throw DomainRuleViolation::make(self::DRAFT_EXISTS, ['rule' => __('m05.discounts.why.draft_exists')]);
        }

        $draft = DiscountRule::create($rule->only([
            'organization_id', 'academic_year_id', 'branch_id', 'stage', 'name', 'kind', 'value',
            'eligibility', 'eligibility_text', 'eligibility_deadline', 'eligibility_min_children',
            'usage_limit', 'usage_limit_count',
        ]) + [
            'status' => 'draft',
            'version' => $rule->version + 1,
            'supersedes_id' => $rule->id,
            'created_by' => $user->id,
        ]);

        $this->audit->log('discount_rule.version_created', 'M05', $draft->getMorphClass(), $draft->id,
            null, ['supersedes_id' => $rule->id, 'version' => $draft->version], $user->id, $user->organization_id);

        return $draft->fresh();
    }

    /* ------------------------------------------------------------------ */
    /* الاستحقاقات                                                          */
    /* ------------------------------------------------------------------ */

    public function link(User $user, DiscountRule $rule, Application $application): DiscountEntitlement
    {
        if ($rule->status !== 'approved') {
            throw DomainRuleViolation::make(self::NOT_APPROVED, ['discount_rule_id' => __('m05.discounts.why.draft_no_link')]);
        }

        if ((int) $rule->academic_year_id !== (int) $application->academic_year_id
            || ($rule->branch_id && (int) $rule->branch_id !== (int) $application->branch_id)
            || ($rule->stage && ($stage = self::stageOf($application)) !== null && $stage !== $rule->stage)) {
            throw DomainRuleViolation::make(self::OUT_OF_RULE_SCOPE, ['application_id' => __('m05.discounts.out_of_scope')]);
        }

        if (DiscountEntitlement::where('discount_rule_id', $rule->id)->where('application_id', $application->id)->exists()) {
            throw DomainRuleViolation::make(self::ALREADY_LINKED, ['application_id' => __('m05.discounts.already_linked')]);
        }

        $this->assertWithinLimit($rule, $application);

        [$status, $code, $note] = $this->verify($rule, $application);

        $entitlement = DiscountEntitlement::create([
            'organization_id' => $application->organization_id,
            'branch_id' => $application->branch_id,
            'discount_rule_id' => $rule->id,
            'application_id' => $application->id,
            'fee_schedule_id' => $application->fee_schedule_id
                ?? FeeScheduleService::currentApproved((int) $application->organization_id, (int) $application->academic_year_id)?->id,
            'status' => $status,
            'result_code' => $code,
            'result_note' => $note,
            'decided_at' => $status !== 'pending_proof' ? now() : null,
            'decided_by' => $status !== 'pending_proof' ? $user->id : null,
            'created_by' => $user->id,
        ]);

        $this->audit->log('discount.linked', 'M05', $entitlement->getMorphClass(), $entitlement->id,
            null, ['rule_id' => $rule->id, 'application_id' => $application->id, 'status' => $status, 'result' => $code],
            $user->id, $user->organization_id);

        return $entitlement->fresh();
    }

    /** إثبات يدوي موثق لاستحقاق «بانتظار إثبات»: applied أو not_eligible بملاحظة إلزامية. */
    public function resolve(User $user, DiscountEntitlement $entitlement, string $status, string $note): DiscountEntitlement
    {
        if ($entitlement->status !== 'pending_proof') {
            throw DomainRuleViolation::make(self::NOT_PENDING, ['entitlement' => __('m05.discounts.why.not_pending')]);
        }

        if (blank($note)) {
            throw DomainRuleViolation::make(self::NOTE_REQUIRED, ['note' => __('m05.discounts.note_required')], 422);
        }

        $entitlement->update([
            'status' => $status,
            'result_code' => $status === 'applied' ? 'manual_proof' : 'manual_rejected',
            'result_note' => $note,
            'decided_at' => now(),
            'decided_by' => $user->id,
        ]);

        $this->audit->log('discount.resolved', 'M05', $entitlement->getMorphClass(), $entitlement->id,
            ['status' => 'pending_proof'], ['status' => $status, 'note' => $note], $user->id, $user->organization_id);

        return $entitlement->fresh();
    }

    /**
     * التحقق من الأهلية من السجل. يعيد [status, code, note].
     *
     * @return array{0: string, 1: string, 2: ?string}
     */
    public function verify(DiscountRule $rule, Application $application): array
    {
        if ($rule->eligibility === 'siblings') {
            $phone = self::familyKey($application);
            $siblings = $phone === null ? 0 : Application::query()
                ->where('organization_id', $application->organization_id)
                ->where('academic_year_id', $application->academic_year_id)
                ->where('status', 'enrolled')
                ->where('id', '!=', $application->id)
                ->get(['id', 'phone'])
                ->filter(fn ($a) => self::familyKey($a) === $phone)
                ->count();

            $needed = max(1, (int) $rule->eligibility_min_children - 1);

            return $siblings >= $needed
                ? ['applied', 'sibling_enrolled', __('m05.discounts.result.sibling_found', ['n' => $siblings])]
                : ['pending_proof', 'sibling_not_found', __('m05.discounts.result.sibling_missing')];
        }

        if ($rule->eligibility === 'early_payment') {
            $submitted = self::submittedAt($application);

            if ($submitted && $rule->eligibility_deadline && $submitted->gt($rule->eligibility_deadline->copy()->endOfDay())) {
                return ['not_eligible', 'after_deadline', __('m05.discounts.result.after_deadline', [
                    'deadline' => self::date($rule->eligibility_deadline),
                    'submitted' => self::date($submitted).' '.$submitted->format('H:i'),
                ])];
            }

            return ['pending_proof', 'payment_unverified', __('m05.discounts.result.payment_unverified')];
        }

        if ($rule->eligibility === 'staff') {
            return ['pending_proof', 'staff_unverified', __('m05.discounts.bracket.staff_proof')];
        }

        return ['pending_proof', 'manual', $rule->eligibility_text ?: __('m05.discounts.bracket.eligibility')];
    }

    /** وقت الإرسال من سجل التدقيق (أول خروج من «مسودة»). */
    public static function submittedAt(Application $application): ?Carbon
    {
        $log = AuditLog::query()
            ->where('organization_id', $application->organization_id)
            ->where('action', 'application.status')
            ->where('entity_type', $application->getMorphClass())
            ->where('entity_id', (string) $application->id)
            ->orderBy('id')
            ->get()
            ->first(fn ($l) => ($l->old_values['old'] ?? null) === 'draft');

        return $log?->created_at;
    }

    /** مفتاح الأسرة: رقم هاتف ولي الأمر في الطلب بعد تطبيعه. */
    public static function familyKey(Application $application): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $application->phone);

        return $digits !== '' ? $digits : null;
    }

    public static function stageOf(Application $application): ?string
    {
        return Capacity::query()
            ->where('organization_id', $application->organization_id)
            ->where('branch_id', $application->branch_id)
            ->where('academic_year_id', $application->academic_year_id)
            ->where('grade', $application->grade)
            ->value('stage');
    }

    private function assertWithinLimit(DiscountRule $rule, Application $application): void
    {
        $used = DiscountEntitlement::where('discount_rule_id', $rule->id)->where('status', '!=', 'not_eligible')->with('application:id,phone');

        $count = match ($rule->usage_limit) {
            'per_year' => (clone $used)->count(),
            'per_family' => (clone $used)->get()->filter(fn ($e) => $e->application && self::familyKey($e->application) === self::familyKey($application))->count(),
            default => null,
        };

        if ($count !== null && $rule->usage_limit_count !== null && $count >= $rule->usage_limit_count) {
            throw DomainRuleViolation::make(self::LIMIT_REACHED, ['discount_rule_id' => __('m05.discounts.limit_reached', ['limit' => self::limitLabel($rule)])]);
        }
    }

    private function normalize(array $data): array
    {
        $out = array_intersect_key($data, array_flip([
            'academic_year_id', 'branch_id', 'stage', 'name', 'kind', 'value', 'eligibility', 'eligibility_text',
            'eligibility_deadline', 'eligibility_min_children', 'usage_limit', 'usage_limit_count',
        ]));

        foreach (['value', 'eligibility_text', 'eligibility_deadline', 'eligibility_min_children', 'usage_limit', 'usage_limit_count', 'branch_id', 'stage'] as $k) {
            if (array_key_exists($k, $out) && ($out[$k] === '' || $out[$k] === null)) {
                $out[$k] = null;
            }
        }

        if (($out['usage_limit'] ?? null) === 'unlimited' || ($out['usage_limit'] ?? null) === 'per_application') {
            $out['usage_limit_count'] = null;
        }

        return $out;
    }

    private function assertDraft(DiscountRule $rule): void
    {
        if ($rule->status !== 'draft') {
            throw DomainRuleViolation::make(self::NOT_DRAFT, ['rule' => __('m05.discounts.why.approved_locked')]);
        }
    }

    private function assertLock(DiscountRule $rule, ?int $lockVersion): void
    {
        if ($lockVersion !== null && $lockVersion !== (int) $rule->fresh()->lock_version) {
            throw DomainRuleViolation::make(self::EDIT_CONFLICT, ['conflict' => __('m05.conflict')]);
        }
    }

    public static function date($date): string
    {
        return \App\Support\M05Date::format($date);
    }
}
