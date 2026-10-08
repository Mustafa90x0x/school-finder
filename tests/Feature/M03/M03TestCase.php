<?php

namespace Tests\Feature\M03;

use App\Models\Branch;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitWeeklyHour;
use Illuminate\Support\Carbon;
use Tests\Feature\Api\ApiTestCase;

/** أرضية اختبارات M03: فروع، مواعيد بأوقات نسبية، أسبوع توافر مضبوط، ومستخدمون محدودون. */
abstract class M03TestCase extends ApiTestCase
{
    protected function secondBranch(): Branch
    {
        return Branch::where('organization_id', $this->primaryOrg()->id)->orderBy('id')->skip(1)->firstOrFail();
    }

    /** موعد قائم على فرصة جديدة في الفرع الأول (أو الفرع الممرَّر). */
    protected function liveVisit(Carbon $at, array $attrs = [], ?Branch $branch = null): Visit
    {
        [$visit] = $this->visit(array_merge(['scheduled_at' => $at], $attrs), $branch ? ['branch_id' => $branch->id] : []);

        if (array_key_exists('confirmed_at', $attrs) || array_key_exists('type', $attrs)) {
            $visit->forceFill(array_intersect_key($attrs, array_flip(['confirmed_at', 'type'])))->save();
        }

        return $visit->fresh();
    }

    /** أسبوع مضبوط للفرع: كل الأيام مفتوحة بالساعات المعطاة (أو الأيام المذكورة فقط). */
    protected function openWeek(Branch $branch, string $from = '09:00', string $to = '15:00', ?array $days = null): void
    {
        foreach (['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'] as $d) {
            $open = $days === null || in_array($d, $days, true);
            VisitWeeklyHour::updateOrCreate(
                ['branch_id' => $branch->id, 'weekday' => $d],
                ['organization_id' => $branch->organization_id, 'is_open' => $open, 'opens_at' => $open ? $from : null, 'closes_at' => $open ? $to : null],
            );
        }
    }

    /** يوم عمل قادم بعيد عن بيانات العرض، في ساعة محددة. */
    protected function futureMonday(int $hour = 10, int $minute = 0): Carbon
    {
        return now()->addWeeks(3)->next(Carbon::MONDAY)->setTime($hour, $minute);
    }

    /** مستخدم بشاشة M03 فقط (بلا صلاحية السجل)، كل الفروع. */
    protected function screenOnlyUser(): User
    {
        return $this->branchScopedUser([$this->branch()->id, $this->secondBranch()->id], ['m03.screen', 'm02.screen']);
    }

    /** مستخدم بصلاحيات M03 كاملة لكن نطاقه الفرع الثاني فقط. */
    protected function secondBranchUser(): User
    {
        return $this->branchScopedUser([$this->secondBranch()->id], ['m03.screen', 'm03.record', 'm02.screen', 'm02.record']);
    }
}
