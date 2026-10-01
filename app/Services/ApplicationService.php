<?php

namespace App\Services;

use App\Exceptions\DomainRuleViolation;
use App\Exceptions\ErrorCode;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Interview;
use App\Models\Opportunity;
use App\Models\User;

/**
 * الطلبات (M04) — التقديم والقبول.
 * قواعد المرجع:
 * - طلب واحد لكل فرصة في العام نفسه (قيّد unique في الجدول).
 * - اختيار العام الدراسي شرط مسبق لأي حفظ: لا يُنشأ رقم طلب ولا يُحفظ حقل قبله.
 * - القرار لا يُشتق من اكتمال المستندات ولا من التقييم (أمانة قبول منفصلة).
 * - القرار ≠ الحجز ≠ التسجيل: القرار مشروع قائم بذاته، والتسجيل ينهي خصم الحجز.
 * - الحالة النهائية (مسجّل/منسحب) لا تعود.
 * - الحقوق المعروفة تُجلب من ملف العميل (فرصة) وتُعرض بمصدرها «من ملف العميل».
 */
class ApplicationService
{
    public function __construct(private AuditLogService $audit) {}

    /** حالات الطلب بالترتيب. */
    public static function statuses(): array
    {
        return config('schoolfinder.application.statuses', []);
    }

    public static function statusOrder(string $key): int
    {
        return self::statuses()[$key]['order'] ?? -1;
    }

    public static function statusIsTerminal(string $key): bool
    {
        return (bool) (self::statuses()[$key]['terminal'] ?? false);
    }

    public static function statusLabel(string $key): string
    {
        return __('messages.applications.statuses.'.$key);
    }

    public static function statusColor(string $key): string
    {
        return self::statuses()[$key]['color'] ?? 'gray';
    }

    public static function validStatuses(): array
    {
        return array_keys(self::statuses());
    }

    /** الحالات النهائية (لا تُحسب في العدادات النشطة). */
    public static function terminalStatuses(): array
    {
        return array_keys(array_filter(self::statuses(), fn ($s) => (bool) ($s['terminal'] ?? false)));
    }

    /** الحالات بترتيب التدفق (للقوائم والشارات). */
    public static function pipelineStatuses(): array
    {
        $statuses = self::statuses();
        uasort($statuses, fn ($a, $b) => $a['order'] <=> $b['order']);

        return collect($statuses)
            ->map(fn ($s, $key) => [
                'key' => $key,
                'label' => self::statusLabel($key),
                'color' => $s['color'],
                'terminal' => (bool) ($s['terminal'] ?? false),
            ])
            ->values()
            ->all();
    }

    public static function decisionLabel(string $key): string
    {
        return __('messages.applications.decisions.'.$key);
    }

    /**
     * هل يمكن الانتقال إلى الحالة المطلوبة؟
     */
    public function canTransition(Application $application, string $to): bool
    {
        $to = strtolower($to);

        if (! in_array($to, self::validStatuses(), true)) {
            return false;
        }

        $from = $application->status;

        // الحالة النهائية لا تعود لأي حالة.
        if (self::statusIsTerminal($from) && $from !== $to) {
            return false;
        }

        // التسجيل لا يكون إلا بعد قرار (يعادل قاعدة M02: تسجيل ← قرار).
        if ($to === 'enrolled' && $from !== 'decision') {
            return false;
        }

        // الرفض/الانسحاب من أي حالة نشطة، ولا يعود منها.
        if ($to === 'withdrawn' && $from === 'enrolled') {
            return false;
        }

        if (self::statusIsTerminal($from)) {
            return $from === $to;
        }

        // الانتقال للأمام فقط مع سماح تجاوز الخطوة (لا يوجد رجوع في مسار الطلب).
        return self::statusOrder($to) >= self::statusOrder($from);
    }

