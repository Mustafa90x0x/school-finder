<?php

namespace Tests\Feature\Api;

use App\Models\Branch;
use App\Models\Capacity;
use App\Models\Opportunity;
use App\Services\PermissionScopeService;
use App\Services\ReportService;
use App\Support\ReportFilter;

/**
 * نطاق الفروع في تقارير M08.
 *
 * التقارير كانت الموديول الوحيد الذي لا يطبّق النطاق: كل
 * ReportService يقبل int $orgId فقط، فمستخدم نطاقه فرع واحد قرأ
 * تجميعات المؤسسة كاملة — سلسلة أرقام عن فروع لا يملكها. وبقية
 * الموديولات تمرّ على scopedQuery، فكان الفارق في القاعدة لا في
 * القصد.
 *
 * طريقة الفحص هنا قبل/بعد لا أرقام مطلقة: البذور تنشئ صفوفاً في
 * الفرعين، فالرقم الثابت يكسر الاختبار بتغيير البذور لا بتغيير
 * الشيفرة. فنقيس أثر صفّ واحد نضيفه خارج النطاق: إن لم يتغير رقمٌ
 * واحد فالتصفية تعمل، وهذا هو المطلوب إثباته.
 *
 * والحالة الثانية — النطاق الفارغ — هي التي تُخطئ فيها التطبيقات
 * الشائعة: whereIn بمعرّفات فارغة لا يبالي بجملة، فلا يبقى سواها
 * 1 = 0.
 */
class ReportBranchScopeTest extends ApiTestCase
{
    /** @var array<int, string> */
    private const SCREEN = ['m08.screen'];

    /* ------------------------------------------------------------------ */
    /* النطاق الجزئي: صفّ خارج النطاق لا يحرّك رقماً */
    /* ------------------------------------------------------------------ */

    public function test_opportunity_backed_tabs_ignore_records_outside_the_scope(): void
    {
        $hq = $this->branchByCode('HQ');
        $nk = $this->branchByCode('NK');

        $user = $this->branchScopedUser([$hq->id], self::SCREEN);
        $headers = $this->tokenFor($user);

        $before = $this->snapshot($headers);

        // كل صفّ يُضاف إلى فرعٍ لا يملكه المستخدم.
        $this->freshOpportunity(null, ['branch_id' => $nk->id, 'status' => 'enrolled', 'first_name' => 'OutOfScopeEnrolled']);
        $this->freshOpportunity(null, ['branch_id' => $nk->id, 'status' => 'applied', 'first_name' => 'OutOfScopeApplied']);
        $this->freshOpportunity(null, ['branch_id' => $nk->id, 'status' => 'rejected', 'first_name' => 'OutOfScopeRejected']);

        $after = $this->snapshot($headers);

        $this->assertSame($before, $after, 'صفوف خارج نطاق الفروع حرّكت أرقام تقارير المستخدم');
    }

    public function test_visit_and_application_tabs_ignore_records_outside_the_scope(): void
    {
        $hq = $this->branchByCode('HQ');
        $nk = $this->branchByCode('NK');

        $user = $this->branchScopedUser([$hq->id], self::SCREEN);
        $headers = $this->tokenFor($user);

        $before = [
            'visits' => $this->getJson('/api/v1/reports?tab=visits', $headers)->json('data'),
            'applications' => $this->getJson('/api/v1/reports?tab=applications', $headers)->json('data'),
        ];

        // زيارة على فرصة في فرعٍ آخر: لا visit_id خاص بها، لكن
        // visit.branch_id يتبع فرع الفرصة.
        $this->visit([], ['branch_id' => $nk->id, 'first_name' => 'VisitOutOfScope']);

        $after = [
            'visits' => $this->getJson('/api/v1/reports?tab=visits', $headers)->json('data'),
            'applications' => $this->getJson('/api/v1/reports?tab=applications', $headers)->json('data'),
        ];

        $this->assertSame($before['visits'], $after['visits'], 'زيارة خارج النطاق غيّرت تقرير الزيارات');
        $this->assertSame($before['applications'], $after['applications'], 'صفّ خارج النطاق غيّر تقرير الطلبات');
    }

