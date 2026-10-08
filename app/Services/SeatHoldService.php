<?php

namespace App\Services;

use App\Exceptions\DomainRuleViolation;
use App\Exceptions\ErrorCode;
use App\Models\Application;
use App\Models\Capacity;
use App\Models\SeatHold;
use App\Models\User;
use App\Support\ArabicCount;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * حجوزات المقاعد (لوحة التصميم M05 S02).
 *
 * قواعد:
 * - لا حجز بلا طلب: الحجز يتبع طلباً صدر له قرار «قبول».
 * - المعادلة لا تتغير: SeatService يقرأ applications.seat_hold_until، وهذا الكيان يحفظ رقم الحجز
 *   ودورة حياته. كل إجراء هنا يحدّث الطلب بما يبقي المعادلة صادقة.
 * - تمديد: حجز فعّال فقط، مرة واحدة (config seats.hold_extension.max) بعدد أيام محدد وسبب مكتوب؛
 *   لا يغيّر المتاح.
 * - إتمام التسجيل: عبر SeatService::register (قواعد M04 + رقم تسجيل)؛ المقعد يُستهلك مرة واحدة.
 * - تحرير: حجز فعّال فقط، بسبب مكتوب؛ يعيد المقعد إلى المتاح فوراً ولا يلغي القرار.
 * - انتهاء: يُقرأ من الطلب (seat_hold_until مضى أو hold_expired_at).
 */
class SeatHoldService
{
    public const STATUSES = ['active', 'converted', 'expired', 'released'];

    public const NOT_ACTIVE = 'seat_hold_not_active';

    public const EXTENSION_LIMIT = 'seat_hold_extension_limit';

    public const REASON_REQUIRED = 'seat_hold_reason_required';

    public const HOLD_EXISTS = 'seat_hold_exists';

    public const HOLD_REQUIRES_ACCEPT = 'seat_hold_requires_accept';

    public function __construct(
        private AuditLogService $audit,
        private SeatService $seats,
        private SettingService $settings,
    ) {}

    public static function extensionMax(): int
    {
        return (int) config('schoolfinder.seats.hold_extension.max', 1);
    }

    public static function extensionDays(): int
    {
        return (int) config('schoolfinder.seats.hold_extension.days', 5);
    }

    public function holdDays(\App\Models\Organization $organization): int
    {
        $days = (int) $this->settings->get($organization, 'seat_hold_days');

        return $days > 0 ? $days : (int) config('schoolfinder.admissions.reservation_duration', 30);
    }

    /* ------------------------------------------------------------------ */
    /* مزامنة الكيان مع الطلبات (إسقاط ثابت، idempotent)                      */
    /* ------------------------------------------------------------------ */

