<?php

namespace Tests\Feature\M05;

use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\Branch;
use App\Models\Capacity;
use App\Models\User;
use Tests\Feature\Api\ApiTestCase;

/** أرضية اختبارات M05 (لوحة التصميم ص 24–27). */
abstract class M05TestCase extends ApiTestCase
{
    protected function currentYear(): AcademicYear
    {
        return AcademicYear::where('organization_id', $this->primaryOrg()->id)->where('is_current', true)->firstOrFail();
    }

    protected function secondBranch(): Branch
    {
        return Branch::where('organization_id', $this->primaryOrg()->id)->orderBy('id')->skip(1)->firstOrFail();
    }

    /** سطر سعة نظيف لصف فريد (لا يتأثر بالبذور). */
    protected function capacity(array $attrs = []): Capacity
    {
        return Capacity::create($attrs + [
            'organization_id' => $this->primaryOrg()->id,
            'branch_id' => $this->branch()->id,
            'academic_year_id' => $this->currentYear()->id,
            'grade' => 'صف اختبار '.uniqid(),
            'stage' => 'primary',
            'approved' => 10,
            'continuing' => 0,
            'status' => 'active',
        ]);
    }

    /** طلب على سطر سعة بقرار وحجز. */
    protected function application(Capacity $capacity, array $attrs = []): Application
    {
        $lead = $this->freshOpportunity(null, [
            'branch_id' => $capacity->branch_id,
            'academic_year_id' => $capacity->academic_year_id,
            'grade' => $capacity->grade,
        ]);

        return Application::create($attrs + [
            'organization_id' => $capacity->organization_id,
            'opportunity_id' => $lead->id,
            'academic_year_id' => $capacity->academic_year_id,
            'branch_id' => $capacity->branch_id,
            'status' => 'decision',
            'grade' => $capacity->grade,
            'first_name' => 'طالب',
            'last_name' => 'اختبار',
            'phone' => $lead->phone,
            'decision_type' => 'accept',
            'decided_at' => now()->subDay(),
            'decided_by' => $this->primaryAdmin()->id,
            'seat_hold_until' => now()->addDays(10),
        ]);
    }

    /** مستخدم من المؤسسة الأساسية بمفاتيح محددة ونطاق فروع. */
    protected function member(array $keys, ?array $branchIds = null): User
    {
        static $n = 0;
        $n++;
        $branchIds ??= Branch::where('organization_id', $this->primaryOrg()->id)->pluck('id')->all();

        $user = $this->branchScopedUser($branchIds, $keys);
        $user->forceFill(['email' => 'm05-'.$n.'-'.uniqid().'@example.test'])->save();

        return $user;
    }
}
