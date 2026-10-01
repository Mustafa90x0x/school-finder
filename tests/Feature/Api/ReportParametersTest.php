<?php

namespace Tests\Feature\Api;

use App\Models\AcademicYear;
use App\Models\AdsCampaign;
use App\Models\Branch;
use App\Models\Capacity;
use App\Models\Opportunity;
use App\Models\Visit;

/**
 * معاملات التقارير (P1.8).
 *
 * كان GET /api/v1/reports يقبل tab وحده: ثمانية تبويبات ثابتة لا
 * تجيب سؤالاً واحداً («كم طلباً في هذه الفروع؟»). الفحص هنا على
 * ثلاث خواص لا على الأرقام:
 *
 *   1. التضييق: كل بُعد يضيّق ولا يُخفي شيئاً في نطاقه.
 *   2. الاحتواء: لا بُعد يخرج بالنتيجة عن نطاق المستخدم مهما
 *      أُرسل — وهذا ما يجعل نقطة 1 خطيرة إن غفل عنها أحد.
 *   3. الرفض: القيمة المكسورة أو غير المنطبقة 422 لا صمت.
 *
 * لا أرقام مطلقة: البذور تنشئ صفوفاً في الفرعين، فالرقم الثابت
 * يكسر الاختبار بتغيير البذور لا بتغيير الشيفرة. فالمقارنة قبل/بعد.
 */
class ReportParametersTest extends ApiTestCase
{
    /** @var array<int, string> */
    private const SCREEN = ['m08.screen'];

    /* ------------------------------------------------------------------ */
    /* التضييق */
    /* ------------------------------------------------------------------ */

    public function test_the_branch_parameter_narrows_within_the_users_scope(): void
    {
        $hq = $this->branchByCode('HQ');
        $nk = $this->branchByCode('NK');

        $user = $this->branchScopedUser([$hq->id, $nk->id], self::SCREEN);
        $headers = $this->tokenFor($user);

        $both = $this->overview($headers);

        $only = $this->overview($headers, ['branch' => $nk->id]);

        $this->assertSame(
            Opportunity::where('branch_id', $nk->id)->count(),
            $only['leads'],
            'branch لم يقتصر على الفرع المطلوب',
        );

        $this->assertLessThanOrEqual(
            $both['leads'],
            $only['leads'],
            'التضييق زاد العدّاد',
        );
    }

    public function test_the_year_parameter_narrows_by_academic_year(): void
    {
        $current = AcademicYear::where('organization_id', $this->primaryOrg()->id)
            ->where('is_current', true)
            ->firstOrFail();

        $past = AcademicYear::where('organization_id', $this->primaryOrg()->id)
            ->where('is_current', false)
            ->orderByDesc('sort')
            ->firstOrFail();

        // صفّ في السنة الحالية وصفّ في سنة ماضية: البذور تنشئ فرصاً
        // في السنة الجارية فقط، فالصفّ الماضي هو ما يجعل الاختبار
        // يميّز «يرشّح» من «يرجع كل شيء».
        //
        // الفحص على الأعداد لا على الأسماء: تبويب overview تجميعي
        // ولا يحمل إلا عدّادات، فالمقارنة الصحيحة هي عدّ القاعدة
        // بعدّ التقرير.
        $this->freshOpportunity(null, ['first_name' => 'ThisYear']);
        $this->freshOpportunity(null, [
            'first_name' => 'PastYear',
            'academic_year_id' => $past->id,
        ]);

        $thisYear = $this->overview($this->admin(), ['year' => $current->id]);
        $pastYear = $this->overview($this->admin(), ['year' => $past->id]);

        $this->assertSame(
            Opportunity::where('academic_year_id', $current->id)->count(),
            $thisYear['leads'],
            'سنة الشاشة الحالية لم تُطابق عدّ القاعدة',
        );

        $this->assertSame(1, $pastYear['leads'], 'سنة ماضية فيها صفّ واحد، فلم يأتِ غيره');

        $this->assertSame(
            Opportunity::where('academic_year_id', $past->id)->count(),
            $pastYear['leads'],
        );
    }