    public function test_the_capacity_tab_ignores_capacities_of_branches_outside_the_scope(): void
    {
        $hq = $this->branchByCode('HQ');
        $nk = $this->branchByCode('NK');

        $user = $this->branchScopedUser([$hq->id], self::SCREEN);
        $headers = $this->tokenFor($user);

        $before = $this->getJson('/api/v1/reports?tab=capacity', $headers)->json('data');

        Capacity::create([
            'organization_id' => $this->primaryOrg()->id,
            'branch_id' => $nk->id,
            'academic_year_id' => $this->year()->id,
            'grade' => 'grade-out-of-scope',
            'approved' => 42,
            'status' => 'active',
        ]);

        $after = $this->getJson('/api/v1/reports?tab=capacity', $headers)->json('data');

        $this->assertSame($before, $after, 'سعة فرع خارج النطاق ظهرت في تقرير المقاعد');
    }

    public function test_campaign_attribution_counts_ignore_opportunities_outside_the_scope(): void
    {
        $hq = $this->branchByCode('HQ');
        $nk = $this->branchByCode('NK');

        $user = $this->branchScopedUser([$hq->id], self::SCREEN);
        $headers = $this->tokenFor($user);

        $before = $this->getJson('/api/v1/reports?tab=campaigns', $headers)->json('data');

        // فرصة غير منسوبة في فرعٍ آخر: ترفع «غير المنسوب» إن
        // أُهمل النطاق.
        $this->freshOpportunity(null, ['branch_id' => $nk->id, 'first_name' => 'UnattributedOutOfScope']);

        $after = $this->getJson('/api/v1/reports?tab=campaigns', $headers)->json('data');

        $this->assertSame($before, $after, 'صفّ غير منسوب خارج النطاق غيّر تقرير الحملات');
    }

    /* ------------------------------------------------------------------ */
    /* النطاق الفارغ: لا شيء، لا «كل شيء» */
    /* ------------------------------------------------------------------ */

    public function test_a_user_with_no_branch_sees_zeros_not_the_whole_organization(): void
    {
        $this->freshOpportunity(null, [
            'branch_id' => $this->branchByCode('HQ')->id,
            'first_name' => 'VisibleElsewhere',
        ]);

        // branch_scope = [] لا branch_scope = null: الفارغ «لا شيء»،
        // و null «كل شيء». الخلط بينهما يعطي عكس النتيجة تماماً.
        $user = $this->branchScopedUser([], self::SCREEN);
        $headers = $this->tokenFor($user);

        $overview = $this->getJson('/api/v1/reports?tab=overview', $headers)
            ->assertOk()
            ->assertJsonPath('meta.branch_scope', [])
            ->json('data');

        $this->assertSame(0, $overview['leads'], 'مستخدم بلا فروع رأى فرص المؤسسة');
        $this->assertSame(0, $overview['pipeline']);
        $this->assertSame(0, $overview['applied']);
        $this->assertSame(0, $overview['enrolled']);
        $this->assertSame(0, $overview['visits_scheduled']);
        $this->assertSame(0, $overview['visits_completed']);

        foreach (['funnel', 'opportunities', 'sources', 'applications', 'visits', 'capacity', 'campaigns'] as $tab) {
            $body = (string) json_encode(
                $this->getJson("/api/v1/reports?tab={$tab}", $headers)->assertOk()->json('data'),
                JSON_UNESCAPED_UNICODE,
            );

            $this->assertStringNotContainsString(
                'VisibleElsewhere',
                $body,
                "tab={$tab} كشف بيانات لمستخدم لا يملك أي فرع",
            );
        }
    }

