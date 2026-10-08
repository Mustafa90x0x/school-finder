<?php

namespace App\Services\M04;

use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Capacity;
use App\Models\Interview;
use App\Models\Organization;
use App\Models\OrganizationSetting;
use App\Models\SeatHold;
use App\Services\SeatHoldService;
use App\Services\SeatService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * الحالات المشتقة لموديول M04 (لوحة التصميم ص 6، 16–23) — مصدر واحد للويب والـ API والطوابير.
 *
 * لا شيء هنا يُخزَّن: كل حالة تُحسب من أعمدة الطلب ومستنداته وسجلّات تقييمه وقراره وحجزه.
 *
 * - المعالجة (stage): مسودة · مرسل · قيد المراجعة المبدئية · يحتاج استكمالًا · جاهز للتقييم ·
 *   قيد التقييم · جاهز للقرار · منسحب.
 * - المستند: حالة رفع (لم يُرفع/مرفوع) وحالة مراجعة (لم تبدأ/قيد المراجعة/معتمد/يحتاج استبدالًا) مستقلتان.
 * - سجلّ التقييم: بانتظار الجدولة · مجدول · جارٍ · مكتمل · يحتاج مراجعة.
 * - الحجز: لا يوجد · فعال · تحول إلى تسجيل · انتهى · ألغي.  التسجيل: لم يبدأ · قيد الاستكمال · مسجل · ملغى.
 */
class AdmissionState
{
    public const STAGES = ['draft', 'submitted', 'initial_review', 'needs_completion', 'ready_for_eval', 'in_eval', 'ready_for_decision', 'withdrawn'];

    public const STAGE_COLORS = [
        'draft' => 'gray', 'submitted' => 'blue', 'initial_review' => 'blue', 'needs_completion' => 'amber',
        'ready_for_eval' => 'teal', 'in_eval' => 'blue', 'ready_for_decision' => 'teal', 'withdrawn' => 'gray',
    ];

    private const REVIEW_STATUSES = ['submitted', 'docs_review'];

    public static function t(string $key, array $replace = []): string
    {
        return __('m04.'.$key, $replace);
    }

    /* ------------------------------------------------------------------ */
    /* المعالجة                                                             */
    /* ------------------------------------------------------------------ */

    /** @return Collection<int, ApplicationDocument> */
    public static function requiredDocs(Application $a): Collection
    {
        return $a->documents->filter(fn ($d) => (bool) $d->required)->values();
    }

    public static function stage(Application $a): string
    {
        if ($a->status === 'draft') {
            return 'draft';
        }
        if ($a->status === 'withdrawn') {
            return 'withdrawn';
        }
        if (in_array($a->status, ['evaluation', 'interview'], true)) {
            return 'in_eval';
        }
        if (in_array($a->status, ['decision', 'enrolled'], true)) {
            return 'ready_for_decision';
        }

        $required = self::requiredDocs($a);
        if ($required->contains(fn ($d) => in_array($d->status, ['missing', 'rejected'], true))) {
            return 'needs_completion';
        }
        if ($required->every(fn ($d) => $d->status === 'approved')) {
            return 'ready_for_eval';
        }

        return $a->status === 'submitted' ? 'submitted' : 'initial_review';
    }

    /** @return array{key: string, label: string, color: string} */
    public static function stageCell(Application $a): array
    {
        $key = self::stage($a);

        return ['key' => $key, 'label' => self::t('stage.'.$key), 'color' => self::STAGE_COLORS[$key]];
    }

    /** نفس تعريف stage() كاستعلام (لشرائح العدّ والترشيح). */
    public static function applyStage(Builder $q, string $stage): Builder
    {
        $gap = fn ($d) => $d->where('required', true)->whereIn('status', ['missing', 'rejected']);
        $notApproved = fn ($d) => $d->where('required', true)->where('status', '!=', 'approved');

        return match ($stage) {
            'draft' => $q->where('status', 'draft'),
            'withdrawn' => $q->where('status', 'withdrawn'),
            'in_eval' => $q->whereIn('status', ['evaluation', 'interview']),
            'ready_for_decision' => $q->whereIn('status', ['decision', 'enrolled']),
            'needs_completion' => $q->whereIn('status', self::REVIEW_STATUSES)->whereHas('documents', $gap),
            'ready_for_eval' => $q->whereIn('status', self::REVIEW_STATUSES)->whereDoesntHave('documents', $notApproved),
            'submitted' => $q->where('status', 'submitted')->whereDoesntHave('documents', $gap)->whereHas('documents', $notApproved),
            'initial_review' => $q->where('status', 'docs_review')->whereDoesntHave('documents', $gap)->whereHas('documents', $notApproved),
            default => $q,
        };
    }