    /**
     * إنشاء مسودة طلب — لا يحق الحفظ قبل اختيار العام الدراسي.
     * الحقوق المعروفة تُجلب من ملف العميل (الفرصة) احتراماً لـ «من ملف العميل».
     */
    public function createDraft(User $user, array $data): Application
    {
        $yearId = $data['academic_year_id'] ?? null;
        $opportunity = Opportunity::findOrFail($data['opportunity_id']);

        if ($yearId === null) {
            throw DomainRuleViolation::make(ErrorCode::CHOOSE_YEAR_FIRST, [
                'academic_year_id' => __('messages.applications.choose_year_first'),
            ], 422);
        }

        $existing = Application::query()
            ->where('organization_id', $user->organization_id)
            ->where('opportunity_id', $opportunity->id)
            ->where('academic_year_id', $yearId)
            ->first();

        if ($existing) {
            throw DomainRuleViolation::make(ErrorCode::ONE_APPLICATION_PER_YEAR, [
                'opportunity_id' => __('messages.applications.one_per_opportunity_per_year'),
            ]);
        }

        $application = Application::create([
            'organization_id' => $user->organization_id,
            'opportunity_id' => $opportunity->id,
            'academic_year_id' => $yearId,
            'branch_id' => $opportunity->branch_id,
            'status' => 'draft',
            'grade' => $opportunity->grade,
            'first_name' => $opportunity->first_name,
            'last_name' => $opportunity->last_name,
            'english_name' => $opportunity->english_name,
            'birth_date' => $opportunity->birth_date,
            'phone' => $opportunity->phone,
            'email' => $opportunity->email,
            'guardian_name' => $opportunity->guardian_name,
            'guardian_relation' => $opportunity->guardian_relation,
            'assigned_to' => $user->id,
            'last_activity_at' => now(),
        ]);

        $this->syncDocuments($application);

        $this->audit->log(
            'application.created',
            'M04',
            $application->getMorphClass(),
            $application->id,
            null,
            [
                'opportunity_id' => $application->opportunity_id,
                'academic_year_id' => $application->academic_year_id,
                'branch_id' => $application->branch_id,
                'status' => $application->status,
            ]
        );

        return $application;
    }

    /**
     * تحديث بيانات الطلب مع تسجيل التغيير.
     */
    public function update(User $user, Application $application, array $data): Application
    {
        $old = $application->only([
            'grade', 'first_name', 'last_name', 'english_name', 'birth_date',
            'phone', 'email', 'guardian_name', 'guardian_relation', 'notes',
        ]);
        $new = $old;

        foreach ($new as $key => $val) {
            if (array_key_exists($key, $data)) {
                $new[$key] = $data[$key];
            }
        }

        $application->update([...$data, 'last_activity_at' => now()]);

        $this->audit->logModelChange($application, 'application.updated', $old, $new);

        return $application->fresh();
    }

    /**
     * تغيير الحالة مع تدقيق إلزامي.
     */
    public function transition(User $user, Application $application, string $to): Application
    {
        $to = strtolower($to);

        if (! $this->canTransition($application, $to)) {
            throw DomainRuleViolation::make(ErrorCode::INVALID_TRANSITION, [
                'status' => __('messages.applications.invalid_transition'),
            ]);
        }

        $old = $application->status;
        $application->update([
            'status' => $to,
            'last_activity_at' => now(),
        ]);

        $this->audit->log(
            'application.status',
            'M04',
            $application->getMorphClass(),
            $application->id,
            ['old' => $old, 'new' => $to],
            null,
            $user->id,
            $user->organization_id,
        );

        // مزامنة حالة فرصة العميل مع تقدم الطلب.
        $this->syncOpportunityStage($application);

        return $application->fresh();
    }

    /**
     * تسجيل قرار القبول/الانتظار/الرفض — من صلاحية قبول مستقلة،
     * لا يُشتق من المستندات ولا من التقييم. القبول يحجز مقعداً مؤقتاً.
     */
    public function recordDecision(User $user, Application $application, array $data): Application
    {
        $decision = $data['decision_type'];

        if (! in_array($decision, config('schoolfinder.application.decision_types', []), true)) {
            throw DomainRuleViolation::make(ErrorCode::INVALID_DECISION, [
                'decision_type' => __('messages.applications.invalid_decision'),
            ], 422);
        }

        // S04 interview_decision_required. كان القرار يُسجَّل على طلب
        // مسودة بلا مقابلة أصلاً.
        //
        // البوابة عند الاعتماد: المؤسسة التي ضغطت الحقل ملزَمة،
        // ومن لم يعتمده لم يتغيّر سلوكه (قاعدة SettingService: قيم
        // S03…S10 أمثلة توضيحية لا تُبنى قبل اعتماد المؤسسة).
        //
        // الاستثناء: reject. الرفض لا يحجز مقعداً ولا يلتزم
        // المؤسسة، فإجباره على مقابلة يجعل «لا نرغب في تقدّمه»
        // مستحيلاً بلا سبب. القبول هو القرار الملتزم.
        if ($decision !== 'reject' && $this->acceptBlockedByMissingInterview($application)) {
            throw DomainRuleViolation::make(ErrorCode::INTERVIEW_REQUIRED, [
                'interview' => __('messages.applications.interview_required'),
            ], 422);
        }

        $fromStatus = $application->status;
        $old = [
            'decision_type' => $application->decision_type,
            'seat_hold_until' => $application->seat_hold_until,
            'status' => $fromStatus,
        ];

        $application->update([
            'decision_type' => $decision,
            'decided_at' => now(),
            'decided_by' => $user->id,
            'status' => 'decision',
            'seat_hold_until' => $decision === 'accept'
                ? now()->addDays($this->seatHoldDays($application))
                : null,
            'last_activity_at' => now(),
        ]);

        $this->audit->log(
            'application.decision',
            'M04',
            $application->getMorphClass(),
            $application->id,
            ['old' => $old, 'decision_type' => $decision, 'status' => $application->status],
            [
                'decision_type' => $decision,
                'decided_by' => $user->id,
                'seat_hold_until' => $application->seat_hold_until,
            ],
            $user->id,
            $user->organization_id,
        );

        $this->syncOpportunityStage($application);

        return $application->fresh();
    }