    public function test_the_capacity_tab_accepts_the_year_parameter(): void
    {
        $past = AcademicYear::where('organization_id', $this->primaryOrg()->id)
            ->where('is_current', false)
            ->orderByDesc('sort')
            ->firstOrFail();

        Capacity::create([
            'organization_id' => $this->primaryOrg()->id,
            'branch_id' => $this->branchByCode('HQ')->id,
            'academic_year_id' => $past->id,
            'grade' => 'grade-past-year',
            'approved' => 7,
            'status' => 'active',
        ]);

        $current = AcademicYear::where('organization_id', $this->primaryOrg()->id)
            ->where('is_current', true)
            ->firstOrFail();

        $body = $this->getJson(
            '/api/v1/reports?tab=capacity&year='.$past->id,
            $this->admin(),
        )->assertOk()->json('data');

        $grades = collect($body['rows'])->pluck('grade')->all();

        $this->assertContains('grade-past-year', $grades, 'سعة السنة المختارة لم تظهر');

        // والسنة الحالية لا تُبقي سعة السنة المختارة.
        $other = $this->getJson(
            '/api/v1/reports?tab=capacity&year='.$current->id,
            $this->admin(),
        )->assertOk()->json('data');

        $otherGrades = collect($other['rows'])->pluck('grade')->all();

        $this->assertNotContains('grade-past-year', $otherGrades, 'سعة سنة أخرى ظهرت مع السنة الحالية');
    }

    public function test_the_date_range_uses_the_table_own_date_column(): void
    {
        $past = now()->subDays(40);
        $recent = now()->subDay();

        // صفّ قديم وآخر حديث. البذور تنشئ صفوفاً اليوم أيضاً، فالمقارنة
        // تكون بالعدّ على القاعدة لا بعدّ مطلق.
        $old = $this->freshOpportunity(null, ['first_name' => 'RangeOld']);
        $old->forceFill(['created_at' => $past, 'updated_at' => $past])->save();

        $new = $this->freshOpportunity(null, ['first_name' => 'RangeNew']);
        $new->forceFill(['created_at' => $recent, 'updated_at' => $recent])->save();

        $from = $recent->copy()->subDay();
        $to = now();

        $window = $this->overview($this->admin(), [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ]);

        // القيمة المتوقعة تُحسب بـ[startOfDay, endOfDay] لا بـ[$from, $to]:
        // ReportController::date() يقرأ التاريخ ثم ReportFilter يوسّعه
        // إلى [بداية اليوم، آخر ثانية منه]، فمدى الاختبار كان أضيق من
        // مدى المتحكم في أول يوم. صفّ من بذور العرض يقع في ذلك اليوم قبل
        // لحظة تشغيل الاختبار بأجزاء من الثانية فيُحسب عند المتحكم ولا
        // يُحسب هنا، والشكوى تصير إلى الساعة لا إلى الشيفرة. نفس دلالات
        // الحدّ، فالمقارنة تكون على ما يفحصه المتحكم فعلاً.
        $expected = Opportunity::where('organization_id', $this->primaryOrg()->id)
            ->whereBetween('created_at', [
                $from->copy()->startOfDay(),
                $to->copy()->endOfDay(),
            ])
            ->count();

        $this->assertSame($expected, $window['leads'], 'المدى الزمني لم يُطابق العدّ على created_at');
        $this->assertLessThan(
            Opportunity::where('organization_id', $this->primaryOrg()->id)->count(),
            $window['leads'],
            'المدى لم يستبعد الصفّ القديم',
        );
    }

