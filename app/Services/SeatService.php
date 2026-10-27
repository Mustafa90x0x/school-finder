<?php

namespace App\Services;

use App\Exceptions\DomainRuleViolation;
use App\Exceptions\ErrorCode;
use App\Models\Application;
use App\Models\Capacity;
use App\Models\Fee;
use App\Models\User;

/**
 * المقاعد والرسوم (M05).
 * المعادلة المعتمدة (S10): المتاح = السعة المعتمدة − المسجّلون − الحجوزات الفعّالة.
 * قواعد المرجع:
 * - القبول يستهلك مقعداً من السعة تلقائياً مرة واحدة («لا يُخصم حجز وتسجيل معاً»).
 * - انتهاء الحجز يعيد المقعد إلى السعة تلقائياً دون إلغاء القرار، ويُقيّد ذلك في سجل التدقيق.
 * - خفض السعة تحت الاشتغال الحالي يمنع ويُمرَّ باستثناء موثق.
 * - التسجيل الفعلي بحادث حقيقي برقم تسجيل.
 */
class SeatService
{
    public function __construct(
        private AuditLogService $audit,
        private ApplicationService $applications,
        private SettingService $settings,
    ) {}

    /** تصنيفات بنود الرسوم. */
    public static function feeKinds(): array
    {
        return config('schoolfinder.seats.fee_kinds', []);
    }

    public static function feeKindLabel(string $kind): string
    {
        return self::feeKinds()[$kind] ?? $kind;
    }

    /* ------------------------------------------------------------------ */
    /* المعادلة المعتمدة */
    /* ------------------------------------------------------------------ */

    /**
     * المسجّلون لسطر السعة = القائمون (capacities.continuing) + الجدد من القبول
     * (طلبات بحالة «مسجّل»). لوحة التصميم M05 S01: «قائمون · جديد من القبول».
     */
    public static function registeredFor(Capacity $capacity): int
    {
        return (int) $capacity->continuing + self::newEnrolledFor($capacity);
    }

    /** الجدد من القبول: طلبات «مسجّل» لنفس الفرع والعام والصف. */
    public static function newEnrolledFor(Capacity $capacity): int
    {
        return Application::query()
            ->where('organization_id', $capacity->organization_id)
            ->where('branch_id', $capacity->branch_id)
            ->where('academic_year_id', $capacity->academic_year_id)
            ->where('grade', $capacity->grade)
            ->where('status', 'enrolled')
            ->count();
    }

    /** الحجوزات الفعّالة (قرار «قبول» لم يُسجَّل بعد والحجز لم ينتهِ). */
    public static function activeHoldsFor(Capacity $capacity): int
    {
        return Application::query()
            ->where('organization_id', $capacity->organization_id)
            ->where('branch_id', $capacity->branch_id)
            ->where('academic_year_id', $capacity->academic_year_id)
            ->where('grade', $capacity->grade)
            ->where('status', 'decision')
            ->where('decision_type', 'accept')
            ->where('seat_hold_until', '>', now())
            ->count();
    }

    /** الاشتغال الحالي = المسجّلون + الحجوزات الفعّالة (يستهلك المقعد مرة واحدة). */
    public static function committedFor(Capacity $capacity): int
    {
        return self::registeredFor($capacity) + self::activeHoldsFor($capacity);
    }

    /** المتاح = المعتمدة − الاشتغال؛ القيمة السالبة = تعارض يتطلب معالجة. */
    public static function availableFor(Capacity $capacity): int
    {
        return $capacity->approved - self::committedFor($capacity);
    }

    /* ------------------------------------------------------------------ */
    /* تعديل السعة المعتمدة */
    /* ------------------------------------------------------------------ */

    public function updateCapacity(User $user, Capacity $capacity, int $approved, ?string $exceptionNote): Capacity
    {
        $committed = self::committedFor($capacity);

        if ($approved < $committed) {
            if (blank($exceptionNote)) {
                throw DomainRuleViolation::make(ErrorCode::CAPACITY_BELOW_COMMITTED, [
                    'approved' => __('messages.seats.capacity_below_committed'),
                ]);
            }

            // الاستثناء الموثق: يُسمح بالخفض مع سجل تدقيق.
            $capacity->update([
                'approved' => $approved,
                'exception_note' => $exceptionNote,
            ]);

            $this->audit->log(
                'capacity.changed_exception',
                'M05',
                $capacity->getMorphClass(),
                $capacity->id,
                ['approved' => $capacity->getOriginal('approved')],
                ['approved' => $approved, 'exception_note' => $exceptionNote],
                $user->id,
                $user->organization_id,
            );

            return $capacity->fresh();
        }

        $old = $capacity->approved;
        $capacity->update([
            'approved' => $approved,
            'exception_note' => null,
        ]);

        $this->audit->log(
            'capacity.changed',
            'M05',
            $capacity->getMorphClass(),
            $capacity->id,
            ['approved' => $old],
            ['approved' => $approved],
            $user->id,
            $user->organization_id,
        );

        return $capacity->fresh();
    }

