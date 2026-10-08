<?php

namespace App\Services;

use App\Exceptions\DomainRuleViolation;
use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\Capacity;
use App\Models\FeeSchedule;
use App\Models\FeeScheduleAmount;
use App\Models\FeeScheduleItem;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * دليل الرسوم بإصدارات (لوحة التصميم M05 S03).
 *
 * قواعد:
 * - الإصدار مسودة ← معتمد ← (متاح للنشر). المعتمد لا يُعدَّل في مكانه: «نسخ إلى مسودة» ثم اعتماد.
 * - مسودة واحدة مفتوحة لكل عام.
 * - الاعتماد يتطلب بنداً واحداً على الأقل، ومبلغاً لكل بند ثابت، و«لا صفّ بلا بند»: لكل بند يختلف
 *   حسب الصف مبلغٌ لكل (فرع، صف) له سطر سعة في ذلك العام.
 * - اعتماد إصدار جديد يجعل المعتمد السابق للعام نفسه «إصداراً سابقاً» ويُسقط نشره.
 * - النشر للمعتمد فقط، وإصدار منشور واحد لكل عام.
 * - الطلب يحفظ الإصدار المعتمد الساري لعامه عند الإرسال (stampApplication) ولا يتغيّر بعدها.
 * - الاعتماد والنشر بالصلاحية المالية (m05.finance.manage)؛ التحرير على المسودة بـ m05.record.
 * - تعارض التحرير: كل نموذج يحمل lock_version؛ اختلافه يرفض الكتابة ولا يكتب فوق الآخر.
 */
class FeeScheduleService
{
    public const NOT_DRAFT = 'fee_schedule_not_draft';

    public const NOT_APPROVED = 'fee_schedule_not_approved';

    public const DRAFT_EXISTS = 'fee_schedule_draft_exists';

    public const INCOMPLETE = 'fee_schedule_incomplete';

    public const ALREADY_PUBLISHED = 'fee_schedule_already_published';

    public const EDIT_CONFLICT = 'edit_conflict';

    public function __construct(private AuditLogService $audit) {}

    /* ------------------------------------------------------------------ */
    /* قراءة                                                               */
    /* ------------------------------------------------------------------ */

    /** الإصدار المعتمد الحالي للعام (غير السابق). */
    public static function currentApproved(int $organizationId, int $yearId): ?FeeSchedule
    {
        return FeeSchedule::query()
            ->where('organization_id', $organizationId)
            ->where('academic_year_id', $yearId)
            ->where('status', 'approved')
            ->orderByDesc('version')
            ->first();
    }

    public static function label(FeeSchedule $schedule): string
    {
        $year = $schedule->academicYear?->name ?? '';

        return $schedule->status === 'draft'
            ? __('m05.fees.label_draft', ['year' => $year])
            : __('m05.fees.label', ['year' => $year, 'version' => $schedule->version]);
    }

