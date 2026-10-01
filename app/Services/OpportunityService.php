<?php

namespace App\Services;

use App\Exceptions\DomainRuleViolation;
use App\Exceptions\ErrorCode;
use App\Models\Inquiry;
use App\Models\Opportunity;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * الفرص (M02) — رحلة العميل.
 * قواعد المرجع:
 * - الفرصة كيان مستقل عن الاستفسارات (عداد منفصل) وعن الطلبات (M04).
 * - مسار التدفق: فرصة ← استفسار/مكالمة ← زيارة (اختيارية) ← طلب ← قرار ← حجز ← تسجيل.
 * - الخط المتقطع في المرجع يعني إمكانية تجاوز خطوة؛ لكن «التسجيل» يتطلب «القرار»،
 *   و«القرار» يتطلب «طلب» (D لا يُشتق من اكتمال المستندات ولا من التقييم).
 * - الحالة النهائية لا تُرجَع (لا نقبل عداً مزدوجاً في مسار التحويل).
 */
class OpportunityService
{
    /**
     * الحقول التي يستحقّ اختلافُها أثراً في سجل التدقيق.
     *
     * مُعلَن هنا مرة واحدة ومقصود أن يطابق عقد `PATCH /leads/{id}` حرفاً بحرف:
     * أي حقل يقبل التحديث ولم يُدرج هنا يُكتب في السجل ويُسجَّل في التدقيق
     * عبارةً تقول «تغيّر شيء» دون أن تقول ما تغيّر — وهذا أسوأ من غياب
     * التدقيق، لأنه يوهم المراجع بأن رقابةً قد جرت.
     *
     * `birth_date` و`next_follow_up_at` كانا ناقصين هنا، وخُفي أثرهما لأن
     * اختباراً واحداً على `first_name` كان يمرّ.
     */
    private const AUDITED_FIELDS = [
        'first_name',
        'last_name',
        'english_name',
        'birth_date',
        'phone',
        'email',
        'guardian_name',
        'guardian_relation',
        'notes',
        'assigned_to',
        'next_follow_up_at',
    ];

    public function __construct(private AuditLogService $audit) {}

    /** مراحل رحلة العميل بالترتيب. */
    public static function stages(): array
    {
        return config('schoolfinder.opportunity.stages', []);
    }

    public static function stageOrder(string $key): int
    {
        return self::stages()[$key]['order'] ?? -1;
    }

    public static function stageIsTerminal(string $key): bool
    {
        return (bool) (self::stages()[$key]['terminal'] ?? false);
    }

    public static function stageLabel(string $key): string
    {
        return __('messages.leads.stages.'.$key);
    }

    public static function stageColor(string $key): string
    {
        return self::stages()[$key]['color'] ?? 'gray';
    }

    public static function validStages(): array
    {
        return array_keys(self::stages());
    }

    /** الحالات النهائية (لا تُحسب في العدادات النشطة). */
    public static function terminalStages(): array
    {
        return array_keys(array_filter(self::stages(), fn ($s) => (bool) ($s['terminal'] ?? false)));
    }

    /** الحالات بترتيب التدفق (للقوائم والشارات). */
    public static function pipelineStatuses(): array
    {
        $statuses = self::stages();
        uasort($statuses, fn ($a, $b) => $a['order'] <=> $b['order']);

        return collect($statuses)
            ->map(fn ($s, $key) => [
                'key' => $key,
                'label' => self::stageLabel($key),
                'color' => $s['color'],
                'terminal' => (bool) ($s['terminal'] ?? false),
            ])
            ->values()
            ->all();
    }

    /** مفاتيح الحالات بترتيب التدفق (للوحة المراحل). */
    public static function stagesOrdered(): Collection
    {
        return collect(array_map(fn ($s) => $s['key'], self::pipelineStatuses()));
    }

    /**
     * هل يمكن الانتقال إلى الحالة المطلوبة؟
     */
    public function canTransition(Opportunity $opportunity, string $to): bool
    {
        $to = strtolower($to);

        if (! in_array($to, self::validStages(), true)) {
            return false;
        }

        $from = $opportunity->status;

        // الحالة النهائية (مسجّل) لا تعود لأي حالة.
        if (self::stageIsTerminal($from) && $from !== 'rejected' && $from !== $to) {
            return false;
        }

        // التسجيل لا يكون إلا بعد القرار، والقرار لا يكون إلا بعد الطلب.
        if ($to === 'enrolled' && $from !== 'decision') {
            return false;
        }

        if ($to === 'decision' && ! in_array($from, ['applied', 'visit', 'contacted', 'new'], true)) {
            return false;
        }

        // المنسحب/المرفوض من أي حالة نشطة، ولا يعود منها.
        if ($to === 'rejected' && $from === 'enrolled') {
            return false;
        }

        if (self::stageIsTerminal($from)) {
            return $from === $to;
        }

        // الانتقال للأمام فقط مع سماح تجاوز الخطوة (الزيارة اختيارية).
        return self::stageOrder($to) >= self::stageOrder($from);
    }

