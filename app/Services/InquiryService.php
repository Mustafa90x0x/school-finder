<?php

namespace App\Services;

use App\Exceptions\DomainRuleViolation;
use App\Exceptions\ErrorCode;
use App\Models\Inquiry;
use App\Models\Opportunity;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * C-3 — معالجة الاستفسار (PDF ص 5 و11).
 *
 * «محوران لا محور»:
 *  - حالة المعالجة على الاستفسار (الصف الجذر الوارد): new · in_progress · replied · closed — تُضبط بإجراء.
 *  - حالة التسليم على كل رسالة (inquiries.status): submitted · delivered · read · failed — كما كانت.
 *  - «الانتظار» يُشتق من آخر رسالة في المحادثة ولا يُخزَّن:
 *      آخر رسالة واردة            ⇐ الرد علينا (us)
 *      آخر رسالة صادرة فشل تسليمها ⇐ الرد علينا أيضاً، مع علامة «فشل التسليم» — الفشل ليس رداً
 *      آخر رسالة صادرة لم تفشل      ⇐ بانتظار ولي الأمر (guardian)
 *      الاستفسار مغلق              ⇐ لا انتظار
 *
 * قواعد الإجراءات: الرد يتطلب إسناداً · الإغلاق يتطلب رداً مسجَّلاً لم يفشل تسليمه ·
 * إعادة الفتح على السجل نفسه (لا استفسار مكرر) وتعيده «قيد المعالجة» · كل تغيير في التدقيق.
 */
class InquiryService
{
    public function __construct(private AuditLogService $audit) {}

    public static function processingStatuses(): array
    {
        return array_keys(config('schoolfinder.opportunity.inquiry_processing_statuses', []));
    }

    public static function deliveryStatuses(): array
    {
        return (array) config('schoolfinder.opportunity.inquiry_statuses', []);
    }

    /* ------------------------------------------------------------------ */
    /* الاشتقاق                                                            */
    /* ------------------------------------------------------------------ */

    /**
     * كل رسائل المحادثة بالترتيب الزمني: الجذر ثم أبناؤه.
     *
     * @return Collection<int, Inquiry>
     */
    public static function threadMessages(Inquiry $root): Collection
    {
        $children = $root->relationLoaded('messages') ? $root->messages : $root->messages()->get();

        return collect([$root])->concat($children)
            ->sortBy(fn (Inquiry $m) => [($m->sent_at ?? $m->created_at)?->timestamp ?? 0, $m->id])
            ->values();
    }

    /**
     * حالة الانتظار المشتقة.
     *
     * @return array{waiting: ?string, delivery_failed: bool, last_direction: ?string, last_at: ?\Illuminate\Support\Carbon}
     */
    public static function waiting(Inquiry $root): array
    {
        $last = self::threadMessages($root)->last();
        $failed = $last !== null && $last->direction === 'out' && $last->status === 'failed';

        $waiting = match (true) {
            $root->processing_status === 'closed', $last === null => null,
            $last->direction === 'in', $failed => 'us',
            default => 'guardian',
        };

        return [
            'waiting' => $waiting,
            'delivery_failed' => $failed,
            'last_direction' => $last?->direction,
            'last_at' => $last ? ($last->sent_at ?? $last->created_at) : null,
        ];
    }

    /** رد مسجَّل لم يفشل تسليمه — شرط الإغلاق. */
    public static function hasSuccessfulReply(Inquiry $root): bool
    {
        return self::threadMessages($root)
            ->contains(fn (Inquiry $m) => $m->id !== $root->id && $m->direction === 'out' && $m->status !== 'failed');
    }

    /** آخر رد صادر لم يفشل — «آخر رد منّا». */
    public static function lastReply(Inquiry $root): ?Inquiry
    {
        return self::threadMessages($root)
            ->filter(fn (Inquiry $m) => $m->id !== $root->id && $m->direction === 'out' && $m->status !== 'failed')
            ->last();
    }

    /**
     * الشرط نفسه في SQL للعدّادات والمرشحات. يقرأ آخر رسالة في المحادثة باستعلام مرتبط —
     * لا عمود انتظار مخزَّن.
     */
    public static function whereWaiting(Builder $query, string $who): Builder
    {
        $last = fn (string $column) => "(select m.{$column} from inquiries m where (m.id = inquiries.id or m.parent_id = inquiries.id)"
            .' order by coalesce(m.sent_at, m.created_at) desc, m.id desc limit 1)';

        $query->where('inquiries.processing_status', '!=', 'closed');

        return $who === 'us'
            ? $query->where(fn ($q) => $q->whereRaw($last('direction')." = 'in'")
                ->orWhereRaw($last('status')." = 'failed'"))
            : $query->whereRaw($last('direction')." = 'out'")->whereRaw($last('status')." != 'failed'");
    }