    /**
     * جدول المبالغ لكل فرع وصف لبند يختلف حسب الصف.
     * الصفوف من أسطر السعة للعام (المرحلة ثم الصف) + أي صف له مبلغ بلا سطر سعة.
     * الخلية: amount | 'missing' (الفرع يقدّم الصف ولا مبلغ) | 'na' (الصف غير متاح في الفرع).
     *
     * @param  Collection<int, \App\Models\Branch>  $branches
     * @return array<int, array{grade: string, stage: ?string, cells: array<int, float|string>}>
     */
    public static function gradeMatrix(FeeScheduleItem $item, Collection $branches): array
    {
        $schedule = $item->schedule;
        $capacities = Capacity::query()
            ->where('organization_id', $schedule->organization_id)
            ->where('academic_year_id', $schedule->academic_year_id)
            ->whereIn('branch_id', $branches->pluck('id'))
            ->get();

        $amounts = $item->amounts->whereIn('branch_id', $branches->pluck('id')->all());
        $stageOrder = array_flip(config('schoolfinder.seats.stages', []));

        $grades = $capacities->map(fn ($c) => ['grade' => $c->grade, 'stage' => $c->stage])
            ->concat($amounts->map(fn ($a) => ['grade' => $a->grade, 'stage' => null]))
            ->groupBy('grade')
            ->map(fn ($rows, $grade) => ['grade' => (string) $grade, 'stage' => $rows->pluck('stage')->filter()->first()])
            ->sortBy(fn ($row) => [($row['stage'] !== null ? ($stageOrder[$row['stage']] ?? 90) : 99), $row['grade']])
            ->values();

        return $grades->map(function ($row) use ($branches, $capacities, $amounts) {
            $cells = [];

            foreach ($branches as $branch) {
                $amount = $amounts->first(fn ($a) => (int) $a->branch_id === (int) $branch->id && $a->grade === $row['grade']);
                $offered = $capacities->contains(fn ($c) => (int) $c->branch_id === (int) $branch->id && $c->grade === $row['grade']);

                $cells[$branch->id] = $amount ? (float) $amount->amount : ($offered ? 'missing' : 'na');
            }

            return $row + ['cells' => $cells];
        })->all();
    }

    /**
     * ما يمنع اعتماد المسودة (رسائل مقروءة)، فارغ = جاهز.
     *
     * @return array<int, string>
     */
    public static function approvalGaps(FeeSchedule $schedule): array
    {
        $schedule->loadMissing('items.amounts');
        $gaps = [];

        if ($schedule->items->isEmpty()) {
            $gaps[] = __('m05.fees.gap_no_items');
        }

        $branches = \App\Models\Branch::where('organization_id', $schedule->organization_id)->orderBy('sort')->get();

        foreach ($schedule->items as $item) {
            if (! $item->variesByGrade() && $item->amount === null) {
                $gaps[] = __('m05.fees.gap_amount', ['item' => $item->name]);
            }

            if ($item->variesByGrade()) {
                $missing = collect(self::gradeMatrix($item, $branches))
                    ->sum(fn ($row) => collect($row['cells'])->filter(fn ($c) => $c === 'missing')->count());

                if ($missing > 0) {
                    $gaps[] = __('m05.fees.gap_grades', ['item' => $item->name, 'count' => $missing]);
                }
            }
        }

        return $gaps;
    }

    /* ------------------------------------------------------------------ */
    /* الإصدارات                                                           */
    /* ------------------------------------------------------------------ */

    public function createDraft(User $user, AcademicYear $year, ?FeeSchedule $copyFrom = null): FeeSchedule
    {
        $orgId = $user->organization_id;

        if (FeeSchedule::where('organization_id', $orgId)->where('academic_year_id', $year->id)->where('status', 'draft')->exists()) {
            throw DomainRuleViolation::make(self::DRAFT_EXISTS, ['schedule' => __('m05.fees.draft_exists', ['year' => $year->name])]);
        }

        $version = (int) FeeSchedule::where('organization_id', $orgId)->where('academic_year_id', $year->id)->max('version') + 1;

        $draft = DB::transaction(function () use ($user, $year, $copyFrom, $version, $orgId) {
            $draft = FeeSchedule::create([
                'organization_id' => $orgId,
                'academic_year_id' => $year->id,
                'version' => $version,
                'status' => 'draft',
                'effective_from' => $copyFrom?->effective_from,
                'copied_from_id' => $copyFrom?->id,
                'created_by' => $user->id,
            ]);

            if ($copyFrom) {
                foreach ($copyFrom->items()->with('amounts')->get() as $item) {
                    $copy = $draft->items()->create($item->only([
                        'organization_id', 'name', 'amount', 'periodicity', 'mandatory',
                        'effective_from', 'scope', 'scope_note', 'collect_online', 'sort',
                    ]));

                    foreach ($item->amounts as $amount) {
                        $copy->amounts()->create($amount->only(['branch_id', 'grade', 'amount']));
                    }
                }
            }

            return $draft;
        });

        $this->audit->log('fee_schedule.draft_created', 'M05', $draft->getMorphClass(), $draft->id,
            null, ['academic_year_id' => $year->id, 'version' => $version, 'copied_from_id' => $copyFrom?->id],
            $user->id, $orgId);

        return $draft->fresh();
    }