    /**
     * ينشئ صف حجز لكل قرار «قبول» لا صف له بعد، ويغلق الحجوزات الفعّالة التي تغيّر طلبها
     * (سُجّل من ملف الطلب، انتهت مدته، حُرِّر أو تغيّر القرار). لا يخترع تاريخاً: البداية = تاريخ القرار.
     *
     * @param  array<int, int>  $branchIds
     */
    public function sync(int $organizationId, array $branchIds): void
    {
        if ($branchIds === []) {
            return;
        }

        $applications = Application::query()
            ->where('organization_id', $organizationId)
            ->whereIn('branch_id', $branchIds)
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('decision_type', 'accept')->whereNotNull('decided_at'))
                ->orWhereIn('id', SeatHold::query()->where('organization_id', $organizationId)->where('status', 'active')->select('application_id')))
            ->get();

        if ($applications->isEmpty()) {
            return;
        }

        $latest = SeatHold::query()
            ->whereIn('application_id', $applications->pluck('id'))
            ->orderBy('id')
            ->get()
            ->groupBy('application_id')
            ->map(fn (Collection $rows) => $rows->last());

        foreach ($applications as $application) {
            $this->syncLatest($application, $latest->get($application->id));
        }
    }

    /**
     * مزامنة طلب واحد وإرجاع آخر حجز له (أو null إن لم يكن له حجز قط).
     * تستعملها شاشات M04 كي تقرأ رقم الحجز وحالته من السجل نفسه الذي تعرضه M05.
     */
    public function syncApplication(Application $application): ?SeatHold
    {
        $latest = SeatHold::query()->where('application_id', $application->id)->orderByDesc('id')->first();

        return $this->syncLatest($application, $latest);
    }

    private function syncLatest(Application $application, ?SeatHold $hold): ?SeatHold
    {
        if ($hold && $hold->status === 'active') {
            $this->reconcile($hold, $application);

            return $hold;
        }

        if ($application->decision_type !== 'accept' || $application->decided_at === null) {
            return $hold;
        }

        if (! $hold || ($hold->starts_at && $hold->starts_at->lt($application->decided_at->copy()->subSecond()))) {
            // قرار قبول بلا حجز (أو قرار أحدث من آخر حجز منتهٍ): يُسقَط من الطلب كما هو.
            if ($application->status !== 'enrolled' && $application->seat_hold_until === null) {
                return $hold; // قبول بلا مدة حجز (حُرِّر أو لم تُضبط) — لا حجز يُخترع.
            }

            return $this->createFromApplication($application);
        }

        // آخر حجز مُغلق والطلب يحمل حجزاً فعّالاً جديداً (حجز مقعد من ملف الطلب بعد تحرير أو انتهاء).
        if (self::columnsActive($application)) {
            return $this->createFromApplication($application, $application->hold_started_at ?? now());
        }

        return $hold;
    }

    /** هل تحمل أعمدة الطلب حجزاً فعّالاً الآن (ما تقرؤه معادلة السعة). */
    private static function columnsActive(Application $application): bool
    {
        return $application->decision_type === 'accept'
            && $application->status === 'decision'
            && $application->seat_hold_until !== null
            && $application->seat_hold_until->isFuture()
            && $application->hold_expired_at === null;
    }

    private function createFromApplication(Application $application, $startsAt = null): SeatHold
    {
        $status = match (true) {
            $application->status === 'enrolled' => 'converted',
            self::columnsActive($application) => 'active',
            default => 'expired',
        };

        $ends = $application->seat_hold_until ?? $application->registered_at ?? $application->decided_at;

        $hold = SeatHold::create([
            'organization_id' => $application->organization_id,
            'branch_id' => $application->branch_id,
            'academic_year_id' => $application->academic_year_id,
            'application_id' => $application->id,
            'grade' => $application->grade,
            'status' => $status,
            'starts_at' => $startsAt ?? $application->decided_at,
            'ends_at' => $ends,
            'original_ends_at' => $ends,
            'converted_at' => $status === 'converted' ? ($application->registered_at ?? $application->updated_at) : null,
            'registration_number' => $status === 'converted' ? $application->registration_number : null,
            'expired_at' => $status === 'expired' ? ($application->hold_expired_at ?? $ends) : null,
            'created_by' => $application->decided_by,
        ]);

        $hold->update(['number' => self::numberFor($hold)]);

        return $hold;
    }

    /** يطابق حجزاً فعّالاً مع حالة طلبه الحالية (بما فيها إجراءات ملف الطلب M04). */
    private function reconcile(SeatHold $hold, Application $application): void
    {
        if ($application->status === 'enrolled') {
            $hold->update([
                'status' => 'converted',
                'converted_at' => $application->registered_at ?? now(),
                'registration_number' => $application->registration_number,
            ]);

            return;
        }

        $released = $application->decision_type !== 'accept'
            || $application->status === 'withdrawn'
            || ($application->hold_released_at !== null && $application->seat_hold_until === null
                && ($hold->starts_at === null || $application->hold_released_at->gte($hold->starts_at->copy()->subSecond())));
        if ($released) {
            $hold->update([
                'status' => 'released',
                'released_at' => $application->hold_released_at ?? now(),
                'release_reason' => $application->hold_release_reason,
            ]);

            return;
        }

        if ($application->seat_hold_until === null || ! $application->seat_hold_until->isFuture() || $application->hold_expired_at !== null) {
            $hold->update(['status' => 'expired', 'expired_at' => $application->hold_expired_at ?? $application->seat_hold_until ?? now()]);

            return;
        }

        // تمديد من ملف الطلب: المدة تتبع الطلب، ويُحتسب التمديد مرة واحدة لكل تمديد موثّق.
        if ($hold->ends_at === null || ! $hold->ends_at->equalTo($application->seat_hold_until)) {
            $changes = ['ends_at' => $application->seat_hold_until];
            if ($application->hold_extended_at && ($hold->extended_at === null || $application->hold_extended_at->gt($hold->extended_at))) {
                $changes += [
                    'extension_count' => $hold->extension_count + 1,
                    'extended_at' => $application->hold_extended_at,
                    'extension_reason' => $application->hold_extension_reason,
                ];
            }
            $hold->update($changes);
        }
    }

    public static function numberFor(SeatHold $hold): string
    {
        return 'S-'.($hold->starts_at?->year ?? now()->year).'-'.str_pad((string) $hold->id, 4, '0', STR_PAD_LEFT);
    }

    /* ------------------------------------------------------------------ */
    /* حالة الإجراءات (مصدر واحد للويب والـ API)                              */
    /* ------------------------------------------------------------------ */

    /**
     * @return array<string, array{allowed: bool, reason: ?string}>
     */
    public static function actionStates(SeatHold $hold): array
    {
        $active = $hold->status === 'active';
        $statusLabel = __('m05.holds.status.'.$hold->status);
        $notActive = __('m05.holds.why.not_active', ['status' => $statusLabel]);

        return [
            'extend' => match (true) {
                ! $active => ['allowed' => false, 'reason' => $notActive],
                $hold->extension_count >= self::extensionMax() => ['allowed' => false, 'reason' => __('m05.holds.why.extended', ['max' => ArabicCount::times(self::extensionMax()), 'days' => ArabicCount::days(self::extensionDays())])],
                default => ['allowed' => true, 'reason' => null],
            },
            'convert' => $active
                ? ['allowed' => true, 'reason' => null]
                : ['allowed' => false, 'reason' => __('m05.holds.why.no_convert', ['status' => $statusLabel])],
            'release' => $active
                ? ['allowed' => true, 'reason' => null]
                : ['allowed' => false, 'reason' => __('m05.holds.why.no_release')],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* الإجراءات                                                           */
    /* ------------------------------------------------------------------ */

    public function extend(User $user, SeatHold $hold, string $reason): SeatHold
    {
        $this->assertActive($hold);

        if (blank($reason)) {
            throw DomainRuleViolation::make(self::REASON_REQUIRED, ['reason' => __('m05.holds.reason_required')], 422);
        }

        if ($hold->extension_count >= self::extensionMax()) {
            throw DomainRuleViolation::make(self::EXTENSION_LIMIT, ['extend' => __('m05.holds.why.extended', ['max' => ArabicCount::times(self::extensionMax()), 'days' => ArabicCount::days(self::extensionDays())])]);
        }

        $old = $hold->ends_at;
        $ends = ($hold->ends_at ?? now())->copy()->addDays(self::extensionDays());

        DB::transaction(function () use ($user, $hold, $reason, $ends) {
            $hold->update([
                'ends_at' => $ends,
                'extension_count' => $hold->extension_count + 1,
                'extended_at' => now(),
                'extended_by' => $user->id,
                'extension_reason' => $reason,
            ]);

            // المعادلة تقرأ الطلب: المقعد كان محجوزاً ويبقى، فالمتاح لا يتغير.
            $hold->application->update(['seat_hold_until' => $ends]);
        });

        $this->audit->log('seat.hold_extended', 'M05', $hold->getMorphClass(), $hold->id,
            ['ends_at' => $old], ['ends_at' => $ends, 'reason' => $reason, 'application_id' => $hold->application_id],
            $user->id, $user->organization_id);

        return $hold->fresh();
    }

    public function release(User $user, SeatHold $hold, string $reason): SeatHold
    {
        $this->assertActive($hold);

        if (blank($reason)) {
            throw DomainRuleViolation::make(self::REASON_REQUIRED, ['reason' => __('m05.holds.reason_required')], 422);
        }

        DB::transaction(function () use ($user, $hold, $reason) {
            $hold->update([
                'status' => 'released',
                'released_at' => now(),
                'released_by' => $user->id,
                'release_reason' => $reason,
            ]);

            // يعيد المقعد فوراً دون إلغاء القرار؛ ولا يُختم «انتهاء» على ما لم ينتهِ.
            $hold->application->update(['seat_hold_until' => null]);
        });

        $this->audit->log('seat.hold_released', 'M05', $hold->getMorphClass(), $hold->id,
            ['status' => 'active'], ['status' => 'released', 'reason' => $reason, 'application_id' => $hold->application_id],
            $user->id, $user->organization_id);

        return $hold->fresh();
    }

    public function convert(User $user, SeatHold $hold, ?string $registrationNumber = null): SeatHold
    {
        $this->assertActive($hold);

        $application = $this->seats->register($user, $hold->application, $registrationNumber);

        $hold->update([
            'status' => 'converted',
            'converted_at' => $application->registered_at ?? now(),
            'registration_number' => $application->registration_number,
        ]);

        return $hold->fresh();
    }

    /**
     * «حجز مقعد»: حجز جديد لطلب مقبول ليس له حجز فعّال ولم يُسجَّل (انتهى حجزه أو حُرِّر).
     * يمرّ بالمعادلة: لا حجز على سطر سعة متاحه صفر.
     */
    public function create(User $user, Application $application): SeatHold
    {
        if ($application->decision_type !== 'accept' || $application->status === 'enrolled') {
            throw DomainRuleViolation::make(self::HOLD_REQUIRES_ACCEPT, ['application_id' => __('m05.holds.requires_accept')]);
        }

        $active = SeatHold::where('application_id', $application->id)->where('status', 'active')->exists()
            || ($application->seat_hold_until?->isFuture() && $application->hold_expired_at === null);

        if ($active) {
            throw DomainRuleViolation::make(self::HOLD_EXISTS, ['application_id' => __('m05.holds.exists')]);
        }

        $capacity = Capacity::query()
            ->where('organization_id', $application->organization_id)
            ->where('branch_id', $application->branch_id)
            ->where('academic_year_id', $application->academic_year_id)
            ->where('grade', $application->grade)
            ->first();

        if ($capacity && SeatService::availableFor($capacity) <= 0) {
            throw DomainRuleViolation::make(ErrorCode::NO_AVAILABLE_SEAT, ['application_id' => __('m05.holds.no_seat')]);
        }

        $ends = now()->addDays($this->holdDays($application->organization));

        $hold = DB::transaction(function () use ($user, $application, $ends) {
            $application->update(['seat_hold_until' => $ends, 'hold_expired_at' => null]);

            $hold = SeatHold::create([
                'organization_id' => $application->organization_id,
                'branch_id' => $application->branch_id,
                'academic_year_id' => $application->academic_year_id,
                'application_id' => $application->id,
                'grade' => $application->grade,
                'status' => 'active',
                'starts_at' => now(),
                'ends_at' => $ends,
                'original_ends_at' => $ends,
                'created_by' => $user->id,
            ]);
            $hold->update(['number' => self::numberFor($hold)]);

            return $hold;
        });

        $this->audit->log('seat.hold_created', 'M05', $hold->getMorphClass(), $hold->id,
            null, ['application_id' => $application->id, 'ends_at' => $ends, 'number' => $hold->number],
            $user->id, $user->organization_id);

        return $hold->fresh();
    }

    /**
     * الطلبات التي يمكن حجز مقعد لها الآن (قبول، غير مسجّل، بلا حجز فعّال).
     *
     * @param  array<int, int>  $branchIds
     */
    public function holdableApplications(int $organizationId, array $branchIds, ?int $yearId = null): Collection
    {
        return Application::query()
            ->where('organization_id', $organizationId)
            ->whereIn('branch_id', $branchIds)
            ->where('decision_type', 'accept')
            ->where('status', '!=', 'enrolled')
            ->when($yearId, fn ($q) => $q->where('academic_year_id', $yearId))
            ->where(fn ($q) => $q->whereNull('seat_hold_until')
                ->orWhere('seat_hold_until', '<=', now())
                ->orWhereNotNull('hold_expired_at'))
            ->orderBy('first_name')
            ->get();
    }

    private function assertActive(SeatHold $hold): void
    {
        if ($hold->status !== 'active') {
            throw DomainRuleViolation::make(self::NOT_ACTIVE, ['hold' => __('m05.holds.why.not_active', ['status' => __('m05.holds.status.'.$hold->status)])]);
        }
    }

    /** «تقارب الانتهاء»: فعّال ينتهي خلال أيام config seats.hold_expiring_days. */
    public static function isExpiring(SeatHold $hold, ?Carbon $now = null): bool
    {
        $now ??= now();

        return $hold->status === 'active'
            && $hold->ends_at !== null
            && $hold->ends_at->lte($now->copy()->addDays((int) config('schoolfinder.seats.hold_expiring_days', 3)));
    }
}