    /** الإجراءات الممكنة الآن — من القواعد نفسها، مع سبب المنع لكل إجراء مستحيل. */
    public static function actionStates(Inquiry $root, ?User $actor = null): array
    {
        $status = $root->processing_status;
        $closed = $status === 'closed';
        $assigned = $root->assigned_to !== null;
        $mine = $actor && (int) $root->assigned_to === (int) $actor->id;

        $deny = fn (?string $reason) => ['allowed' => $reason === null, 'reason' => $reason];

        return [
            'assign_self' => $deny(match (true) {
                $closed => __('m02.inquiry.reasons.closed'),
                $mine => __('m02.inquiry.reasons.already_mine'),
                $assigned => __('m02.inquiry.reasons.assigned_to', ['name' => $root->assignee?->name ?? '—']),
                default => null,
            }),
            'start' => $deny(match (true) {
                $status !== 'new' => __('m02.inquiry.reasons.not_new'),
                default => null,
            }),
            'reply' => $deny(match (true) {
                $closed => __('m02.inquiry.reasons.closed'),
                ! $assigned => __('m02.inquiry.reasons.unassigned'),
                default => null,
            }),
            'close' => $deny(match (true) {
                $closed => __('m02.inquiry.reasons.closed'),
                ! self::hasSuccessfulReply($root) => __('m02.inquiry.reasons.no_reply'),
                default => null,
            }),
            'reopen' => $deny($closed ? null : __('m02.inquiry.reasons.not_closed')),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* الإجراءات                                                           */
    /* ------------------------------------------------------------------ */

    /**
     * رسالة جديدة: بلا parent ووارد ⇐ استفسار جديد (new). مع parent ⇐ رسالة في المحادثة نفسها.
     * المسار القديم (OpportunityService::addInquiry و POST /leads/{id}/inquiries) يمر من هنا.
     */
    public function addMessage(User $user, Opportunity $opportunity, array $data): Inquiry
    {
        $root = null;
        if (! empty($data['parent_id'])) {
            $root = Inquiry::where('organization_id', $opportunity->organization_id)
                ->where('opportunity_id', $opportunity->id)
                ->whereNull('parent_id')
                ->find($data['parent_id']);

            if ($root === null) {
                throw DomainRuleViolation::make(ErrorCode::INVALID_REFERENCE, ['parent_id' => __('validation.exists', ['attribute' => 'parent_id'])], 422);
            }
        }

        $direction = $data['direction'] ?? 'in';
        $isNewThread = $root === null && $direction === 'in';

        $inquiry = Inquiry::create([
            'organization_id' => $opportunity->organization_id,
            'opportunity_id' => $opportunity->id,
            'channel' => $data['channel'],
            'direction' => $direction,
            'status' => $data['status'] ?? 'submitted',
            'content' => $data['content'],
            'sent_by' => $direction === 'out' ? $user->id : null,
            'sent_at' => $data['sent_at'] ?? now(),
            'parent_id' => $root?->id,
            'processing_status' => $isNewThread ? 'new' : null,
            'topic' => $isNewThread ? ($data['topic'] ?? null) : null,
        ]);

        $opportunity->forceFill(['last_activity_at' => now()])->save();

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
                'parent_id' => $inquiry->parent_id,
            ],
            $user->id,
            $user->organization_id,
        );

        // رد صادر ناجح على محادثة يجعلها «تم الرد» — بالقاعدة نفسها التي يتبعها recordReply.
        if ($root && $direction === 'out' && $inquiry->status !== 'failed' && in_array($root->processing_status, ['new', 'in_progress'], true)) {
            $this->setProcessing($user, $root, 'replied', ['replied_at' => now()]);
        }

        return $inquiry;
    }

    public function assign(User $user, Inquiry $root, ?int $assigneeId, bool $onlyIfUnassigned = false): Inquiry
    {
        $this->assertThread($root);

        if ($root->processing_status === 'closed') {
            $this->invalid(__('m02.inquiry.reasons.closed'));
        }

        if ($onlyIfUnassigned && $root->assigned_to !== null && (int) $root->assigned_to !== $assigneeId) {
            throw DomainRuleViolation::make(ErrorCode::ALREADY_ASSIGNED, ['assigned_to' => __('api.errors.already_assigned')]);
        }

        if ($assigneeId !== null && ! User::where('organization_id', $root->organization_id)->where('is_active', true)->whereKey($assigneeId)->exists()) {
            throw DomainRuleViolation::make(ErrorCode::INVALID_REFERENCE, ['assigned_to' => __('validation.exists', ['attribute' => 'assigned_to'])], 422);
        }

        $old = $root->assigned_to;
        $root->forceFill(['assigned_to' => $assigneeId])->save();

        $this->log($user, $root, 'inquiry.assigned', ['assigned_to' => $old], ['assigned_to' => $assigneeId]);

        return $root->fresh();
    }