    public function approve(User $user, FeeSchedule $schedule, ?int $lockVersion = null): FeeSchedule
    {
        $this->assertDraft($schedule);
        $this->assertLock($schedule, $lockVersion);

        $gaps = self::approvalGaps($schedule);

        if ($gaps !== []) {
            throw DomainRuleViolation::make(self::INCOMPLETE, ['schedule' => implode(' · ', $gaps)]);
        }

        $previous = self::currentApproved($schedule->organization_id, $schedule->academic_year_id);

        DB::transaction(function () use ($user, $schedule, $previous) {
            if ($previous) {
                $previous->update(['status' => 'superseded', 'published_at' => null]);
            }

            $schedule->update([
                'status' => 'approved',
                'approved_at' => now(),
                'approved_by' => $user->id,
                'effective_from' => $schedule->effective_from ?? now()->toDateString(),
                'lock_version' => $schedule->lock_version + 1,
            ]);
        });

        $this->audit->log('fee_schedule.approved', 'M05', $schedule->getMorphClass(), $schedule->id,
            ['status' => 'draft'], ['status' => 'approved', 'version' => $schedule->version, 'superseded_id' => $previous?->id],
            $user->id, $user->organization_id);

        return $schedule->fresh();
    }

    public function publish(User $user, FeeSchedule $schedule): FeeSchedule
    {
        if ($schedule->status !== 'approved') {
            throw DomainRuleViolation::make(self::NOT_APPROVED, ['schedule' => __('m05.fees.why.publish_needs_approved')]);
        }

        if ($schedule->published_at !== null) {
            throw DomainRuleViolation::make(self::ALREADY_PUBLISHED, ['schedule' => __('m05.fees.why.already_published')]);
        }

        DB::transaction(function () use ($user, $schedule) {
            FeeSchedule::where('organization_id', $schedule->organization_id)
                ->where('academic_year_id', $schedule->academic_year_id)
                ->where('id', '!=', $schedule->id)
                ->whereNotNull('published_at')
                ->update(['published_at' => null]);

            $schedule->update(['published_at' => now(), 'published_by' => $user->id]);
        });

        $this->audit->log('fee_schedule.published', 'M05', $schedule->getMorphClass(), $schedule->id,
            null, ['published_at' => $schedule->published_at, 'version' => $schedule->version],
            $user->id, $user->organization_id);

        return $schedule->fresh();
    }

    /* ------------------------------------------------------------------ */
    /* البنود (المسودة فقط)                                                 */
    /* ------------------------------------------------------------------ */

    public function saveItem(User $user, FeeSchedule $schedule, array $data, ?FeeScheduleItem $item = null, ?int $lockVersion = null): FeeScheduleItem
    {
        $this->assertDraft($schedule);
        $this->assertLock($schedule, $lockVersion);

        if (($data['scope'] ?? null) === 'per_branch_grade') {
            $data['amount'] = null;
        }

        $old = $item?->only(['name', 'amount', 'periodicity', 'mandatory', 'scope']);

        $item = DB::transaction(function () use ($schedule, $data, $item) {
            if ($item) {
                $item->update($data);
            } else {
                $item = $schedule->items()->create($data + [
                    'organization_id' => $schedule->organization_id,
                    'sort' => (int) $schedule->items()->max('sort') + 1,
                ]);
            }

            if (! $item->variesByGrade()) {
                $item->amounts()->delete();
            }

            $schedule->increment('lock_version');

            return $item;
        });

        $this->audit->log($old ? 'fee_item.updated' : 'fee_item.created', 'M05', $item->getMorphClass(), $item->id,
            $old, $item->only(['name', 'amount', 'periodicity', 'mandatory', 'scope']) + ['fee_schedule_id' => $schedule->id],
            $user->id, $user->organization_id);

        return $item->fresh();
    }