    public function test_has_data_is_false_when_the_scope_hides_everything(): void
    {
        $this->freshOpportunity(null, [
            'branch_id' => $this->branchByCode('HQ')->id,
            'first_name' => 'Present',
        ]);

        $user = $this->branchScopedUser([], self::SCREEN);

        // العدّاد صفر لكن has_data يجب أن يقول ذلك للعميل.
        // active_campaigns عدّاد مؤسسي غير مقيّد، فلو حُسب هنا
        // لأعلن «فيه بيانات» لمستخدم لا يرى شيئاً.
        $this->getJson('/api/v1/reports?tab=overview', $this->tokenFor($user))
            ->assertOk()
            ->assertJsonPath('meta.has_data', false);
    }

    /* ------------------------------------------------------------------ */
    /* حراسة: التغطية الكاملة لا تفقد شيئاً */
    /* ------------------------------------------------------------------ */

    public function test_a_user_covering_every_branch_still_sees_every_record(): void
    {
        $before = $this->getJson('/api/v1/reports?tab=overview', $this->admin())->json('data');

        $this->freshOpportunity(null, ['branch_id' => $this->branchByCode('NK')->id, 'first_name' => 'Counted']);

        $user = $this->branchScopedUser($this->branchIds(), self::SCREEN);

        $after = $this->getJson('/api/v1/reports?tab=overview', $this->tokenFor($user))->json('data');

        $this->assertSame($before['leads'] + 1, $after['leads'], 'التغطية الكاملة أزاحت رقماً');
        $this->assertSame(
            Opportunity::where('organization_id', $this->primaryOrg()->id)->count(),
            $after['leads'],
        );
    }

    /**
     * لوحة الويب تطلب «كل شيء» عبر everything()، وتغطية كل الفروع
     * صراحةً يجب أن تعطي الرقم نفسه. اختلافٌ بينهما يعني أن أحدهما
     * لم يعد يصف ما يعرضه.
     */
    public function test_everything_and_explicit_full_coverage_agree(): void
    {
        $orgId = $this->primaryOrg()->id;
        $reports = app(ReportService::class);

        $wide = $reports->overview(ReportFilter::everything($orgId));
        $all = $reports->overview(ReportFilter::make($orgId, $this->branchIds()));

        $this->assertSame(
            $wide['leads'],
            $all['leads'],
            'التغطية الصريحة غيّرت الرقم عن «كل شيء»',
        );

        $this->assertTrue(PermissionScopeService::coversAllBranches($this->primaryAdmin(), $orgId));
    }

    public function test_an_empty_scope_never_widens_through_the_filter(): void
    {
        $orgId = $this->primaryOrg()->id;
        $reports = app(ReportService::class);

        $this->freshOpportunity(null, ['branch_id' => $this->branchByCode('HQ')->id]);

        $nothing = $reports->overview(ReportFilter::make($orgId, []));

        $this->assertSame(0, $nothing['leads'], 'نطاق فارغ عبر المرشِّح صار كل شيء');
    }

    /* ------------------------------------------------------------------ */

    /**
     * الأرقام الثمانية المستخرجة من التبويبات المعتمدة على الفرص.
     *
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    private function snapshot(array $headers): array
    {
        $out = [];

        foreach (['overview', 'funnel', 'opportunities', 'sources'] as $tab) {
            $data = $this->getJson("/api/v1/reports?tab={$tab}", $headers)
                ->assertOk()
                ->json('data');

            $out[$tab] = $tab === 'opportunities'
                ? collect($data['matrix'])->pluck('count')->all()
                : $data;
        }

        return $out;
    }

    /** @return array<int, int> */
    private function branchIds(): array
    {
        return Branch::where('organization_id', $this->primaryOrg()->id)
            ->pluck('id')
            ->map('intval')
            ->all();
    }

    private function branchByCode(string $code): Branch
    {
        return Branch::where('organization_id', $this->primaryOrg()->id)
            ->where('code', $code)
            ->firstOrFail();
    }
}