    public function start(User $user, Inquiry $root): Inquiry
    {
        $this->assertThread($root);

        if ($root->processing_status !== 'new') {
            $this->invalid(__('m02.inquiry.reasons.not_new'));
        }

        return $this->setProcessing($user, $root, 'in_progress', ['processing_started_at' => now()]);
    }

    /**
     * تسجيل رد: رسالة صادرة باسم من كتبها. «تم الرد» فقط إن لم يفشل التسليم —
     * إرسال فاشل لا يحقق الرد، والاستفسار يبقى «قيد المعالجة».
     */
    public function recordReply(User $user, Inquiry $root, array $data): Inquiry
    {
        $this->assertThread($root);

        if ($root->processing_status === 'closed') {
            $this->invalid(__('m02.inquiry.reasons.closed'));
        }

        if ($root->assigned_to === null) {
            throw DomainRuleViolation::make(ErrorCode::INQUIRY_ASSIGNMENT_REQUIRED, ['assigned_to' => __('api.errors.inquiry_assignment_required')]);
        }

        return DB::transaction(function () use ($user, $root, $data) {
            $opportunity = $root->opportunity;

            $reply = $this->addMessage($user, $opportunity, [
                'channel' => $data['channel'] ?? $root->channel,
                'direction' => 'out',
                'status' => $data['status'] ?? 'submitted',
                'content' => $data['content'],
                'parent_id' => $root->id,
            ]);

            $this->log($user, $root, 'inquiry.replied', null, [
                'reply_id' => $reply->id,
                'delivery_status' => $reply->status,
                'counts_as_reply' => $reply->status !== 'failed',
            ]);

            // addMessage نقل الحالة إلى replied إن نجح التسليم؛ وإلا تبقى قيد المعالجة.
            if ($reply->status === 'failed' && $root->fresh()->processing_status === 'new') {
                $this->setProcessing($user, $root->fresh(), 'in_progress', ['processing_started_at' => now()]);
            }

            return $reply;
        });
    }

    public function close(User $user, Inquiry $root): Inquiry
    {
        $this->assertThread($root);

        if ($root->processing_status === 'closed') {
            $this->invalid(__('m02.inquiry.reasons.closed'));
        }

        if (! self::hasSuccessfulReply($root)) {
            throw DomainRuleViolation::make(ErrorCode::INQUIRY_REPLY_REQUIRED, ['processing_status' => __('api.errors.inquiry_reply_required')]);
        }

        return $this->setProcessing($user, $root, 'closed', ['closed_at' => now(), 'closed_by' => $user->id]);
    }

    /** إعادة الفتح على الصف نفسه — لا استفسار مكرر — وتعيده «قيد المعالجة». */
    public function reopen(User $user, Inquiry $root): Inquiry
    {
        $this->assertThread($root);

        if ($root->processing_status !== 'closed') {
            $this->invalid(__('m02.inquiry.reasons.not_closed'));
        }

        return $this->setProcessing($user, $root, 'in_progress', ['closed_at' => null, 'closed_by' => null]);
    }

    /* ------------------------------------------------------------------ */

    private function setProcessing(User $user, Inquiry $root, string $to, array $extra = []): Inquiry
    {
        $from = $root->processing_status;
        $root->forceFill(['processing_status' => $to] + $extra)->save();

        $action = match ($to) {
            'closed' => 'inquiry.closed',
            'in_progress' => $from === 'closed' ? 'inquiry.reopened' : 'inquiry.started',
            default => 'inquiry.processing',
        };

        $this->log($user, $root, $action, ['processing_status' => $from], ['processing_status' => $to]);

        return $root->fresh();
    }

    private function assertThread(Inquiry $root): void
    {
        if (! $root->isThread()) {
            throw DomainRuleViolation::make(ErrorCode::INVALID_INQUIRY_TRANSITION, ['inquiry' => __('m02.inquiry.reasons.not_thread')]);
        }
    }

    private function invalid(string $message): never
    {
        throw DomainRuleViolation::make(ErrorCode::INVALID_INQUIRY_TRANSITION, ['processing_status' => $message]);
    }

    private function log(User $user, Inquiry $root, string $action, ?array $old, ?array $new): void
    {
        $this->audit->log(
            $action,
            'M02',
            $root->getMorphClass(),
            $root->id,
            $old,
            ($new ?? []) + ['opportunity_id' => $root->opportunity_id],
            $user->id,
            $user->organization_id,
        );
    }
}