    /* ------------------------------------------------------------------ */
    /* النواقص والخطوة التالية                                               */
    /* ------------------------------------------------------------------ */

    /** المستندات المطلوبة غير المعتمدة. */
    public static function unapprovedRequired(Application $a): Collection
    {
        return self::requiredDocs($a)->filter(fn ($d) => $d->status !== 'approved')->values();
    }

    /** سجلّات التقييم الفعّالة (غير الملغاة). */
    public static function activeAssessments(Application $a): Collection
    {
        return $a->interviews->filter(fn ($i) => $i->result !== 'cancelled')->values();
    }

    /**
     * «النواقص المطلوبة»: المستندات المطلوبة غير المعتمدة، ثم الخطوات التي لم تُسجَّل نتيجتها.
     * المستند الاختياري لا يُحسب نقصًا.
     *
     * @return array{label: string, tone: string, count: int}|null
     */
    public static function gaps(Application $a): ?array
    {
        if ($a->status === 'withdrawn') {
            return null;
        }

        $docs = self::unapprovedRequired($a);
        if ($docs->count() === 1) {
            return ['label' => $docs->first()->name, 'tone' => 'need', 'count' => 1];
        }
        if ($docs->count() > 1) {
            return ['label' => trans_choice('m04.gaps.docs', $docs->count(), ['count' => $docs->count()]), 'tone' => 'need', 'count' => $docs->count()];
        }

        if (in_array($a->status, ['evaluation', 'interview'], true)) {
            $records = self::activeAssessments($a);
            if ($records->contains(fn ($i) => $i->result === 'no_show')) {
                return ['label' => self::t('gaps.reschedule'), 'tone' => 'need', 'count' => 1];
            }
            if ($records->contains(fn ($i) => self::assessmentState($i) !== 'done')) {
                return ['label' => self::t('gaps.result'), 'tone' => 'need', 'count' => 1];
            }
            if (self::awaitingComponents($a) !== []) {
                return ['label' => self::t('gaps.schedule'), 'tone' => 'need', 'count' => 1];
            }
        }

        return ['label' => self::t('gaps.none'), 'tone' => 'muted', 'count' => 0];
    }

    public static function next(Application $a): ?string
    {
        $stage = self::stage($a);
        $records = self::activeAssessments($a);

        return match (true) {
            $stage === 'draft' => self::t('next.draft'),
            $stage === 'withdrawn' => null,
            $stage === 'needs_completion' => self::t('next.request_completion'),
            in_array($stage, ['submitted', 'initial_review'], true) => self::t('next.review_docs'),
            $stage === 'ready_for_eval' => self::t('next.send_to_eval'),
            $stage === 'in_eval' && $records->contains(fn ($i) => $i->result === 'no_show') => self::t('next.reschedule'),
            $stage === 'in_eval' && $records->contains(fn ($i) => self::assessmentState($i) === 'in_progress') => self::t('next.record_result'),
            $stage === 'in_eval' && $records->contains(fn ($i) => self::assessmentState($i) === 'scheduled') => self::t('next.hold_assessment'),
            $stage === 'in_eval' && self::awaitingComponents($a) !== [] => self::t('next.schedule'),
            $stage === 'in_eval' => self::t('next.send_to_decision'),
            $a->status === 'enrolled' => null,
            $a->decision_type === null => self::t('next.issue_decision'),
            self::enrollmentState($a) === 'cancelled' => null,
            $a->decision_type === 'accept' && self::holdState($a) === 'active' => self::t('next.enrollment'),
            $a->decision_type === 'accept' => self::t('next.hold'),
            $a->decision_type === 'waitlist' => self::t('next.seat'),
            default => null,
        };
    }

    /* ------------------------------------------------------------------ */
    /* المستندات                                                            */
    /* ------------------------------------------------------------------ */

    public static function uploadState(ApplicationDocument $d): string
    {
        return $d->status === 'missing' ? 'missing' : 'uploaded';
    }

    public static function reviewState(ApplicationDocument $d): string
    {
        return match ($d->status) {
            'submitted' => 'pending',
            'approved' => 'approved',
            'rejected' => 'rejected',
            default => 'none',
        };
    }