    public function test_the_visits_tab_measures_its_range_on_the_scheduled_date(): void
    {
        $past = now()->subDays(40);
        $recent = now()->addDay();

        [$oldVisit] = $this->visit(['scheduled_at' => $past]);
        [$newVisit] = $this->visit(['scheduled_at' => $recent]);

        // كلاهما أُنشئ اليوم، لكن موعد أحدهما قديم: القياس على
        // created_at كان سيعيد الصفّين، والقياس على scheduled_at
        // يعيد الحديث وحده.
        $oldVisit->forceFill(['created_at' => now()])->save();
        $newVisit->forceFill(['created_at' => now()])->save();

        $from = $recent->copy()->subDay();

        $body = $this->getJson(
            '/api/v1/reports?tab=visits&from='.$from->toDateString(),
            $this->admin(),
        )->assertOk()->json('data');

        // الحدّ يُطبَّق من بداية اليوم (semanticsها موثّقة في
        // ReportFilter)، لا من لحظة الإرسال — وإلا خسرنا زيارات
        // اليوم التي جرت قبل أن يُرسل الطلب.
        $expected = Visit::where('organization_id', $this->primaryOrg()->id)
            ->where('scheduled_at', '>=', $from->copy()->startOfDay())
            ->count();

        $this->assertSame($expected, $body['total'], 'التبويب قاس المدى على تاريخ الإدخال لا الموعد');
    }

    public function test_the_campaign_parameter_narrows_attribution(): void
    {
        $campaign = AdsCampaign::where('organization_id', $this->primaryOrg()->id)->firstOrFail();

        $this->freshOpportunity(null, ['first_name' => 'NotInCampaign']);

        $inCampaign = $this->freshOpportunity(null, ['first_name' => 'InCampaign']);
        $inCampaign->forceFill(['campaign_id' => $campaign->id])->save();

        $all = $this->overview($this->admin());
        $one = $this->overview($this->admin(), ['campaign' => $campaign->id]);

        $expected = Opportunity::where('organization_id', $this->primaryOrg()->id)
            ->where('campaign_id', $campaign->id)
            ->count();

        $this->assertSame($expected, $one['leads'], 'campaign لم يقتصر على فرص الحملة');
        $this->assertSame($expected, $one['attributed']);
        $this->assertLessThan($all['leads'], $one['leads'], 'تصفية الحملة لم تضيّق شيئاً');
    }

    /* ------------------------------------------------------------------ */
    /* الاحتواء — الأهم */
    /* ------------------------------------------------------------------ */

    public function test_no_parameter_can_widen_the_result_beyond_the_users_scope(): void
    {
        $hq = $this->branchByCode('HQ');
        $nk = $this->branchByCode('NK');

        // صفّان في NK لا يجوز أن يظهرا بأي تركيبة معاملات.
        $this->freshOpportunity(null, ['branch_id' => $nk->id, 'first_name' => 'HiddenOne']);
        $this->freshOpportunity(null, ['branch_id' => $nk->id, 'first_name' => 'HiddenTwo']);

        $user = $this->branchScopedUser([$hq->id], self::SCREEN);
        $headers = $this->tokenFor($user);

        $base = $this->overview($headers);

        $this->assertStringNotContainsString(
            'HiddenOne',
            (string) json_encode($base, JSON_UNESCAPED_UNICODE),
            'أرضية: صفّ NK موجود أصلاً في القاعدة',
        );

        // محاولة الخروج من النطاق، كل معامل على حدة. لا فرعَ خارج
        // النطاق هنا: ذاك 422 بالتصميم وله اختباره، بما فيه هنا
        // كان يخلط قاعدتين.
        $attempts = [
            'branch (نطاقه فرع واحد = نطاقه)' => ['branch' => $hq->id],
            'campaign' => ['campaign' => AdsCampaign::where('organization_id', $this->primaryOrg()->id)->value('id')],
            'from (يغطي كل الزمن)' => ['from' => now()->subYear()->toDateString()],
            'year' => ['year' => $this->year()->id],
            'year + from' => ['year' => $this->year()->id, 'from' => now()->subYear()->toDateString()],
        ];

        foreach ($attempts as $label => $params) {
            $result = $this->overview($headers, $params);

            // الخاصية: لا يخرج عن النطاق أبداً. «يساوي» ليست
            // الشرط — year و from يُضيّقان عن قصد، وفيه نتحقق من
            // الاتجاه (لا يزيد) لا من المساواة.
            $this->assertLessThanOrEqual(
                $base['leads'],
                $result['leads'],
                "معامل {$label} وسّع النطاق",
            );

            $this->assertStringNotContainsString(
                'HiddenOne',
                (string) json_encode($result, JSON_UNESCAPED_UNICODE),
                "معامل {$label} كشف صفّ فرع آخر",
            );

            $this->assertStringNotContainsString(
                'HiddenTwo',
                (string) json_encode($result, JSON_UNESCAPED_UNICODE),
                "معامل {$label} كشف صفّ فرع آخر",
            );
        }

        // البُعد الوحيد الذي يجب ألّا يضيّق: فرع هو نفسه نطاقه.
        $this->assertSame(
            $base['leads'],
            $this->overview($headers, ['branch' => $hq->id])['leads'],
            'تحديد نطاق المستخدم كمعامل بدّل الترقيم',
        );
    }

