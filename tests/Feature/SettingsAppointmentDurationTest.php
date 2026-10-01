<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Interview;
use App\Models\OrganizationSetting;
use App\Models\Visit;
use App\Services\SettingService;
use Tests\Feature\Api\ApiTestCase;

/**
 * S05 appointment_duration_min يقرأ مرة واحدة للزيارة والمقابلة.
 *
 * كانت الزيارة تقرأ config (45) والمقابلة رقماً مكتوباً (30)،
 * فمدّة واحدة لمؤسسة واحدة، والإعداد معطّل على الوجهين.
 */
class SettingsAppointmentDurationTest extends ApiTestCase
{
    public function test_a_visit_and_an_interview_share_one_organization_duration(): void
    {
        OrganizationSetting::updateOrCreate(
            ['organization_id' => $this->primaryOrg()->id, 'key' => 'appointment_duration_min'],
            ['group' => 's05', 'value' => 75, 'is_default' => false],
        );

        $this->scheduleVisit()->assertCreated();

        $this->scheduleInterview()->assertCreated();

        $this->assertSame(75, $this->lastVisit()->duration_minutes, 'الزيارة لم تقرأ S05.');
        $this->assertSame(75, Interview::query()->latest('id')->value('duration_minutes'), 'المقابلة لم تقرأ S05.');
    }

    public function test_the_default_duration_applies_to_both_without_a_stored_setting(): void
    {
        // الافتراضي واحد:Interview لا يعود إلى 30 وVisit إلى 45.
        $this->scheduleVisit()->assertCreated();
        $this->scheduleInterview()->assertCreated();

        $expected = (int) (new SettingService)->default('appointment_duration_min');

        $this->assertSame($expected, $this->lastVisit()->duration_minutes);
        $this->assertSame($expected, Interview::query()->latest('id')->value('duration_minutes'));
        $this->assertSame(45, $expected, 'الافتراضي تغيّر دون قرار.');
    }

    public function test_an_explicit_duration_from_the_caller_still_wins(): void
    {
        OrganizationSetting::updateOrCreate(
            ['organization_id' => $this->primaryOrg()->id, 'key' => 'appointment_duration_min'],
            ['group' => 's05', 'value' => 75, 'is_default' => false],
        );

        $lead = $this->freshOpportunity();

        $this->postJson('/api/v1/visits', [
            'opportunity_id' => $lead->id,
            'scheduled_at' => now()->addDay()->toDateTimeString(),
            'duration_minutes' => 20,
        ], $this->admin())->assertCreated();

        $this->assertSame(20, $this->lastVisit()->duration_minutes, 'الإعداد طغى على اختيار المراجع.');
    }

    public function test_a_duration_outside_the_validation_range_falls_back_instead_of_reaching_the_column(): void
    {
        // 9999 خارج نافذة النموذج (5…480)؛ يجب ألا يُكتب في العمود.
        OrganizationSetting::updateOrCreate(
            ['organization_id' => $this->primaryOrg()->id, 'key' => 'appointment_duration_min'],
            ['group' => 's05', 'value' => 9999, 'is_default' => false],
        );

        $this->scheduleVisit()->assertCreated();

        $this->assertSame(
            (int) (new SettingService)->default('appointment_duration_min'),
            $this->lastVisit()->duration_minutes,
        );
    }

    /* ------------------------------------------------------------------ */

    private function lastVisit(): Visit
    {
        return Visit::query()->latest('id')->firstOrFail();
    }

    private function scheduleVisit()
    {
        return $this->postJson('/api/v1/visits', [
            'opportunity_id' => $this->freshOpportunity()->id,
            'scheduled_at' => now()->addDay()->toDateTimeString(),
            'location' => 'مبنى الإدارة',
        ], $this->admin());
    }

    private function scheduleInterview()
    {
        $application = Application::create([
            'organization_id' => $this->primaryOrg()->id,
            'opportunity_id' => $this->freshOpportunity()->id,
            'academic_year_id' => $this->year()->id,
            'branch_id' => $this->branch()->id,
            'status' => 'interview',
            'first_name' => 'طالب',
            'phone' => '05'.random_int(10000000, 99999999),
        ]);

        return $this->postJson("/api/v1/applications/{$application->id}/interviews", [
            'scheduled_at' => now()->addDay()->toDateTimeString(),
            'location' => 'مبنى الإدارة',
        ], $this->admin());
    }
}
