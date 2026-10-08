<?php

namespace Tests\Feature\Api;

use App\Exceptions\ErrorCode;
use App\Models\AcademicYear;
use App\Models\AdsCampaign;
use App\Models\Application;
use App\Models\Capacity;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Services\CampaignService;
use App\Services\ReportService;

/**
 * M08 — التقارير والتحليلات.
 *
 * الموديول قراءة صرفة، فالاختبارات تتوزع على ثلاثة محاور:
 * شكل كل تبويب، صدق has_data على مؤسسة فارغة، والعزل — لأن
 * التقارير هي أسهل مكان يتسرّب فيه رقم مؤسسة إلى أخرى عبر
 * استعلام تجميع واحد يُنسى فيه organization_id.
 */
class ReportApiTest extends ApiTestCase
{
    private const ALL_TABS = [
        'overview', 'funnel', 'sources', 'opportunities',
        'applications', 'visits', 'capacity', 'campaigns',
    ];

    /* ------------------------------------------------------------------ */
    /* الشكل */
    /* ------------------------------------------------------------------ */

    public function test_it_defaults_to_overview_and_lists_every_tab(): void
    {
        $this->getJson('/api/v1/reports', $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.tab', 'overview')
            ->assertJsonPath('meta.tabs', self::ALL_TABS)
            ->assertJsonStructure([
                'data' => [
                    'leads', 'pipeline', 'applied', 'enrolled',
                    'visits_scheduled', 'visits_completed',
                    'attributed', 'unattributed', 'active_campaigns',
                    'stages', 'sources',
                ],
                'meta' => ['has_data'],
            ]);
    }

    public function test_the_tabs_endpoint_matches_the_service_catalog(): void
    {
        $this->getJson('/api/v1/reports/tabs', $this->admin())
            ->assertOk()
            ->assertJsonPath('data.tabs', ReportService::tabs());
    }

    public function test_every_tab_returns_its_own_payload(): void
    {
        $headers = $this->admin();

        $this->getJson('/api/v1/reports?tab=funnel', $headers)
            ->assertOk()
            ->assertJsonPath('meta.tab', 'funnel')
            ->assertJsonStructure(['data' => ['rows' => [['key', 'label', 'color', 'count', 'pct', 'terminal']], 'max']]);

        $this->getJson('/api/v1/reports?tab=sources', $headers)
            ->assertOk()
            ->assertJsonStructure(['data' => ['leads_by_source', 'inquiries_by_channel', 'attributed', 'unattributed']]);

        $this->getJson('/api/v1/reports?tab=opportunities', $headers)
            ->assertOk()
            ->assertJsonStructure(['data' => ['matrix' => [['key', 'label', 'grades', 'count']], 'grades', 'branches', 'by_branch']]);

        $this->getJson('/api/v1/reports?tab=applications', $headers)
            ->assertOk()
            ->assertJsonStructure(['data' => ['statuses', 'total', 'submitted', 'current_year', 'registered', 'decisions', 'decision_total']]);

        $this->getJson('/api/v1/reports?tab=visits', $headers)
            ->assertOk()
            ->assertJsonStructure(['data' => ['statuses', 'total', 'upcoming', 'attended', 'no_show', 'avg_minutes']]);

        $this->getJson('/api/v1/reports?tab=capacity', $headers)
            ->assertOk()
            ->assertJsonStructure(['data' => ['rows', 'total_approved', 'total_available']]);

        $this->getJson('/api/v1/reports?tab=campaigns', $headers)
            ->assertOk()
            ->assertJsonStructure(['data' => ['rows', 'total', 'unattributed', 'unattributed_label']]);
    }

    public function test_an_unknown_tab_is_rejected_instead_of_silently_falling_back(): void
    {
        // الويب يُسقط أي تبويب مجهول على overview، ولذلك اختبار
        // له باسم test_unknown_tab_falls_back_to_overview. الـ API
        // يرفض بدل ذلك: عميل يخطئ في اسم التبويب يحصل على 200
        // بتقرير آخر، فيعرض «نظرة عامة» وهو يظن أنه طلب
        // «القبول» — خطأ صامت داخل غلاف نجاح، وهو نوع الخطأ
        // الذي يُستغرق أسابيع لاكتشافه.
        $this->getJson('/api/v1/reports?tab=unknown-tab', $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', ErrorCode::INVALID_FILTER)
            ->assertJsonPath('errors.0.field', 'tab');
    }

    public function test_the_current_year_count_follows_the_is_current_flag(): void
    {
        // الشيفرة كانت ترتّب بـ start_date، وهو عمود غير موجود
        // (العمود الصحيح starts_at، وفارغ في البذور). SQLite يقرأ
        // المحدّد المزدوج كسلسلة نصّية فلا يشتكي ويرجع أول عام
    // مُدرج، وMySQL يرمي عمود غير معروف. الفحص يقارن الرقم
        // بالحقيقة في قاعدة البيانات، فيسقط على أي عودة للعمود
        // الخاطئ أياً كانت قاعدة البيانات.
        $org = $this->primaryOrg();

        $currentYearId = AcademicYear::where('organization_id', $org->id)
            ->where('is_current', true)
            ->value('id');

        $expected = Application::where('organization_id', $org->id)
            ->where('academic_year_id', $currentYearId)
            ->count();

        $this->assertGreaterThan(0, $expected, 'البذور يجب أن تحمل طلبات في العام الحالي.');

        $this->getJson('/api/v1/reports?tab=applications', $this->admin())
            ->assertOk()
            ->assertJsonPath('data.current_year', $expected);
    }

    public function test_the_capacity_tab_counts_holds_by_the_authoritative_rule(): void
    {
        // الحجز الفعّال = قرار «قبول» لم يُسجَّل بعد وحجزه لم ينتهِ
        // (SeatService::activeHoldsFor). الشيفرة كانت تعدّ أي طلب
        // بحجز مستقبلي حجزاً، حتى المسحوب، فيخالف التقريرُ سجلَّ
        // المقاعد في M05 رغم أن المعادلة واحدة.
        $org = $this->primaryOrg();
        $branch = $this->branch($org);
        $year = $this->year($org);
        $grade = 'صف-اختبار-الحجز-'.random_int(1000, 9999);

        Capacity::create([
            'organization_id' => $org->id,
            'branch_id' => $branch->id,
            'academic_year_id' => $year->id,
            'grade' => $grade,
            'approved' => 10,
            'status' => 'active',
        ]);

        $accepted = $this->freshOpportunity($org, ['grade' => $grade]);
        Application::create([
            'organization_id' => $org->id,
            'opportunity_id' => $accepted->id,
            'academic_year_id' => $year->id,
            'branch_id' => $branch->id,
            'grade' => $grade,
            'status' => 'decision',
            'decision_type' => 'accept',
            'seat_hold_until' => now()->addDays(7),
        ]);

        // مسحوب لكن يبقى له حجز مستقبلي — ليس حجزاً فعّالاً.
        $withdrawn = $this->freshOpportunity($org, ['grade' => $grade]);
        Application::create([
            'organization_id' => $org->id,
            'opportunity_id' => $withdrawn->id,
            'academic_year_id' => $year->id,
            'branch_id' => $branch->id,
            'grade' => $grade,
            'status' => 'withdrawn',
            'decision_type' => null,
            'seat_hold_until' => now()->addDays(7),
        ]);

        $rows = collect($this->getJson('/api/v1/reports?tab=capacity', $this->admin())
            ->assertOk()
            ->json('data.rows'));

        $gradeRow = $rows->firstWhere('grade', $grade);
        $this->assertNotNull($gradeRow, 'صف الاختبار يجب أن يظهر في التقرير.');

        $branchRow = collect($gradeRow['rows'])->firstWhere('branch_id', $branch->id);
        $this->assertNotNull($branchRow);
        $this->assertSame(1, $branchRow['holds'], 'حجز فعّال واحد فقط يجب أن يُعدّ.');
    }

    /* ------------------------------------------------------------------ */
    /* has_data */
    /* ------------------------------------------------------------------ */

    public function test_has_data_is_true_on_a_seeded_organization(): void
    {
        $this->getJson('/api/v1/reports?tab=overview', $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.has_data', true);
    }

    public function test_has_data_is_false_on_an_empty_organization(): void
    {
        // مؤسسة نظيفة تماماً: كل تبويب يجب أن يقول false، لا أن
        // يعرض صفراً بلا تفسير. وهذا يفحص العزل ضمناً أيضاً:
        // لو تسرّبت أرقام المؤسسة المزروعة إلى هنا، لصار true.
        $org = Organization::create([
            'name' => 'Empty Reports Org',
            'slug' => 'empty-reports-org',
            'status' => 'active',
            'timezone' => 'Asia/Riyadh',
            'locale' => 'ar',
        ]);

        $user = $this->userWithPermissions([
            ['module' => 'M08', 'key' => 'm08.screen'],
        ], $org);

        $headers = $this->tokenFor($user);

        foreach (self::ALL_TABS as $tab) {
            $this->getJson("/api/v1/reports?tab=$tab", $headers)
                ->assertOk()
                ->assertJsonPath('meta.has_data', false, "tab [$tab] claims data on an empty organization");
        }
    }

    /* ------------------------------------------------------------------ */
    /* العزل */
    /* ------------------------------------------------------------------ */

    public function test_the_overview_counts_only_this_organization(): void
    {
        // مستأجر منافس كامل: مؤسسة وفرع وسنة وفرصة واحدة. لو
        // ظهرت فرصته في العدّ فهذا تسريب تجميع.
        $rival = $this->rivalTenant(['M08']);

        $user = $this->userWithPermissions([
            ['module' => 'M08', 'key' => 'm08.screen'],
        ], $rival['org']);

        $this->assertNotNull($rival['opportunity']);

        $data = $this->getJson('/api/v1/reports?tab=overview', $this->tokenFor($user))
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $data['leads']);
        $this->assertSame(1, $data['unattributed']);

        // والمؤسسة المزروعة يجب أن تكون أرقامها مستقلة وأكبر.
        $seeded = $this->getJson('/api/v1/reports?tab=overview', $this->admin())
            ->assertOk()
            ->json('data');

        $this->assertGreaterThan($data['leads'], $seeded['leads']);
    }

    public function test_the_campaigns_tab_does_not_count_another_organizations_campaigns(): void
    {
        $rival = $this->rivalTenant(['M07']);

        AdsCampaign::create([
            'organization_id' => $rival['org']->id,
            'name' => 'Rival Only Campaign',
            'objective' => array_key_first(CampaignService::objectives()),
            'status' => 'active',
            'currency' => 'SAR',
        ]);

        $names = $this->getJson('/api/v1/reports?tab=campaigns', $this->admin())
            ->assertOk()
            ->json('data.rows.*.name');

        $this->assertNotContains('Rival Only Campaign', $names);
    }

    public function test_opportunity_matrix_totals_match_the_leads_count(): void
    {
        // مصفوفة الفرص تُبنى الآن بمرور واحد بدل مسح كامل لكل
        // خلية. الفحص يقفل النتيجة: مجموع counts المراحل يجب أن
        // يساوي عدد فرص المؤسسة، فأي خطأ في التجميع يظهر هنا
        // لا في مراجعة كود.
        $data = $this->getJson('/api/v1/reports?tab=opportunities', $this->admin())
            ->assertOk()
            ->json('data');

        $matrixTotal = collect($data['matrix'])->sum('count');
        $byBranchTotal = collect($data['by_branch'])->sum();

        $leads = Opportunity::where('organization_id', $this->primaryOrg()->id)->count();

        $this->assertSame($leads, $matrixTotal);
        $this->assertSame($leads, $byBranchTotal);
    }

    /* ------------------------------------------------------------------ */
    /* الصلاحيات */
    /* ------------------------------------------------------------------ */

    public function test_reading_requires_the_screen_permission(): void
    {
        $user = $this->userWithPermissions([
            ['module' => 'M01', 'key' => 'm01.screen'],
        ]);

        $this->getJson('/api/v1/reports', $this->tokenFor($user))
            ->assertForbidden()
            ->assertJsonPath('meta.required_permission', 'm08.screen');
    }

    public function test_the_screen_permission_alone_is_enough_because_reports_never_write(): void
    {
        // لا m08.record على أي مسار هنا: الموديول كله قراءة،
        // فطلب مفتاح كتابة كان سيحجب عن المستخدم ما لم يُغيّر
        // شيئاً أبداً.
        $org = Organization::create([
            'name' => 'Report Reader Org',
            'slug' => 'report-reader-org',
            'status' => 'active',
            'timezone' => 'Asia/Riyadh',
            'locale' => 'ar',
        ]);

        $user = $this->userWithPermissions([
            ['module' => 'M08', 'key' => 'm08.screen'],
        ], $org);

        $headers = $this->tokenFor($user);

        $this->getJson('/api/v1/reports', $headers)->assertOk();
        $this->getJson('/api/v1/reports/tabs', $headers)->assertOk();
    }

    public function test_guests_are_rejected_with_401(): void
    {
        $this->getJson('/api/v1/reports')->assertUnauthorized();
    }

    /* ------------------------------------------------------------------ */
    /* قوائم الاختيار (C-M08-1)                                            */
    /* ------------------------------------------------------------------ */

    public function test_filters_expose_the_vocabularies_a_filter_sheet_is_built_from(): void
    {
        $this->getJson('/api/v1/reports/filters', $this->admin())
            ->assertOk()
            ->assertJsonPath('data.tabs', self::ALL_TABS)
            ->assertJsonStructure([
                'data' => [
                    'tabs',
                    'dimensions',
                    'dimension_union',
                    'date_parameters',
                    'branches' => [['id', 'name']],
                    'academic_years' => [['id', 'name']],
                    'campaigns' => [['id', 'name', 'status']],
                    'branch_scope',
                ],
            ]);
    }

    /**
     * `dimensions` تغطي كل تبويب لا واحداً منها.
     *
     * الورقة تُفتح قبل أول طلب، فتبويب بلا بُعد مفتاح لا يُقرأ
     * منها أصلاً، والعميل يبني ورقةً لا تصفّي هذا التبويب.
     */
    public function test_every_tab_declares_its_own_dimensions(): void
    {
        $dimensions = $this->getJson('/api/v1/reports/filters', $this->admin())
            ->assertOk()
            ->json('data.dimensions');

        $this->assertSame(self::ALL_TABS, array_keys($dimensions));

        foreach (self::ALL_TABS as $tab) {
            $this->assertNotEmpty($dimensions[$tab], "التبويب {$tab} بلا أبعاد.");
        }
    }

    /**
     * الاتحاد محسوب من كل الأبعاد.
     *
     * أخذه من `overview` يعمل بالمصادفة اليوم (هو أوسع
     * تبويب)، ويكسر أول بُعد يُضاف لتبويب واحد: عندها تصبح
     * كل الأبعاد ناقصة، والعميل لا يجد فلتراً في تبويب فيه فعلاً.
     */
    public function test_the_dimension_union_covers_every_tab(): void
    {
        $data = $this->getJson('/api/v1/reports/filters', $this->admin())->assertOk()->json('data');

        $union = $data['dimension_union'];
        sort($union);

        $all = array_unique(array_merge(...array_values($data['dimensions'])));
        sort($all);

        $this->assertSame($all, $union);

        // وقائمة الاختيار تعرض أي بُعد تسمّيه النقاط.
        $this->assertContains('year', $union);
        $this->assertContains('campaign', $union);
    }

    public function test_filters_list_only_this_organizations_records(): void
    {
        $rival = $this->rivalTenant(['M08']);

        $data = $this->getJson('/api/v1/reports/filters', $this->admin())->assertOk()->json('data');

        $yearIds = array_column($data['academic_years'], 'id');
        $campaignIds = array_column($data['campaigns'], 'id');

        $branchIds = array_column($data['branches'], 'id');

        $this->assertNotContains($rival['branch']->id, $branchIds);
        $this->assertNotContains($rival['year']->id, $yearIds);

        $rivalCampaign = AdsCampaign::create([
            'organization_id' => $rival['org']->id,
            'name' => 'Rival Campaign',
            'status' => 'running',
        ]);

        $this->assertNotContains($rivalCampaign->id, $campaignIds);
    }

    /**
     * `campaigns` هنا و`campaignIds` في `index` يجب أن يتّفقا.
     *
     * القائمة أضيق من المُرشِّح — أو بحدّ أعلى — تجعل خياراً
     * يعرضه العميل مرفوضاً عنه عند أول طلب. والفحص على تبويب
     * يقبل `campaign`: تبويب `campaigns` لا يحمله أصلاً، فطلبُه
     * منه `filter_not_applicable` صحيح لا خلل.
     */
    public function test_every_listed_campaign_is_accepted_by_a_tab_that_filters_by_it(): void
    {
        $data = $this->getJson('/api/v1/reports/filters', $this->admin())->assertOk()->json('data');

        $ids = array_column($data['campaigns'], 'id');

        $this->assertNotEmpty($ids, 'البذور تُنشئ حملة واحدة على الأقل.');

        foreach ($ids as $id) {
            $this->getJson('/api/v1/reports?tab=overview&campaign='.$id, $this->admin())->assertOk();
        }
    }

/**
     * أكثر من خمسين حملة: حدٌّ على القائمة لا يظهر في أيّ اختبار
     * آخر، لأن البذور أصغر منه بكثير.
     *
     * `campaignIds` في `index` تقبل كل حملة بلا حدّ. فإن قُصَّت
     * قائمة الفلاتر عند 50، عرض العميل خياراً ثم رُفض عند أول طلب.
     * الفشل يظهر **عند العميل**، و`/reports/filters` يبدو سليماً —
     * لذلك يُفحص الطرف الأبعد: أقدم campaigns تُدرج وتُقبل.
     */
    public function test_a_campaign_past_any_list_cap_is_both_listed_and_accepted(): void
    {
        $org = $this->primaryOrg();

        for ($i = 0; $i < 60; $i++) {
            AdsCampaign::create([
                'organization_id' => $org->id,
                'name' => 'Bulk Campaign '.$i,
                'status' => 'running',
            ]);
        }

        $ids = array_column(
            $this->getJson('/api/v1/reports/filters', $this->admin())->assertOk()->json('data.campaigns'),
            'id',
        );

        $this->assertGreaterThan(
            50,
            count($ids),
            'A cap on the list would hide campaigns the report itself accepts.'
        );

        // الترتيب تنازلي بالمعرّف، فأحدث ما أُنشئ هو رأس القائمة.
        $newest = $ids[0];
        $this->getJson('/api/v1/reports?tab=overview&campaign='.$newest, $this->admin())
            ->assertOk();
    }

    /**
     * بُعد لا يحمله التبويب: `filter_not_applicable` لا 422 مبهمة.
     *
     * القيمة صحيحة داخل المؤسسة، لكن جدول `campaigns` لا يُصفَّى
     * بالحملة. الكود يفصل عمداً عن `invalid_filter`.
     */
    public function test_a_dimension_the_tab_does_not_carry_is_rejected_by_name(): void
    {
        $id = array_column(
            $this->getJson('/api/v1/reports/filters', $this->admin())->assertOk()->json('data.campaigns'),
            'id',
        )[0];

        $this->getJson('/api/v1/reports?tab=campaigns&campaign='.$id, $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', ErrorCode::FILTER_NOT_APPLICABLE)
            ->assertJsonPath('errors.0.field', 'campaign');
    }

    public function test_filters_require_the_screen_permission(): void
    {
        $user = $this->userWithPermissions([
            ['module' => 'M01', 'key' => 'm01.screen'],
        ]);

        $this->getJson('/api/v1/reports/filters', $this->tokenFor($user))
            ->assertForbidden()
            ->assertJsonPath('meta.required_permission', 'm08.screen');

        $this->getJson('/api/v1/reports/filters')->assertUnauthorized();
    }
}