    /**
     * حفظ السعة دفعةً من وضع التحرير في المصفوفة (لوحة التصميم M05 S01).
     *
     * لا خفض تحت الإشغال الحالي هنا (الحدّ الأدنى = المسجلون + الحجوزات الفعالة)؛
     * ما دون ذلك استثناء موثق من مسار التعديل المفرد. كل تغيير يُقيَّد في التدقيق،
     * والدفعة كلها أو لا شيء.
     *
     * @param  array<int, int>  $changes  capacity_id => approved
     * @param  \Illuminate\Support\Collection<int, Capacity>  $capacities  الأسطر المسموحة (نطاق المستخدم)
     * @return int عدد الأسطر التي تغيّرت
     */
    public function updateCapacities(User $user, array $changes, \Illuminate\Support\Collection $capacities): int
    {
        $errors = [];

        foreach ($changes as $id => $approved) {
            $capacity = $capacities->firstWhere('id', (int) $id);

            if (! $capacity) {
                $errors["capacities.$id"] = __('m05.matrix.out_of_scope');
                continue;
            }

            $min = self::committedFor($capacity);

            if ((int) $approved < $min) {
                $errors["capacities.$id"] = __('m05.matrix.below_min', ['grade' => $capacity->grade, 'min' => $min]);
            }
        }

        if ($errors !== []) {
            throw DomainRuleViolation::make(ErrorCode::CAPACITY_BELOW_COMMITTED, $errors);
        }

        $changed = 0;

        \Illuminate\Support\Facades\DB::transaction(function () use ($user, $changes, $capacities, &$changed) {
            foreach ($changes as $id => $approved) {
                $capacity = $capacities->firstWhere('id', (int) $id);

                if ((int) $capacity->approved === (int) $approved) {
                    continue;
                }

                $old = $capacity->approved;
                $capacity->update(['approved' => (int) $approved, 'exception_note' => null]);

                $this->audit->log(
                    'capacity.changed',
                    'M05',
                    $capacity->getMorphClass(),
                    $capacity->id,
                    ['approved' => $old],
                    ['approved' => (int) $approved, 'via' => 'matrix'],
                    $user->id,
                    $user->organization_id,
                );

                $changed++;
            }
        });

        return $changed;
    }

    /** تحديث خصائص السطر غير المعادلة: المرحلة والقائمون (مع تدقيق). */
    public function updateCapacityProfile(User $user, Capacity $capacity, array $data): Capacity
    {
        $data = array_intersect_key($data, array_flip(['stage', 'continuing']));

        if ($data === []) {
            return $capacity;
        }

        $old = $capacity->only(array_keys($data));
        $capacity->update($data);

        if ($capacity->wasChanged()) {
            $this->audit->log(
                'capacity.profile_changed',
                'M05',
                $capacity->getMorphClass(),
                $capacity->id,
                $old,
                $capacity->only(array_keys($data)),
                $user->id,
                $user->organization_id,
            );
        }

        return $capacity->fresh();
    }

