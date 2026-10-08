<?php

namespace App\Services;

use App\Exceptions\DomainRuleViolation;
use App\Exceptions\ErrorCode;
use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\Branch;
use App\Models\Inquiry;
use App\Models\Opportunity;
use App\Models\OpportunityNote;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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
        'preferred_language',
        'interests',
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

    /** علامة سبب الإغلاق للفرص المرحَّلة من الحالة القديمة «rejected» أو المغلقة عبرها. */
    public const LEGACY_CLOSE_REASON = 'legacy:status_rejected';

    public function __construct(private AuditLogService $audit) {}

    /* ------------------------------------------------------------------ */
    /* C-1 — مرحلة CRM ونتيجة الفرصة (محوران مستقلان عن `status` القديم) */
    /* ------------------------------------------------------------------ */

    /** @return array<string, array{color: string, order: int, manual: bool}> */
    public static function crmStages(): array
    {
        return config('schoolfinder.opportunity.crm_stages', []);
    }

    public static function crmStageKeys(): array
    {
        return array_keys(self::crmStages());
    }

    public static function crmStageOrder(string $key): int
    {
        return (int) (self::crmStages()[$key]['order'] ?? -1);
    }

    public static function crmStageLabel(string $key): string
    {
        return __('m02.stages.'.$key);
    }

    public static function crmStageColor(string $key): string
    {
        return self::crmStages()[$key]['color'] ?? 'gray';
    }

    /** المراحل التي يغيّرها الموظف بإجراء «تغيير المرحلة». */
    public static function manualCrmStages(): array
    {
        return array_keys(array_filter(self::crmStages(), fn ($s) => (bool) ($s['manual'] ?? false)));
    }

    /**
     * هل يُسمح بنقل الفرصة يدوياً إلى مرحلة CRM؟
     * قواعد (موثقة في docs/PHASE_2_M02_IMPLEMENTATION.md §1):
     *  - الفرصة المغلقة لا تتغير مرحلتها حتى يُعاد فتحها.
     *  - «جاهز للتقديم» بإجراء markReady بعد التحقق، و«تم التحويل للتقديم» بإنشاء طلب فعليّ — لا يدوياً.
     *  - الانتقال للأمام فقط مع جواز تجاوز مرحلة (كما في المسار القديم)، فلا يُخفى أثر سابق.
     *
     * @return string|null كود الرفض، أو null إن كان مسموحاً.
     */
    public function stageChangeBlocker(Opportunity $opportunity, string $to): ?string
    {
        if ($opportunity->isClosed()) {
            return ErrorCode::OPPORTUNITY_CLOSED;
        }

        if (! in_array($to, self::manualCrmStages(), true)) {
            return ErrorCode::INVALID_STAGE_TRANSITION;
        }

        if (self::crmStageOrder($to) <= self::crmStageOrder((string) $opportunity->crm_stage)) {
            return ErrorCode::INVALID_STAGE_TRANSITION;
        }

        return null;
    }

    /** المراحل اليدوية المتاحة الآن للفرصة (للواجهة والـ API). */
    public function allowedCrmStages(Opportunity $opportunity): array
    {
        return array_values(array_filter(
            self::manualCrmStages(),
            fn (string $to) => $this->stageChangeBlocker($opportunity, $to) === null,
        ));
    }

    public function changeStage(User $user, Opportunity $opportunity, string $to): Opportunity
    {
        $code = $this->stageChangeBlocker($opportunity, $to);

        if ($code !== null) {
            throw DomainRuleViolation::make($code, ['crm_stage' => __('api.errors.'.$code)]);
        }

        return $this->writeStage($user, $opportunity, $to, 'manual');
    }

    /**
     * ما ينقص لوسم الفرصة «جاهزة للتقديم». الجهوزية قرار بشري، لكن «العبور لا يبدأ بناقص» (PDF ص 9):
     * العام الدراسي (شرط أول حفظ للطلب في ApplicationService) والصف (يُجلب منه الطلب).
     *
     * @return array<string, string> حقل ⇐ كود
     */
    public static function readinessGaps(Opportunity $opportunity): array
    {
        $gaps = [];

        if ($opportunity->academic_year_id === null) {
            $gaps['academic_year_id'] = ErrorCode::READY_REQUIRES_ACADEMIC_YEAR;
        }

        if (blank($opportunity->grade)) {
            $gaps['grade'] = ErrorCode::READY_REQUIREMENTS_MISSING;
        }

        return $gaps;
    }

    /** سبب منع «وسم جاهزًا» الآن، أو null. */
    public function readyBlocker(Opportunity $opportunity): ?array
    {
        if ($opportunity->isClosed()) {
            return ['code' => ErrorCode::OPPORTUNITY_CLOSED, 'fields' => []];
        }

        if (self::crmStageOrder((string) $opportunity->crm_stage) >= self::crmStageOrder('ready')) {
            return ['code' => ErrorCode::INVALID_STAGE_TRANSITION, 'fields' => []];
        }

        $gaps = self::readinessGaps($opportunity);

        if ($gaps !== []) {
            $code = in_array(ErrorCode::READY_REQUIRES_ACADEMIC_YEAR, $gaps, true)
                ? ErrorCode::READY_REQUIRES_ACADEMIC_YEAR
                : ErrorCode::READY_REQUIREMENTS_MISSING;

            return ['code' => $code, 'fields' => array_keys($gaps)];
        }

        return null;
    }

    public function markReady(User $user, Opportunity $opportunity): Opportunity
    {
        $blocker = $this->readyBlocker($opportunity);

        if ($blocker !== null) {
            $messages = $blocker['fields'] === []
                ? ['crm_stage' => __('api.errors.'.$blocker['code'])]
                : collect($blocker['fields'])->mapWithKeys(fn ($field) => [$field => __('m02.ready.missing.'.$field)])->all();

            throw DomainRuleViolation::make($blocker['code'], $messages);
        }

        $opportunity->forceFill(['ready_at' => now(), 'ready_by' => $user->id]);

        return $this->writeStage($user, $opportunity, 'ready', 'ready_action');
    }

    /**
     * «تم التحويل للتقديم» حدث لا قرار: يحدث بإنشاء طلب فعليّ (ApplicationService::createDraft)
     * — «عدد ما بدأ تقديمًا يساوي عدد الطلبات بالضبط» (PDF ص 3). لا يغيّر النتيجة.
     */
    public function markConverted(User $user, Opportunity $opportunity, Application $application): void
    {
        if ($opportunity->crm_stage === 'converted') {
            return;
        }

        $this->writeStage($user, $opportunity, 'converted', 'application', ['application_id' => $application->id]);
    }

    /**
     * مزامنة «تم التحويل للتقديم» لكل فرصة لها طلب فعليّ ولم تُعلَّم بعد — شبكة أمان لأي مسار
     * أنشأ طلبًا دون ApplicationService::createDraft (استيراد، بيانات تجريبية، ترحيل).
     * التعريف واحد: crm_stage = converted ⇔ للفرصة طلب؛ فتتطابق شارة الصف وعدّاد الشريحة و«منها بدأت تقديمًا».
     * لا يمسّ النتيجة ولا آخر نشاط؛ ويُكتب أثر التدقيق بتاريخ إنشاء الطلب.
     *
     * @return int عدد الفرص التي زُومنت
     */
    public function syncConvertedFromApplications(User $actor, int $organizationId): int
    {
        $synced = 0;

        Opportunity::query()
            ->where('organization_id', $organizationId)
            ->where('crm_stage', '!=', 'converted')
            ->whereHas('applications')
            ->with(['applications' => fn ($q) => $q->orderBy('created_at')->orderBy('id')])
            ->orderBy('id')
            ->each(function (Opportunity $opportunity) use ($actor, $organizationId, &$synced) {
                $application = $opportunity->applications->first();
                $from = (string) $opportunity->crm_stage;

                $opportunity->forceFill(['crm_stage' => 'converted'])->saveQuietly();

                $this->audit->log(
                    'opportunity.stage_changed',
                    'M02',
                    $opportunity->getMorphClass(),
                    $opportunity->id,
                    ['crm_stage' => $from],
                    ['crm_stage' => 'converted', 'via' => 'application', 'branch_id' => $opportunity->branch_id, 'application_id' => $application->id],
                    $actor->id,
                    $organizationId,
                )->forceFill(['created_at' => $application->created_at ?? now()])->save();

                $synced++;
            });

        return $synced;
    }

    private function writeStage(User $user, Opportunity $opportunity, string $to, string $via, array $meta = []): Opportunity
    {
        $from = (string) $opportunity->crm_stage;

        $opportunity->forceFill([
            'crm_stage' => $to,
            'updated_by' => $user->id,
            'last_activity_at' => now(),
        ])->save();

        // التوافق: `status` القديم يتقدم للأمام فقط حين يقابل المرحلة الجديدة مقابلاً صريحاً
        // (contacted/qualified ⇐ contacted، visit_booked ⇐ visit). ready/converted لا مقابل لهما
        // في المسار القديم، فيبقى `status` كما تكتبه ApplicationService.
        $legacy = ['contacted' => 'contacted', 'qualified' => 'contacted', 'visit_booked' => 'visit'][$to] ?? null;
        if ($legacy !== null && self::stageOrder($legacy) > self::stageOrder((string) $opportunity->status)
            && ! self::stageIsTerminal((string) $opportunity->status)) {
            $opportunity->forceFill(['status' => $legacy])->save();
        }

        $this->audit->log(
            'opportunity.stage_changed',
            'M02',
            $opportunity->getMorphClass(),
            $opportunity->id,
            ['crm_stage' => $from],
            ['crm_stage' => $to, 'via' => $via, 'branch_id' => $opportunity->branch_id] + $meta,
            $user->id,
            $user->organization_id,
        );

        return $opportunity->fresh();
    }

    public function close(User $user, Opportunity $opportunity, ?string $reason, bool $legacy = false): Opportunity
    {
        if ($opportunity->isClosed()) {
            throw DomainRuleViolation::make(ErrorCode::OPPORTUNITY_CLOSED, ['outcome' => __('api.errors.opportunity_closed')]);
        }

        $reason = $legacy ? self::LEGACY_CLOSE_REASON : trim((string) $reason);

        if ($reason === '') {
            throw DomainRuleViolation::make(ErrorCode::CLOSE_REASON_REQUIRED, ['close_reason' => __('api.errors.close_reason_required')], 422);
        }

        $this->assertNoOpenTasks($opportunity, 'outcome');

        DB::transaction(function () use ($user, $opportunity, $reason) {
            $legacyStatus = (string) $opportunity->status;
            // `status` القديم يقابله «rejected» — إلا «enrolled» النهائي الذي لا يُنقض في المسار القديم.
            $setLegacy = $legacyStatus !== 'rejected' && $legacyStatus !== 'enrolled';

            $opportunity->forceFill([
                'outcome' => 'closed',
                'close_reason' => $reason,
                'closed_at' => now(),
                'closed_by' => $user->id,
                'status_before_close' => $setLegacy ? $legacyStatus : $opportunity->status_before_close,
                'status' => $setLegacy ? 'rejected' : $legacyStatus,
                'updated_by' => $user->id,
                'last_activity_at' => now(),
            ])->save();

            $this->audit->log(
                'opportunity.closed',
                'M02',
                $opportunity->getMorphClass(),
                $opportunity->id,
                ['outcome' => 'open', 'status' => $legacyStatus],
                ['outcome' => 'closed', 'close_reason' => $reason, 'status' => $opportunity->status, 'branch_id' => $opportunity->branch_id],
                $user->id,
                $user->organization_id,
            );
        });

        return $opportunity->fresh();
    }

    /** إعادة الفتح على السجل نفسه — لا سجل مكرر، والتاريخ باقٍ في التدقيق. */
    public function reopen(User $user, Opportunity $opportunity): Opportunity
    {
        if (! $opportunity->isClosed()) {
            throw DomainRuleViolation::make(ErrorCode::OPPORTUNITY_NOT_CLOSED, ['outcome' => __('api.errors.opportunity_not_closed')]);
        }

        $old = [
            'outcome' => 'closed',
            'close_reason' => $opportunity->close_reason,
            'closed_at' => $opportunity->closed_at?->toIso8601String(),
            'closed_by' => $opportunity->closed_by,
            'status' => $opportunity->status,
        ];

        $restore = $opportunity->status === 'rejected' && $opportunity->status_before_close
            ? $opportunity->status_before_close
            : $opportunity->status;

        $opportunity->forceFill([
            'outcome' => 'open',
            'close_reason' => null,
            'closed_at' => null,
            'closed_by' => null,
            'status' => $restore,
            'status_before_close' => null,
            'updated_by' => $user->id,
            'last_activity_at' => now(),
        ])->save();

        $this->audit->log(
            'opportunity.reopened',
            'M02',
            $opportunity->getMorphClass(),
            $opportunity->id,
            $old,
            ['outcome' => 'open', 'status' => $restore, 'branch_id' => $opportunity->branch_id],
            $user->id,
            $user->organization_id,
        );

        return $opportunity->fresh();
    }

    /**
     * تغيير المسؤول. المهام المفتوحة تتبع مسؤول فرصتها (PDF ص 6)، فتنتقل معه.
     * إلغاء الإسناد مع وجود مهام مفتوحة ممنوع — لا مهمة بلا مسؤول.
     */
    public function assign(User $user, Opportunity $opportunity, ?int $assigneeId, bool $onlyIfUnassigned = false): Opportunity
    {
        if ($onlyIfUnassigned && $opportunity->assigned_to !== null && (int) $opportunity->assigned_to !== $assigneeId) {
            throw DomainRuleViolation::make(ErrorCode::ALREADY_ASSIGNED, ['assigned_to' => __('api.errors.already_assigned')]);
        }

        if ($assigneeId !== null) {
            $valid = User::where('organization_id', $opportunity->organization_id)
                ->where('is_active', true)->whereKey($assigneeId)->exists();

            if (! $valid) {
                throw DomainRuleViolation::make(ErrorCode::INVALID_REFERENCE, ['assigned_to' => __('validation.exists', ['attribute' => 'assigned_to'])], 422);
            }
        }

        if ((int) $opportunity->assigned_to === (int) $assigneeId && $opportunity->assigned_to !== null) {
            return $opportunity;
        }

        if ($assigneeId === null) {
            $this->assertNoOpenTasks($opportunity, 'assigned_to');
        }

        return DB::transaction(function () use ($user, $opportunity, $assigneeId) {
            $old = $opportunity->assigned_to;

            $opportunity->forceFill(['assigned_to' => $assigneeId, 'updated_by' => $user->id, 'last_activity_at' => now()])->save();

            $this->audit->log(
                'opportunity.assigned',
                'M02',
                $opportunity->getMorphClass(),
                $opportunity->id,
                ['assigned_to' => $old],
                ['assigned_to' => $assigneeId, 'branch_id' => $opportunity->branch_id],
                $user->id,
                $user->organization_id,
            );

            app(TaskService::class)->followOpportunityAssignee($user, $opportunity);

            return $opportunity->fresh();
        });
    }

    private function assertNoOpenTasks(Opportunity $opportunity, string $field): void
    {
        $open = $opportunity->tasks()->whereIn('status', TaskService::activeStatuses())->count();

        if ($open > 0) {
            throw DomainRuleViolation::make(ErrorCode::OPPORTUNITY_HAS_OPEN_TASKS, [
                $field => __('api.errors.opportunity_has_open_tasks'),
            ]);
        }
    }

    /**
     * اكتمال البيانات — مصدر واحد للويب والـ API. تعريف PDF (ص 1): «فرص ببيانات مكتملة … لها طفل وصف».
     *
     * @return array{complete: bool, missing: array<int, string>}
     */
    public static function completeness(Opportunity $opportunity): array
    {
        $missing = [];

        if (blank($opportunity->first_name)) {
            $missing[] = 'child';
        }

        if (blank($opportunity->grade)) {
            $missing[] = 'grade';
        }

        return ['complete' => $missing === [], 'missing' => $missing];
    }

    /**
     * تطابق محتمل (PDF ص 3): «فرصة قائمة لنفس الطفل والصف والفرع». إشارة فقط — لا دمج ولا حذف.
     * المطابقة: المؤسسة نفسها · الفرع · الصف · الاسم الأول للطفل · هاتف ولي الأمر.
     * دفعة واحدة لصفحة كاملة (استعلام واحد)، ونطاق الفروع يُمرَّر من المتحكم.
     *
     * @param  iterable<Opportunity>  $leads
     * @param  array<int, int>  $branchIds
     * @return array<int, Opportunity> معرّف الفرصة ⇐ أقدم فرصة مطابقة أخرى
     */
    public static function potentialDuplicates(iterable $leads, int $organizationId, array $branchIds): array
    {
        $leads = collect($leads)->filter(fn ($l) => filled($l->grade) && filled($l->phone) && filled($l->first_name));

        if ($leads->isEmpty() || $branchIds === []) {
            return [];
        }

        $candidates = Opportunity::query()
            ->where('organization_id', $organizationId)
            ->whereIn('branch_id', $branchIds)
            ->whereIn('phone', $leads->pluck('phone')->unique()->values())
            ->whereIn('grade', $leads->pluck('grade')->unique()->values())
            ->with(['applications:id,opportunity_id,created_at'])
            ->orderBy('id')
            ->get(['id', 'organization_id', 'branch_id', 'grade', 'phone', 'first_name', 'created_at']);

        $key = fn ($o) => $o->branch_id.'|'.$o->grade.'|'.$o->phone.'|'.mb_strtolower(trim((string) $o->first_name));
        $groups = $candidates->groupBy($key);

        $result = [];
        foreach ($leads as $lead) {
            $match = ($groups->get($key($lead)) ?? collect())->first(fn ($o) => $o->id !== $lead->id);
            if ($match) {
                $result[$lead->id] = $match;
            }
        }

        return $result;
    }

    /** ملاحظة داخلية مؤرّخة باسم كاتبها. نص الملاحظة لا يُنسخ إلى سجل التدقيق. */
    public function addNote(User $user, Opportunity $opportunity, string $body): OpportunityNote
    {
        $note = OpportunityNote::create([
            'organization_id' => $opportunity->organization_id,
            'opportunity_id' => $opportunity->id,
            'body' => $body,
            'created_by' => $user->id,
        ]);

        $opportunity->forceFill(['last_activity_at' => now()])->save();

        $this->audit->log(
            'opportunity.note_added',
            'M02',
            $opportunity->getMorphClass(),
            $opportunity->id,
            null,
            ['note_id' => $note->id, 'branch_id' => $opportunity->branch_id],
            $user->id,
            $user->organization_id,
        );

        return $note;
    }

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
    /**
     * الإجراء التالي — مصدر واحد للقائمة والملف والـ API.
     * الترتيب (Phase 2): مغلقة ⇐ لا شيء · مهمة متأخرة · زيارة قادمة · أقرب مهمة نشطة ·
     * الطلب القائم · ناقصة البيانات · جاهز ⇐ بدء طلب · next_follow_up_at القديم (توافق) · أول تواصل.
     */
    public static function nextAction(Opportunity $o): array
    {
        if ($o->isClosed()) {
            return ['label' => '—', 'overdue' => false];
        }

        $tasks = $o->relationLoaded('tasks')
            ? $o->tasks->filter(fn ($t) => TaskService::isActiveStatus($t->status))
            : $o->tasks()->whereIn('status', TaskService::activeStatuses())->get();
        $task = $tasks->sortBy(fn ($t) => $t->due_at?->timestamp ?? PHP_INT_MAX)->first();

        if ($task && $task->due_at?->isPast()) {
            return ['label' => __('m02.next.task_overdue', ['title' => $task->title]), 'overdue' => true];
        }

        $visit = $o->visits
            ->where('status', 'scheduled')
            ->filter(fn ($v) => $v->scheduled_at && $v->scheduled_at->isFuture())
            ->sortBy('scheduled_at')
            ->first();

        if ($visit) {
            $when = $visit->scheduled_at->isToday()
                ? __('messages.leads.next.today')
                : ($visit->scheduled_at->isTomorrow() ? __('messages.leads.next.tomorrow') : $visit->scheduled_at->translatedFormat('j F'));

            return ['label' => __('messages.leads.next.visit', ['when' => $when, 'time' => $visit->scheduled_at->format('H:i')]), 'overdue' => false];
        }

        if ($task) {
            return ['label' => __('m02.next.task', ['title' => $task->title, 'bucket' => __('m02.task.buckets.'.TaskService::bucket($task))]), 'overdue' => false];
        }

        $application = $o->applications->sortByDesc('id')->first();
        if ($application && ! ApplicationService::statusIsTerminal($application->status)) {
            $key = match (true) {
                $application->decision_type === 'accept' => 'complete_registration',
                $application->status === 'draft' => 'complete_draft',
                in_array($application->status, ['submitted', 'docs_review'], true) => 'review_application',
                in_array($application->status, ['evaluation', 'interview'], true) => 'schedule_interview',
                default => 'record_decision',
            };

            return ['label' => __('messages.leads.next.'.$key), 'overdue' => false];
        }

        if (! self::completeness($o)['complete']) {
            return ['label' => __('m02.next.complete_data'), 'overdue' => false];
        }

        if ($o->crm_stage === 'ready' && $o->applications->isEmpty()) {
            return ['label' => __('m02.next.start_application'), 'overdue' => false];
        }

        if ($o->next_follow_up_at) {
            if ($o->next_follow_up_at->isPast() && ! $o->next_follow_up_at->isToday()) {
                $days = (int) $o->next_follow_up_at->copy()->startOfDay()->diffInDays(now()->startOfDay());

                return ['label' => __('messages.leads.next.follow_up_late', ['days' => $days]), 'overdue' => true];
            }

            return ['label' => __('messages.leads.next.follow_up', ['date' => $o->next_follow_up_at->translatedFormat('j F')]), 'overdue' => false];
        }

        return ['label' => __('messages.leads.next.'.($o->crm_stage === 'new' ? 'first_contact' : 'set_follow_up')), 'overdue' => false];
    }

    /**
     * النتيجة (C-1): محور outcome المخزَّن — مفتوحة / مغلقة بسبب مكتوب — مع ملاحظة حالة الطلب.
     * لم تعد تُشتق من status القديم (التسجيل لا يُغلق الفرصة؛ هو «تم التحويل للتقديم» ثم M04).
     */
    public static function outcome(Opportunity $o): array
    {
        $closed = $o->isClosed();
        $note = null;

        if ($closed) {
            $note = $o->close_reason_label;
        } elseif ($o->status === 'enrolled') {
            $note = __('messages.leads.outcome.enrolled');
        } elseif ($o->applications->contains('decision_type', 'accept')) {
            $note = __('messages.leads.outcome.accepted');
        } elseif ($app = $o->applications->sortByDesc('id')->first()) {
            $note = __('m02.outcome.application', ['status' => $app->status_label]);
        }

        return [
            'closed' => $closed,
            'label' => __('messages.leads.outcome.'.($closed ? 'closed' : 'open')),
            'note' => $note,
        ];
    }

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
            // C-2: العام والصف اختياريان عند الإنشاء؛ يُشترطان عند «جاهز للتقديم» وأول حفظ للطلب.
            'academic_year_id' => $data['academic_year_id'] ?? null,
            'grade' => filled($data['grade'] ?? null) ? $data['grade'] : null,
            'status' => 'new',
            'crm_stage' => 'new',
            'outcome' => 'open',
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
                'crm_stage' => $opportunity->crm_stage,
            ]
        );

        return $opportunity;
    }

    /**
     * إنشاء فرصة من نموذج العرض التوضيحي العام (EduHub landing) — بلا مستخدم مسجَّل.
     *
     * الوجهة من config('schoolfinder.public_leads') (SF_PUBLIC_LEAD_*)، وعند تركها
     * فارغة: أول منظمة ← أول فرع لها ← عامها الجاري. الاسم الكامل يُخزَّن في
     * first_name (بلا اسم أسرة: النموذج يسجّل متحدّثًا لا طالبًا)، والميزة وزر الحث
     * يُقيَّدان في الملاحظات لأن جدول الفرص لا يملك عمودًا لهما.
     */
    public function createFromPublicDemo(array $data): Opportunity
    {
        $target = $this->publicLeadTarget();

        $opportunity = Opportunity::create([
            'organization_id' => $target['organization_id'],
            'branch_id' => $target['branch_id'],
            'academic_year_id' => $target['academic_year_id'],
            'status' => 'new',
            'crm_stage' => 'new',
            'outcome' => 'open',
            'first_name' => mb_substr(trim($data['name']), 0, 60),
            'phone' => $data['phone'],
            'email' => $data['email'] ?? null,
            'source' => (string) config('eduhub.lead_source', 'form'),
            'notes' => $this->publicLeadNotes($data),
            'assigned_to' => filled(config('schoolfinder.public_leads.assigned_to'))
                ? (int) config('schoolfinder.public_leads.assigned_to')
                : null,
            'created_by' => null,
            'updated_by' => null,
            'last_activity_at' => now(),
        ]);

        // بلا Auth::user(): جهة الطلب زائر، فيُمرَّر الorganization_id صراحةً
        // حتى يبقى سجل التدقيق مؤطَّرًا بدل أن يُكتب صفراً.
        $this->audit->log(
            'opportunity.created',
            'M02',
            $opportunity->getMorphClass(),
            $opportunity->id,
            null,
            [
                'branch_id' => $opportunity->branch_id,
                'academic_year_id' => $opportunity->academic_year_id,
                'source' => $opportunity->source,
                'origin' => 'eduhub_landing',
            ],
            null,
            $opportunity->organization_id,
        );

        return $opportunity;
    }

    /**
     * وجهة الطلب العام: الإعداد أولًا، ثم أول منظمة/فرع/عام الجاري في القاعدة.
     * غياب المنظمة أو الفرع يعني أن القاعدة غير مهيأة بعد — رفض موثوق لا
     * فرصة في فرع مجهول (branch_id NOT NULL).
     *
     * @return array{organization_id: int, branch_id: int, academic_year_id: int|null}
     */
    private function publicLeadTarget(): array
    {
        $settings = (array) config('schoolfinder.public_leads', []);

        $organizationId = filled($settings['organization_id'] ?? null)
            ? (int) $settings['organization_id']
            : (int) Organization::query()->orderBy('id')->value('id');

        if ($organizationId <= 0) {
            throw DomainRuleViolation::make(ErrorCode::REQUIRED, [
                'organization' => 'لا توجد منظمة استقبال لطلبات الموقع العامة بعد.',
            ]);
        }

        $branchId = filled($settings['branch_id'] ?? null)
            ? (int) $settings['branch_id']
            : (int) Branch::query()->where('organization_id', $organizationId)->orderBy('id')->value('id');

        if ($branchId <= 0) {
            throw DomainRuleViolation::make(ErrorCode::REQUIRED, [
                'branch' => 'لا يوجد فرع استقبال لطلبات الموقع العامة بعد.',
            ]);
        }

        if (filled($settings['academic_year_id'] ?? null)) {
            $yearId = (int) $settings['academic_year_id'];
        } else {
            $yearId = (int) (AcademicYear::query()->where('organization_id', $organizationId)->where('is_current', true)->value('id')
                ?: AcademicYear::query()->where('organization_id', $organizationId)->orderBy('id')->value('id'));
        }

        return [
            'organization_id' => $organizationId,
            'branch_id' => $branchId,
            'academic_year_id' => $yearId > 0 ? $yearId : null,
        ];
    }

    /**
     * نص ملاحظات الطلب العام: وسم المصدر ثم المؤسسة والميزة وزر الحث ثم نص
     * الزائر — كل ما لا عمود له في الجدول يجد مكانه هنا ليصل إلى موظف M02.
     */
    private function publicLeadNotes(array $data): string
    {
        $context = [];
        if (filled($data['institution'] ?? null)) {
            $context[] = 'المؤسسة: '.$data['institution'];
        }
        if (filled($data['source_feature'] ?? null)) {
            $context[] = 'الميزة: '.$data['source_feature'];
        }
        if (filled($data['source_cta'] ?? null)) {
            $context[] = 'الزر: '.$data['source_cta'];
        }

        $label = (string) config('schoolfinder.public_leads.label', 'EduHub landing');
        $lines = [$context === [] ? $label : $label.' — '.implode(' · ', $context)];

        if (filled($data['notes'] ?? null)) {
            $lines[] = $data['notes'];
        }

        return implode("\n", $lines);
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

        // تغيير المسؤول يمر بقاعدته (C-1/C-4: لا إلغاء إسناد مع مهام مفتوحة، والمهام النشطة تتبعه)
        // ويُسجَّل حدثه المستقل opportunity.assigned — مع بقائه في opportunity.updated كما كان (توافق).
        if (array_key_exists('assigned_to', $data) && (int) $data['assigned_to'] !== (int) $opportunity->assigned_to) {
            $opportunity = $this->assign($user, $opportunity, $data['assigned_to'] !== null ? (int) $data['assigned_to'] : null);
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

        // الإغلاق عبر المسار القديم (status = rejected) يمر بقاعدة الإغلاق نفسها: لا مهام مفتوحة.
        if ($to === 'rejected' && ! $opportunity->isClosed()) {
            $this->assertNoOpenTasks($opportunity, 'status');
        }

        $old = $opportunity->status;
        $opportunity->update([
            'status' => $to,
            'updated_by' => $user->id,
            'last_activity_at' => now(),
        ]);

        $this->syncCrmFromLegacy($user, $opportunity->fresh(), $to);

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
     * عميل /api/v1 القديم يغيّر `status` وحده. نترجم ذلك إلى المحور الجديد حين يكون المقابل صريحاً:
     * rejected ⇐ إغلاق بعلامة الترحيل (لا سبب مكتوب في الطلب القديم)، contacted ⇐ contacted،
     * visit ⇐ visit_booked، applied/decision/enrolled ⇐ converted إن وُجد طلب فعليّ. للأمام فقط.
     */
    private function syncCrmFromLegacy(User $user, Opportunity $opportunity, string $legacy): void
    {
        if ($legacy === 'rejected') {
            if (! $opportunity->isClosed()) {
                DB::transaction(function () use ($user, $opportunity) {
                    $opportunity->forceFill([
                        'outcome' => 'closed',
                        'close_reason' => self::LEGACY_CLOSE_REASON,
                        'closed_at' => now(),
                        'closed_by' => $user->id,
                    ])->save();

                    $this->audit->log('opportunity.closed', 'M02', $opportunity->getMorphClass(), $opportunity->id,
                        ['outcome' => 'open'],
                        ['outcome' => 'closed', 'close_reason' => self::LEGACY_CLOSE_REASON, 'via' => 'legacy_status', 'branch_id' => $opportunity->branch_id],
                        $user->id, $user->organization_id);
                });
            }

            return;
        }

        if ($opportunity->isClosed()) {
            return;
        }

        $target = match ($legacy) {
            'contacted' => 'contacted',
            'visit' => 'visit_booked',
            'applied', 'decision', 'enrolled' => $opportunity->applications()->exists() ? 'converted' : null,
            default => null,
        };

        if ($target !== null && self::crmStageOrder($target) > self::crmStageOrder((string) $opportunity->crm_stage)) {
            $this->writeStage($user, $opportunity, $target, 'legacy_status');
        }
    }

    /**
     * إضافة استفسار/رد — المسار القديم (الويب و POST /api/v1/leads/{id}/inquiries) — يُفوَّض إلى InquiryService
     * لتطبيق نموذج المعالجة (C-3) دون تغيير شكل الاستجابة.
     */
    public function addInquiry(User $user, Opportunity $opportunity, array $data): Inquiry
    {
        return app(InquiryService::class)->addMessage($user, $opportunity, $data);
    }
}