    /** تبديل حالة مستند في قائمة الطلب. */
    public function setDocumentStatus(User $user, Application $application, ApplicationDocument $document, string $status): ApplicationDocument
    {
        if (! in_array($status, ['missing', 'submitted', 'approved'], true)) {
            throw DomainRuleViolation::make(ErrorCode::INVALID_DOCUMENT_STATUS, [
                'status' => __('messages.applications.invalid_document_status'),
            ], 422);
        }

        $old = $document->status;
        $document->update([
            'status' => $status,
            'submitted_at' => $status === 'missing' ? null : ($document->submitted_at ?? now()),
            'approved_at' => $status === 'approved' ? now() : null,
        ]);

        $this->audit->log(
            'application.document',
            'M04',
            $document->getMorphClass(),
            $document->id,
            ['application_id' => $application->id, 'old' => $old, 'new' => $status],
            null,
            $user->id,
            $user->organization_id,
        );

        return $document->fresh();
    }

    /** جدولة مقابلة للطلب. */
    public function scheduleInterview(User $user, Application $application, array $data): Interview
    {
        $interview = Interview::create([
            'organization_id' => $user->organization_id,
            'application_id' => $application->id,
            'scheduled_at' => $data['scheduled_at'],
            // S05 appointment_duration_min. كان 30 مكتوباً هنا بينما
            // الزيارات تقرأ 45 من config — مدّة واحدة للمقابلة وأخرى
            // للزيارة لنفس المؤسسة. الافتراضي 45 كما في الإعداد.
            'duration_minutes' => $data['duration_minutes']
                ?? app(SettingService::class)->appointmentDuration($user->organization),
            'location' => $data['location'] ?? null,
            'interviewer_id' => $data['interviewer_id'] ?? null,
            'result' => 'pending',
            'notes' => $data['notes'] ?? null,
        ]);

        if ($application->status === 'draft' || $application->status === 'submitted' || $application->status === 'docs_review') {
            $application->update(['status' => 'interview', 'last_activity_at' => now()]);
        } else {
            $application->update(['last_activity_at' => now()]);
        }

        $this->audit->log(
            'interview.scheduled',
            'M04',
            $interview->getMorphClass(),
            $interview->id,
            null,
            [
                'application_id' => $interview->application_id,
                'scheduled_at' => $interview->scheduled_at->toDateTimeString(),
                'interviewer_id' => $interview->interviewer_id,
            ]
        );

        return $interview;
    }

    /**
     * قائمة المستندات بمفهوم «المستند تابع»: تُشتق من سياسة القبول
     * وتُزامَن مع كل حفظ — دون تكرار.
     *
     * السياسة هي إعداد المؤسسة (M11 S04) حين وُجد: هو ما تعرضه
     * الشاشة التي يعدّلها المدير. وأمّا config فهو الافتراض عند غيابه.
     * القسمة إلى required/optional تأتي من الإعداد، والأسماء من config
     * لأن الإعداد يحمل مفاتيح لا أسماءً.
     */
    public function syncDocuments(Application $application): void
    {
        $defaults = config('schoolfinder.application.documents', []);
        $existing = $application->documents()->pluck('key')->all();

        $settings = new SettingService;
        $requiredKeys = $this->documentKeys($settings->get(
            $application->organization,
            'docs_required',
        ), $defaults);

        foreach ($defaults as $doc) {
            if (in_array($doc['key'], $existing, true)) {
                continue;
            }

            ApplicationDocument::create([
                'organization_id' => $application->organization_id,
                'application_id' => $application->id,
                'key' => $doc['key'],
                'name' => $doc['name'],
                // المطلوب من الإعداد إن وُجدت قائمة صالحة، وإلا من
                // config. الافتراضان متطابقان الآن، لكن الفصل يجعل
                // تبديل مصدر واحد لا يغيّر سلوكاً فجأة.
                'required' => $requiredKeys !== []
                    ? in_array($doc['key'], $requiredKeys, true)
                    : (bool) $doc['required'],
                'status' => 'missing',
            ]);
        }
    }