    public function test_a_branch_outside_the_scope_is_refused_not_widened(): void
    {
        $hq = $this->branchByCode('HQ');
        $nk = $this->branchByCode('NK');

        $user = $this->branchScopedUser([$hq->id], self::SCREEN);

        $this->getJson('/api/v1/reports?branch='.$nk->id, $this->tokenFor($user))
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'invalid_filter');
    }

    /* ------------------------------------------------------------------ */
    /* الرفض — لا صمت */
    /* ------------------------------------------------------------------ */

    public function test_an_unknown_identifier_is_a_filter_error(): void
    {
        $headers = $this->admin();

        $this->getJson('/api/v1/reports?branch=999999', $headers)
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'invalid_filter');

        $this->getJson('/api/v1/reports?year=999999', $headers)
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'invalid_filter');

        $this->getJson('/api/v1/reports?campaign=999999', $headers)
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'invalid_filter');
    }

    public function test_a_malformed_date_is_a_field_error(): void
    {
        $this->getJson('/api/v1/reports?from=not-a-date', $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'invalid_field');
    }

    public function test_a_reversed_range_is_refused(): void
    {
        $this->getJson('/api/v1/reports?from=2026-06-01&to=2026-01-01', $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'invalid_filter');
    }

    /**
     * بُعد صحيح بذاته لكن جدول التبويب لا يحمله: يُرفض مسمّياً
     * البُعد، لا بصمت ولا بكود «معرّف غير موجود» الذي يصدّق أن المُعرّف
     * هو ما عطب.
     */
    public function test_a_dimension_the_tab_cannot_hold_is_named_in_the_error(): void
    {
        // visits بلا academic_year_id.
        $this->getJson('/api/v1/reports?tab=visits&year='.$this->year()->id, $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'filter_not_applicable')
            ->assertJsonPath('meta.parameter', 'year')
            ->assertJsonPath('meta.supported', ['branch', 'from', 'to']);

        // capacity لا تقيس مدى زمنياً: سعتها لسنة لا ليوم.
        $this->getJson('/api/v1/reports?tab=capacity&from=2026-01-01', $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'filter_not_applicable')
            ->assertJsonPath('meta.parameter', 'from');
    }

    public function test_the_response_says_which_parameters_the_tab_took(): void
    {
        $year = $this->year();

        $this->getJson('/api/v1/reports?year='.$year->id, $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.parameters.year', $year->id)
            ->assertJsonPath('meta.accepted_parameters', ['branch', 'from', 'to', 'year', 'campaign']);

        $this->getJson('/api/v1/reports?tab=capacity', $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.accepted_parameters', ['branch', 'year']);
    }

    /* ------------------------------------------------------------------ */

    /**
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function overview(array $headers, array $params = []): array
    {
        $query = http_build_query(array_merge(['tab' => 'overview'], $params));

        return $this->getJson('/api/v1/reports?'.$query, $headers)
            ->assertOk()
            ->json('data');
    }

    private function branchByCode(string $code): Branch
    {
        return Branch::where('organization_id', $this->primaryOrg()->id)
            ->where('code', $code)
            ->firstOrFail();
    }
}