    /**
     * إنشاء فرصة جديدة — الفرصة السجل الجذر: تُنشأ لأول تواصل أو إدخال يدوي.
     */
    public function create(User $user, array $data): Opportunity
    {
        $opportunity = Opportunity::create([
            'organization_id' => $user->organization_id,
            'branch_id' => $data['branch_id'],
            'academic_year_id' => $data['academic_year_id'],
            'grade' => $data['grade'],
            'status' => 'new',
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'] ?? null,
            'english_name' => $data['english_name'] ?? null,
            'birth_date' => $data['birth_date'] ?? null,
            'phone' => $data['phone'],
            'email' => $data['email'] ?? null,
            'guardian_name' => $data['guardian_name'] ?? null,
            'guardian_relation' => $data['guardian_relation'] ?? null,
            'source' => $data['source'] ?? 'other',
            'notes' => $data['notes'] ?? null,
            'assigned_to' => $data['assigned_to'] ?? $user->id,
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'last_activity_at' => now(),
        ]);

        $this->audit->log(
            'opportunity.created',
            'M02',
            $opportunity->getMorphClass(),
            $opportunity->id,
            null,
            [
                'branch_id' => $opportunity->branch_id,
                'academic_year_id' => $opportunity->academic_year_id,
                'grade' => $opportunity->grade,
                'source' => $opportunity->source,
                'status' => $opportunity->status,
            ]
        );

        return $opportunity;
    }

    /**
     * تحديث بيانات الفرصة مع تسجيل التغيير.
     */
    public function update(User $user, Opportunity $opportunity, array $data): Opportunity
    {
        // الحقول المُرسلة في هذا الطلب فقط، لا العقد كله: تعديل حقل واحد
        // يسجّل حقلاً واحداً، لا جداراً من القيم كما هي يلزم القارئ أن
        // يقارنه بنفسه ليعرف ما الذي تحرّك.
        $touched = array_intersect(self::AUDITED_FIELDS, array_keys($data));

        $old = $opportunity->only($touched);
        $new = [];
        foreach ($old as $key => $value) {
            $new[$key] = array_key_exists($key, $data) ? $data[$key] : $value;
        }

        $opportunity->update([...$data, 'updated_by' => $user->id]);

        $this->audit->logModelChange($opportunity, 'opportunity.updated', $old, $new);

        return $opportunity->fresh();
    }

    /**
     * تغيير الحالة (لوحة المراحل) مع تدقيق إلزامي —
     * «لا تتخذ القرارات على عجل» — بدونها لا يُعتمد التغيير.
     */
    public function transition(User $user, Opportunity $opportunity, string $to): Opportunity
    {
        $to = strtolower($to);

        if (! $this->canTransition($opportunity, $to)) {
            throw DomainRuleViolation::make(ErrorCode::INVALID_TRANSITION, [
                'status' => __('لا يمكن الانتقال إلى هذه الحالة من الحالة الحالية.'),
            ]);
        }

        $old = $opportunity->status;
        $opportunity->update([
            'status' => $to,
            'updated_by' => $user->id,
            'last_activity_at' => now(),
        ]);

        $this->audit->log(
            'opportunity.status',
            'M02',
            $opportunity->getMorphClass(),
            $opportunity->id,
            ['old' => $old, 'new' => $to],
            null,
            $user->id,
            $user->organization_id,
        );

        return $opportunity->fresh();
    }

    /**
     * إضافة استفسار/رد — يدفع الاستفسارات خارج الحساب الكلي للفرصة
     * (عداد مستقل، لا يُخلط) ويحدّث آخر نشاط في الفرصة.
     */
    public function addInquiry(User $user, Opportunity $opportunity, array $data): Inquiry
    {
        $inquiry = Inquiry::create([
            'organization_id' => $user->organization_id,
            'opportunity_id' => $opportunity->id,
            'channel' => $data['channel'],
            'direction' => $data['direction'] ?? 'in',
            'status' => $data['status'] ?? 'submitted',
            'content' => $data['content'],
            'sent_by' => $data['direction'] === 'out' ? $user->id : null,
            'sent_at' => $data['sent_at'] ?? now(),
            'parent_id' => $data['parent_id'] ?? null,
        ]);

        $opportunity->update(['last_activity_at' => now()]);

        $this->audit->log(
            'inquiry.created',
            'M02',
            $inquiry->getMorphClass(),
            $inquiry->id,
            null,
            [
                'channel' => $inquiry->channel,
                'direction' => $inquiry->direction,
                'opportunity_id' => $inquiry->opportunity_id,
            ]
        );

        return $inquiry;
    }
}