    /**
     * يقرأ إعداد JSON (قائمة أو قيمة واحدة) ويردّه مفاتيح صالحة فقط.
     *
     * الإعداد قد يخزَّن كسلسلة JSON بعد رحلة عبر نموذج الويب، كما قد
     * يحتوي '__none__' من مربّعات النموذج الفارغة — فلا يُبنى به.
     * والقائمة الفارغة أو التي لا يقابلها مفتاح معروف ترجع فارغة،
     * فيسقط الكود إلى required في config.
     *
     * @return array<int, string>
     */
    private function documentKeys(mixed $raw, array $defaults): array
    {
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [$raw];
        }

        $known = array_map(fn (array $doc) => (string) $doc['key'], $defaults);

        return array_values(array_filter(
            (array) $raw,
            fn ($key) => is_string($key)
                && $key !== ''
                && $key !== '__none__'
                && in_array($key, $known, true),
        ));
    }

    /**
     * S04 interview_decision_required: هل تُشترط مقابلة قبل القرار؟
     *
     * «completed» وحدها تُعد مقابلة تحصل فعلاً؛ «pending» جدولة
     * فقط و«no_show» لم تحدث. المؤسسة التي تعطّل هذا تبقى قادرة
     * على القبول المباشر بلا مقابلة.
     */
    private function interviewCompleted(Application $application): bool
    {
        return $application->interviews()
            ->where('result', 'completed')
            ->exists();
    }

    /**
     * هل يمنع S04 interview_decision_required القبول لهذا الطلب الآن؟
     *
     * واحد للخدمة وواحد للواجهة (allowed_decisions) — المرجع واحد
     * عمداً، فلو نسختُ الشرط مرتين لاختلف ما يُعرض عمّا يُنفَّذ.
     */
    public function acceptBlockedByMissingInterview(Application $application): bool
    {
        $settings = app(SettingService::class);

        return $settings->adopted($application->organization, 'interview_decision_required')
            && $settings->get($application->organization, 'interview_decision_required')
            && ! $this->interviewCompleted($application);
    }

    /**
     * مدة حجز المقعد من إعداد المؤسسة (M11 S06) لا من config وحده.
     * كان الكود يقرأ config فقط، فأي قيمة يضبطها المدير في S06
     * كانت بلا أثر على الحجوزات المنشأة فعلياً — إعداد معطّل.
     * يعيد fallback إلى config إذا كانت القيمة صفرية أو سالبة.
     */
    private function seatHoldDays(Application $application): int
    {
        $days = (int) app(SettingService::class)->get(
            $application->organization,
            'seat_hold_days',
        );

        return $days > 0
            ? $days
            : (int) config('schoolfinder.admissions.reservation_duration', 30);
    }

    /**
     * مزامنة دور العميل: طلب ← أمانة قبول ← قرار، مع الحفاظ على قاعدة M02
     * بأن التسجيل لا يكون إلا بعد القرار.
     */
    private function syncOpportunityStage(Application $application): void
    {
        $opportunity = $application->opportunity;
        $target = null;

        if (in_array($application->status, ['submitted', 'docs_review', 'evaluation', 'interview'], true)) {
            $target = 'applied';
        } elseif ($application->status === 'decision') {
            $target = 'decision';
        } elseif ($application->status === 'enrolled') {
            $target = 'enrolled';
        } elseif ($application->status === 'withdrawn' && in_array($opportunity->status, ['applied', 'decision'], true)) {
            $target = 'rejected';
        }

        if ($target === null || $opportunity->status === $target) {
            return;
        }

        // لا نرجع المرحلة، ولا نقفز لتسجيل ما لم يكن القرار قد اتخذ فعلاً.
        if (OpportunityService::stageOrder($target) >= OpportunityService::stageOrder($opportunity->status)) {
            $opportunity->update(['status' => $target, 'last_activity_at' => now()]);
        }
    }
}