    public const REVIEW_COLORS = ['none' => 'gray', 'pending' => 'blue', 'approved' => 'green', 'rejected' => 'red'];

    /**
     * إجراءات المستند وأسباب منعها (مصفوفة «ما يُسمح به في كل حالة مستند»، ص 20).
     *
     * @return array<string, array{ok: bool, why: string}>
     */
    public static function documentActions(ApplicationDocument $d, bool $canWrite, bool $canPreview): array
    {
        $up = self::uploadState($d) === 'uploaded';
        $review = self::reviewState($d);
        $pending = $review === 'pending';
        $noRecord = self::t('why.no_record_permission');

        $view = match (true) {
            ! $up => self::t('why.doc_not_uploaded_preview'),
            ! $canPreview => self::t('why.no_document_permission'),
            ! $d->hasFile() => self::t('why.doc_no_stored_file'),
            ! $d->isReadable() => self::t('why.doc_not_readable'),
            default => '',
        };
        $approve = match (true) {
            ! $up => self::t('why.doc_not_uploaded'),
            $review === 'approved' => self::t('why.doc_already_approved'),
            $review === 'rejected' => self::t('why.doc_rejected_waiting'),
            // لا يُعتمد مستند لا يستطيع أحد فتحه: يلزم ملف مخزَّن اجتاز الفحص.
            ! $d->hasFile() => self::t('why.doc_no_file_to_approve'),
            ! $d->isReadable() => self::t('why.doc_unreadable_no_approve'),
            ! $canWrite => $noRecord,
            default => '',
        };
        $reject = match (true) {
            ! $up => self::t('why.doc_not_uploaded'),
            ! $pending => self::t('why.doc_no_pending_version'),
            ! $canWrite => $noRecord,
            default => '',
        };
        $ask = match (true) {
            $up && $review !== 'rejected' => self::t('why.doc_nothing_missing'),
            ! $canWrite => $noRecord,
            default => '',
        };

        return [
            'view' => ['ok' => $view === '', 'why' => $view],
            'approve' => ['ok' => $approve === '', 'why' => $approve],
            'reject' => ['ok' => $reject === '', 'why' => $reject],
            'ask' => ['ok' => $ask === '', 'why' => $ask],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* التقييم                                                              */
    /* ------------------------------------------------------------------ */

    public static function componentLabel(string $kind): string
    {
        $key = 'components.'.$kind;
        $label = __('m04.'.$key);

        return $label === 'm04.'.$key ? $kind : $label;
    }

    /**
     * المكوّنات المُفعَّلة للمؤسسة: إعداد `assessment_components` حين تعتمده المؤسسة، وإلا الافتراض.
     *
     * @return array<int, string>
     */
    public static function enabledComponents(?Organization $organization): array
    {
        $catalog = config('m04.assessment.components', []);
        $raw = null;

        if ($organization) {
            $row = OrganizationSetting::where('organization_id', $organization->id)->where('key', 'assessment_components')->first();
            $raw = $row?->value;
            if (is_string($raw)) {
                $decoded = json_decode($raw, true);
                $raw = is_array($decoded) ? $decoded : null;
            }
        }

        $list = is_array($raw) ? $raw : config('m04.assessment.enabled_default', []);

        return array_values(array_filter($list, fn ($k) => is_string($k) && in_array($k, $catalog, true)));
    }

    /** المكوّنات المُفعَّلة التي لا سجلّ فعّالاً لها بعد على طلب قيد التقييم. */
    public static function awaitingComponents(Application $a): array
    {
        if (! in_array($a->status, ['evaluation', 'interview'], true)) {
            return [];
        }

        $have = self::activeAssessments($a)->pluck('kind')->all();

        return array_values(array_diff(self::enabledComponents($a->organization), $have));
    }

    /**
     * بطاقات تبويب التقييم (ص 18): مكوّن مُفعَّل بأحدث سجلّه الفعّال (أو بلا سجل)، ثم أي سجلّ فعّال لمكوّن غير مُفعَّل.
     *
     * @return array<int, array{kind: string, record: ?Interview}>
     */
    public static function assessmentBlocks(Application $a): array
    {
        $records = self::activeAssessments($a)->sortByDesc('id');
        $enabled = self::enabledComponents($a->organization);
        $blocks = [];
        foreach ($enabled as $kind) {
            $blocks[] = ['kind' => $kind, 'record' => $records->firstWhere('kind', $kind)];
        }
        foreach ($records as $r) {
            if (! in_array($r->kind, $enabled, true) && ! collect($blocks)->contains(fn ($b) => $b['record']?->id === $r->id)) {
                $blocks[] = ['kind' => $r->kind, 'record' => $r];
            }
        }

        return $blocks;
    }

    /** «أثر الخطوتين»: عدد الخطوات المعروضة بلا نتيجة مسجَّلة (بلا سجل، أو سجلّها لم يكتمل). */
    public static function stepsWithoutResult(Application $a): int
    {
        return collect(self::assessmentBlocks($a))
            ->filter(fn ($b) => $b['record'] === null || self::assessmentState($b['record']) !== 'done')
            ->count();
    }

    public static function assessmentState(Interview $i): string
    {
        return match (true) {
            $i->result === 'cancelled' => 'cancelled',
            $i->result === 'no_show' => 'needs_review',
            $i->result === 'completed' || $i->outcome_recorded_at !== null => 'done',
            $i->attended_at !== null => 'in_progress',
            default => 'scheduled',
        };
    }

    /** حالة الموعد في بطاقة التقييم (ص 18): تنتظر جدولة · مجدول · تمت · لم يحضر. */
    public static function appointmentState(?Interview $i): string
    {
        if ($i === null) {
            return 'awaiting';
        }

        return match (self::assessmentState($i)) {
            'needs_review' => 'no_show',
            'done', 'in_progress' => 'held',
            'cancelled' => 'cancelled',
            default => 'scheduled',
        };
    }

    public const APPOINTMENT_COLORS = ['awaiting' => 'gray', 'scheduled' => 'blue', 'held' => 'green', 'no_show' => 'red', 'cancelled' => 'gray'];

    /** رمز سجلّ التقييم: E-رقم الطلب-تسلسل السجلّ في الطلب. */
    public static function assessmentCode(Interview $i, ?Collection $siblings = null): string
    {
        $siblings ??= Interview::where('application_id', $i->application_id)->orderBy('id')->pluck('id');
        $seq = $siblings->values()->search($i->id);

        return 'E-'.str_pad((string) $i->application_id, 4, '0', STR_PAD_LEFT).'-'.(($seq === false ? 0 : $seq) + 1);
    }

    /** هل يدخل الطلب مرحلة التقييم الآن (جدولة أو إرسال)؟ null = نعم، وإلا السبب. */
    public static function evaluationBlocker(Application $a): ?string
    {
        $stage = self::stage($a);

        return match ($stage) {
            'ready_for_eval', 'in_eval' => null,
            'withdrawn' => self::t('why.app_withdrawn_no_eval'),
            'ready_for_decision' => self::t('why.app_past_eval'),
            default => self::t('why.app_not_ready_for_eval', ['stage' => self::t('stage.'.$stage)]),
        };
    }

    /**
     * إجراءات سجلّ التقييم (ص 18/21).
     *
     * @return array<string, array{ok: bool, why: string}>
     */
    public static function assessmentActions(?Interview $i, Application $a, bool $canWrite): array
    {
        $noRecord = self::t('why.no_record_permission');
        $state = $i ? self::assessmentState($i) : 'awaiting';
        $closed = in_array($a->status, ['decision', 'enrolled', 'withdrawn'], true);
        $closedWhy = $a->status === 'withdrawn' ? self::t('why.app_withdrawn_no_eval') : self::t('why.app_past_eval');

        $mk = function (string $why) use ($canWrite, $noRecord) {
            if ($why === '' && ! $canWrite) {
                $why = $noRecord;
            }

            return ['ok' => $why === '', 'why' => $why];
        };

        $book = match (true) {
            $state !== 'awaiting' => $state === 'done' ? self::t('why.assess_done') : self::t('why.assess_already_scheduled'),
            default => self::evaluationBlocker($a) ?? '',
        };
        $assign = match (true) {
            $i === null => self::t('why.assess_not_scheduled'),
            $state === 'done' => self::t('why.assess_done_assessor'),
            $i->interviewer_id !== null => self::t('why.assess_assigned_to', ['name' => $i->interviewer?->name ?? '—']),
            $closed => $closedWhy,
            default => '',
        };
        $rebook = match (true) {
            $state === 'done' => self::t('why.assess_done_no_rebook'),
            $state === 'awaiting' => self::t('why.assess_not_scheduled_use_book'),
            $closed => $closedWhy,
            default => '',
        };
        $attend = match (true) {
            $state === 'done' => self::t('why.assess_attendance_done'),
            $state === 'in_progress' => self::t('why.assess_attendance_recorded'),
            $state === 'needs_review' => self::t('why.assess_no_show_rebook'),
            $state === 'awaiting' => self::t('why.assess_not_scheduled'),
            $closed => $closedWhy,
            // الحضور حدثٌ يقع: لا يُسجَّل (حضر/لم يحضر) قبل أن يحين موعده.
            $i->scheduled_at !== null && $i->scheduled_at->isFuture() => self::t('why.assess_not_due_yet'),
            default => '',
        };
        $result = match (true) {
            $state === 'done' => self::t('why.assess_result_recorded'),
            $state === 'scheduled' => self::t('why.assess_not_happened'),
            $state === 'needs_review' => self::t('why.assess_no_show_rebook'),
            $state === 'awaiting' => self::t('why.assess_not_scheduled'),
            default => '',
        };
        $approve = match (true) {
            $state === 'needs_review' => self::t('why.assess_no_show_no_result'),
            $state !== 'done' => self::t('why.assess_no_result_to_approve'),
            $i->outcome_approved_at !== null => self::t('why.assess_result_approved'),
            default => '',
        };

        return [
            'book' => $mk($book),
            'assign' => $mk($assign),
            'rebook' => $mk($rebook),
            'attend' => $mk($attend),
            'result' => $mk($result),
            'approve' => $mk($approve),
            'send' => $mk(self::sendToDecisionBlocker($a, $i)),
        ];
    }

    /** «رفع للقرار»: كل تقييمات الطلب مكتملة والطلب لم يبلغ القرار. */
    public static function sendToDecisionBlocker(Application $a, ?Interview $i = null): string
    {
        if (in_array($a->status, ['decision', 'enrolled'], true)) {
            return self::t('why.app_already_at_decision');
        }
        if ($a->status === 'withdrawn') {
            return self::t('why.app_withdrawn_no_eval');
        }
        if (! in_array($a->status, ['evaluation', 'interview'], true)) {
            return self::t('why.app_not_in_eval');
        }
        if ($i !== null && self::assessmentState($i) !== 'done') {
            return self::t('why.assess_not_complete');
        }

        $pending = self::activeAssessments($a)->filter(fn ($x) => self::assessmentState($x) !== 'done')
            ->map(fn ($x) => self::componentLabel($x->kind))->all();
        $pending = [...$pending, ...array_map(fn ($k) => self::componentLabel($k), self::awaitingComponents($a))];

        if ($pending !== []) {
            return self::t('why.assess_others_pending', ['count' => count($pending), 'names' => implode('، ', $pending)]);
        }

        return '';
    }

    /* ------------------------------------------------------------------ */
    /* القرار                                                               */
    /* ------------------------------------------------------------------ */

    public const DECISION_COLORS = ['accept' => 'green', 'waitlist' => 'amber', 'reject' => 'red'];

    /** @return array{label: string, color: string}|null */
    public static function decisionCell(Application $a): ?array
    {
        if ($a->decision_type === null) {
            return null;
        }

        return ['label' => self::t('decision.'.$a->decision_type), 'color' => self::DECISION_COLORS[$a->decision_type] ?? 'gray'];
    }

    /** اكتمال المتطلبات قبل القرار: المستندات المطلوبة معتمدة وكل سجلّات التقييم لها نتيجة. */
    public static function requirementsGap(Application $a): ?string
    {
        $docs = self::unapprovedRequired($a);
        if ($docs->isNotEmpty()) {
            return $docs->count() === 1 ? $docs->first()->name : trans_choice('m04.gaps.docs', $docs->count(), ['count' => $docs->count()]);
        }
        if (self::activeAssessments($a)->contains(fn ($i) => self::assessmentState($i) !== 'done')) {
            return self::t('gaps.result');
        }

        return null;
    }

    /**
     * إجراءات القرار (ص 19/22).
     *
     * @return array<string, array{ok: bool, why: string}>
     */
    public static function decisionActions(Application $a, bool $canWrite, bool $acceptBlockedByInterview): array
    {
        $issued = $a->decision_type !== null;
        $noRecord = self::t('why.no_record_permission');

        $issueWhy = match (true) {
            $issued => self::t('why.decision_issued'),
            in_array($a->status, ['withdrawn', 'enrolled'], true) => self::t('why.app_terminal', ['status' => self::t('stage.'.self::stage($a))]),
            ($gap = self::requirementsGap($a)) !== null => self::t('why.processing_incomplete', ['gap' => $gap]),
            ! $canWrite => $noRecord,
            default => '',
        };
        $acceptWhy = $issueWhy === '' && $acceptBlockedByInterview ? self::t('why.interview_required') : $issueWhy;
        $editWhy = match (true) {
            ! $issued => self::t('why.no_decision_yet'),
            $a->status === 'withdrawn' => self::t('why.decision_withdrawn_locked'),
            $a->status === 'enrolled' => self::t('why.decision_enrolled_locked'),
            ! $canWrite => $noRecord,
            default => '',
        };

        return [
            'accept' => ['ok' => $acceptWhy === '', 'why' => $acceptWhy],
            'waitlist' => ['ok' => $acceptWhy === '', 'why' => $acceptWhy],
            'reject' => ['ok' => $issueWhy === '', 'why' => $issueWhy],
            'revise' => ['ok' => $editWhy === '', 'why' => $editWhy],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* الحجز والتسجيل                                                       */
    /* ------------------------------------------------------------------ */

    public const HOLD_COLORS = ['none' => 'gray', 'active' => 'teal', 'converted' => 'green', 'expired' => 'gray', 'released' => 'gray'];

    public const ENROLLMENT_COLORS = ['not_started' => 'gray', 'in_progress' => 'blue', 'enrolled' => 'green', 'cancelled' => 'gray'];

    /**
     * سجلّ الحجز الفعلي (M05 SeatHold) — مصدر واحد لرقم الحجز وحالته ومدته في M04 وM05.
     * يُزامَن الطلب مع سجلّاته عند القراءة (إسقاط ثابت idempotent) ثم يُحفظ على الطلب كعلاقة محمّلة «latestSeatHold» (setRelation).
     */
    /** @var \WeakMap<Application, string>|null */
    private static ?\WeakMap $synced = null;

    public static function holdRecord(Application $a): ?SeatHold
    {
        if (! $a->exists) {
            return null;
        }
        self::$synced ??= new \WeakMap;
        $sig = implode('|', [$a->status, $a->decision_type, $a->decided_at, $a->seat_hold_until, $a->hold_expired_at,
            $a->hold_released_at, $a->hold_extended_at, $a->registration_number]);
        if (! $a->relationLoaded('latestSeatHold') || (self::$synced[$a] ?? null) !== $sig) {
            $a->setRelation('latestSeatHold', app(SeatHoldService::class)->syncApplication($a));
            self::$synced[$a] = $sig;
        }

        return $a->latestSeatHold;
    }

    public static function holdState(Application $a): string
    {
        return self::holdRecord($a)?->status ?? 'none';
    }

    /** وقت انتهاء الحجز الظاهر (الفعّال أو المنتهي). */
    public static function holdEnds(Application $a)
    {
        $h = self::holdRecord($a);

        return $h ? ($h->expired_at ?? $h->ends_at) : null;
    }

    /** رقم الحجز كما في سجلّه (S-سنة-معرّف السجل)، لا من رقم الطلب. */
    public static function holdNumber(Application $a): ?string
    {
        return self::holdRecord($a)?->number;
    }

    /** رابط سجل الحجز في شاشة حجوزات المقاعد (M05). */
    public static function holdUrl(Application $a): ?string
    {
        $h = self::holdRecord($a);

        return $h ? route('seats.index', ['tab' => 'reservations', 'year' => $h->academic_year_id]).'#hold-'.$h->id : null;
    }

    public static function enrollmentState(Application $a): string
    {
        $exceptions = $a->relationLoaded('exceptionRecords') ? $a->exceptionRecords : $a->exceptionRecords()->get();

        return match (true) {
            $a->status === 'enrolled' => $exceptions->contains(fn ($e) => $e->kind === 'enrollment_cancelled') ? 'cancelled' : 'enrolled',
            $exceptions->isNotEmpty() && $a->decision_type === 'accept' => 'cancelled',
            $a->status === 'withdrawn' && $a->decision_type === 'accept' => 'cancelled',
            $a->decision_type === 'accept' && self::holdState($a) === 'active' => 'in_progress',
            default => 'not_started',
        };
    }

    /** @return array{label: string, color: string}|null */
    public static function enrollmentCell(Application $a): ?array
    {
        $key = self::enrollmentState($a);
        if ($key === 'not_started') {
            return null;
        }

        return ['label' => self::t('enrollment.'.$key), 'color' => self::ENROLLMENT_COLORS[$key]];
    }

    /** مقاعد يخصمها هذا الطلب الآن: لا يتجاوز واحدًا (الحجز يتحول إلى تسجيل ولا يُخصمان معًا). */
    public static function seatsConsumed(Application $a): int
    {
        return ($a->status === 'enrolled' || self::holdState($a) === 'active') ? 1 : 0;
    }

    /**
     * إجراءات الحجز والتسجيل (ص 19/23).
     *
     * @return array<string, array{ok: bool, why: string}>
     */
    public static function enrollmentActions(Application $a, bool $canWrite): array
    {
        $hold = self::holdState($a);
        $enr = self::enrollmentState($a);
        $acc = $a->decision_type === 'accept';
        $noRecord = self::t('why.no_record_permission');
        $mk = function (string $why) use ($canWrite, $noRecord) {
            if ($why === '' && ! $canWrite) {
                $why = $noRecord;
            }

            return ['ok' => $why === '', 'why' => $why];
        };

        $holdWhy = match (true) {
            ! $acc => self::t('why.no_accept'),
            $hold === 'active' => self::t('why.hold_exists'),
            $hold === 'converted' => self::t('why.hold_converted'),
            $enr === 'cancelled' => self::t('why.enrollment_cancelled'),
            default => '',
        };
        $activeWhy = $hold === 'active' ? '' : self::t('why.no_active_hold');
        $enrollWhy = match (true) {
            $a->status === 'enrolled' => self::t('why.already_enrolled'),
            $hold !== 'active' => self::t('why.no_active_hold_seat'),
            default => '',
        };
        $excWhy = match (true) {
            $enr === 'cancelled' => self::t('why.exception_recorded'),
            $a->status === 'withdrawn' => self::t('why.app_withdrawn'),
            $a->status === 'draft' => self::t('why.app_draft'),
            default => '',
        };

        return [
            'hold' => $mk($holdWhy),
            'extend' => $mk($activeWhy),
            'release' => $mk($activeWhy),
            'enroll' => $mk($enrollWhy),
            'exception' => $mk($excWhy),
        ];
    }

    /** أنواع الاستثناء المتاحة لحالة الطلب الآن. */
    public static function exceptionKinds(Application $a): array
    {
        if ($a->status === 'enrolled') {
            return ['enrollment_cancelled'];
        }

        return $a->decision_type === 'accept' ? ['offer_expired', 'hold_expired', 'withdrawal'] : ['withdrawal'];
    }

    /** خلاصة سطر السعة لفرع/صف/عام الطلب. */
    public static function capacityFor(Application $a): ?Capacity
    {
        return Capacity::query()
            ->where('organization_id', $a->organization_id)
            ->where('branch_id', $a->branch_id)
            ->where('academic_year_id', $a->academic_year_id)
            ->where('grade', $a->grade)
            ->first();
    }

    public static function availableSeats(Application $a): ?int
    {
        $capacity = self::capacityFor($a);

        return $capacity ? SeatService::availableFor($capacity) : null;
    }

    /* ------------------------------------------------------------------ */
    /* أدوات العرض                                                          */
    /* ------------------------------------------------------------------ */

    /** إخفاء وسط رقم الهاتف (ص 16): «0 10•• ••• 3492». */
    public static function maskPhone(?string $phone): ?string
    {
        if ($phone === null || $phone === '') {
            return null;
        }
        $digits = preg_replace('/\s+/', '', $phone);
        $len = mb_strlen($digits);
        if ($len <= 6) {
            return $digits;
        }

        return mb_substr($digits, 0, 3).str_repeat('•', $len - 7).mb_substr($digits, -4);
    }

    /** ملخص الإجراءات الممنوعة: «اسم: السبب · …». */
    public static function blockedLine(array $actions, array $names): string
    {
        $parts = [];
        foreach ($actions as $key => $a) {
            if (! $a['ok'] && isset($names[$key])) {
                $parts[] = $names[$key].': '.$a['why'];
            }
        }

        return implode(' · ', $parts);
    }
}