    public function deleteItem(User $user, FeeSchedule $schedule, FeeScheduleItem $item, ?int $lockVersion = null): void
    {
        $this->assertDraft($schedule);
        $this->assertLock($schedule, $lockVersion);

        $snapshot = $item->only(['name', 'amount', 'scope']);
        $id = $item->id;
        $item->delete();
        $schedule->increment('lock_version');

        $this->audit->log('fee_item.deleted', 'M05', (new FeeScheduleItem)->getMorphClass(), $id,
            $snapshot, ['fee_schedule_id' => $schedule->id], $user->id, $user->organization_id);
    }

    /**
     * مبالغ بند يختلف حسب الصف: [branch_id => [grade => amount|null]] (null/فارغ يحذف الخلية).
     *
     * @param  array<int|string, array<string, mixed>>  $amounts
     * @param  array<int, int>  $branchIds  فروع نطاق المستخدم المسموح الكتابة لها
     */
    public function saveGradeAmounts(User $user, FeeSchedule $schedule, FeeScheduleItem $item, array $amounts, array $branchIds, ?int $lockVersion = null): int
    {
        $this->assertDraft($schedule);
        $this->assertLock($schedule, $lockVersion);

        if (! $item->variesByGrade()) {
            throw DomainRuleViolation::make(self::INCOMPLETE, ['amounts' => __('m05.fees.not_per_grade')], 422);
        }

        $written = 0;

        DB::transaction(function () use ($item, $amounts, $branchIds, &$written, $schedule) {
            foreach ($amounts as $branchId => $grades) {
                if (! in_array((int) $branchId, $branchIds, true)) {
                    continue;
                }

                foreach ((array) $grades as $grade => $amount) {
                    $grade = (string) $grade;

                    if ($amount === null || $amount === '') {
                        FeeScheduleAmount::where('fee_schedule_item_id', $item->id)->where('branch_id', $branchId)->where('grade', $grade)->delete();

                        continue;
                    }

                    FeeScheduleAmount::updateOrCreate(
                        ['fee_schedule_item_id' => $item->id, 'branch_id' => (int) $branchId, 'grade' => $grade],
                        ['amount' => (float) $amount],
                    );
                    $written++;
                }
            }

            $schedule->increment('lock_version');
        });

        $this->audit->log('fee_item.amounts_saved', 'M05', $item->getMorphClass(), $item->id,
            null, ['fee_schedule_id' => $schedule->id, 'cells' => $written], $user->id, $user->organization_id);

        return $written;
    }

    /* ------------------------------------------------------------------ */
    /* ربط الطلب بالإصدار                                                   */
    /* ------------------------------------------------------------------ */

    /** يُستدعى عند إرسال الطلب: يحفظ الإصدار المعتمد الساري لعامه (مرة واحدة). */
    public static function stampApplication(Application $application): void
    {
        if ($application->fee_schedule_id !== null || ! $application->academic_year_id) {
            return;
        }

        $current = self::currentApproved((int) $application->organization_id, (int) $application->academic_year_id);

        if ($current) {
            $application->forceFill(['fee_schedule_id' => $current->id]);
        }
    }

    /* ------------------------------------------------------------------ */

    private function assertDraft(FeeSchedule $schedule): void
    {
        if ($schedule->status !== 'draft') {
            throw DomainRuleViolation::make(self::NOT_DRAFT, ['schedule' => __('m05.fees.why.approved_locked')]);
        }
    }

    private function assertLock(FeeSchedule $schedule, ?int $lockVersion): void
    {
        if ($lockVersion !== null && $lockVersion !== (int) $schedule->fresh()->lock_version) {
            throw DomainRuleViolation::make(self::EDIT_CONFLICT, ['conflict' => __('m05.conflict')]);
        }
    }
}