    /**
     * نشر حالة التوفّر — منطق اللوحة (M05):
     * حقلٌ منشورٌ منفصل عن رقم المقاعد، ولا عتبةٌ آلية تُشتق منه؛ null = سحب النشر.
     */
    public function updateAvailability(User $user, Capacity $capacity, ?string $availability): Capacity
    {
        if ($availability !== null && ! in_array($availability, Capacity::AVAILABILITIES, true)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'availability' => __('m05.availability.invalid'),
            ]);
        }

        $old = $capacity->availability;
        if ($old === $availability) {
            return $capacity;
        }

        $capacity->update(['availability' => $availability]);

        $this->audit->log(
            $availability === null ? 'capacity.availability_unpublished' : 'capacity.availability_changed',
            'M05',
            $capacity->getMorphClass(),
            $capacity->id,
            ['availability' => $old],
            ['availability' => $availability],
            $user->id,
            $user->organization_id,
        );

        return $capacity->fresh();
    }

    /* ------------------------------------------------------------------ */
    /* التسجيل الفعلي (M05 S20) */
    /* ------------------------------------------------------------------ */

    /**
     * تأكيد التسجيل: يحرّك الطلب إلى «مسجّل» (عبر قواعد M04: القرار أولاً) ويصكّ
     * رقم التسجيل. السعة تُستهلك مرة واحدة — التحول للطلب يزيح خصم الحجز تلقائياً
     * (المُرّ لن يُعدّ حجزاً لأن الحساب يفرق حسب الحالة).
     */
    public function register(User $user, Application $application, ?string $registrationNumber): Application
    {
        if ($application->decision_type !== 'accept') {
            throw DomainRuleViolation::make(ErrorCode::REGISTRATION_REQUIRES_ACCEPT, [
                'registration' => __('messages.seats.registration_requires_accept'),
            ]);
        }

        // منع التسجيل إن كانت السعة المعتمدة قد نفدت (إن وُجد سطر سعة).
        $capacity = Capacity::query()
            ->where('organization_id', $application->organization_id)
            ->where('branch_id', $application->branch_id)
            ->where('academic_year_id', $application->academic_year_id)
            ->where('grade', $application->grade)
            ->first();

        if ($capacity && self::availableFor($capacity) <= 0 && $application->status !== 'enrolled') {
            throw DomainRuleViolation::make(ErrorCode::NO_AVAILABLE_SEAT, [
                'registration' => __('messages.seats.no_available_seat'),
            ]);
        }

        // تحويل الحالة بقواعد M04 (يتطلب قراراً، ولا يرتدّ للخلف) + مزامنة مرحلة الفرصة.
        if ($application->status !== 'enrolled') {
            $this->applications->transition($user, $application, 'enrolled');
        }

        $number = $registrationNumber ?: $this->generateNumber($application);
        $application->update([
            'registration_number' => $number,
            'registered_at' => now(),
            'seat_hold_until' => null,
        ]);

        $this->audit->log(
            'seat.registered',
            'M05',
            $application->getMorphClass(),
            $application->id,
            ['status' => 'decision'],
            ['status' => 'enrolled', 'registration_number' => $number],
            $user->id,
            $user->organization_id,
        );

        return $application->fresh();
    }

    public function generateNumber(Application $application): string
    {
        return 'SF-'.now()->format('Y').'-'.str_pad((string) $application->id, 4, '0', STR_PAD_LEFT);
    }

    /* ------------------------------------------------------------------ */
    /* انتهاء حجز المقعد */
    /* ------------------------------------------------------------------ */

    /**
     * يختم انتهاء الحجوزات المتجاوزة مدتها ويعيدها للرصيد (عبر صيغة المعادلة)
     * مع سجل تدقيق — دون إلغاء القرار.
     */
    public function expireOverdueHolds(): int
    {
        $expired = Application::query()
            ->with('organization')
            ->where('status', 'decision')
            ->where('decision_type', 'accept')
            ->whereNull('hold_expired_at')
            ->where('seat_hold_until', '<', now())
            ->get();

        $count = 0;

        foreach ($expired as $application) {
            // S06 seat_hold_auto_release: مؤسسة عطّلت Liberation
            // التلقائي تحتفظ بمقاعدها حتى يقرر أحد. الأمر يعمل لكل
            // المؤسسات معاً، فالفحص هنا لا في الأمر — وإلا صار التبديل
            // معطّلاً كما كان قبل هذا الربط.
            if ($application->organization
                && ! $this->settings->get($application->organization, 'seat_hold_auto_release')) {
                continue;
            }

            $application->update(['hold_expired_at' => now()]);

            $this->audit->log(
                'seat.hold_expired',
                'M05',
                $application->getMorphClass(),
                $application->id,
                ['seat_hold_until' => $application->seat_hold_until],
                ['hold_expired_at' => $application->hold_expired_at],
            );

            $count++;
        }

        return $count;
    }

    /* ------------------------------------------------------------------ */
    /* رسوم (M05 S30) */
    /* ------------------------------------------------------------------ */

    public function createFee(User $user, array $data): Fee
    {
        $fee = Fee::create([
            'organization_id' => $user->organization_id,
            ...$data,
        ]);

        $this->audit->log(
            'fee.created',
            'M05',
            $fee->getMorphClass(),
            $fee->id,
            null,
            ['name' => $fee->name, 'kind' => $fee->kind, 'amount' => $fee->amount],
            $user->id,
            $user->organization_id,
        );

        return $fee;
    }
}
