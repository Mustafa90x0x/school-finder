<?php

namespace Tests\Feature\M08;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Opportunity;
use App\Models\SavedReport;
use App\Services\Reports\ReportInsightService;
use App\Support\ReportFilter;
use Tests\Feature\Api\ApiTestCase;

/** M08 — شاشات التقارير الثماني على الويب (لوحة التصميم ص 45–52). */
class ReportScreensWebTest extends ApiTestCase
{
    private function hq(): Branch
    {
        return Branch::where('code', 'HQ')->firstOrFail();
    }

    private function nk(): Branch
    {
        return Branch::where('code', 'NK')->firstOrFail();
    }

    public function test_all_eight_screens_render_with_design_copy(): void
    {
        $admin = $this->primaryAdmin();
        $expect = [
            'overview' => ['ظهور الملف', 'الاتجاه الشهري', 'الأساس الزمني', 'حالة البيانات'],
            'funnel' => ['فرص مؤهلة أو أبعد', 'أين تتوقف الفرص', 'المسار المباشر', 'قياس الزمن'],
            'sources' => ['حسب المصدر', '[نموذج الإسناد المختار]', '[تُضبط في إعداد الإسناد]', 'جودة المصدر'],
            'team' => ['وسيط أول استجابة', 'توزيع زمن أول استجابة', 'عمل يحتاج معالجة'],
            'visits' => ['أثر الزيارة على المسار', 'الطلب على المواعيد', 'جودة التنفيذ'],
            'applications' => ['مدة كل خطوة', 'من القرار إلى التسجيل', 'أسباب عدم الاكتمال'],
            'capacity' => ['دليل الرسوم في هذا النطاق', 'أين تتاح السعة', 'حدود هذا التقرير'],
            'saved' => ['ما يُحفظ في التقرير', 'حفظ التقرير الحالي', 'استيراد إعداد'],
        ];

        foreach ($expect as $tab => $texts) {
            $res = $this->actingAs($admin)->get(route('reports.index', ['tab' => $tab]))->assertOk();
            foreach ($texts as $text) {
                $res->assertSee($text, false);
            }
        }
    }

    public function test_overview_counts_come_from_the_database(): void
    {
        $admin = $this->primaryAdmin();
        $f = ReportFilter::make($admin->organization_id, Branch::pluck('id')->all());
        $data = app(ReportInsightService::class)->overview($f);

        $this->assertSame(Opportunity::where('organization_id', $admin->organization_id)->count(), $data['metrics']['new_leads']);
        // لا مصدر لأحداث الظهور: «لم تصل» لا صفر.
        $this->assertNull($data['metrics']['impressions']);

        $this->actingAs($admin)->get(route('reports.index'))
            ->assertOk()->assertSee('لم تصل بعد');
    }

    public function test_branch_filter_narrows_and_out_of_scope_branch_is_rejected(): void
    {
        $user = $this->branchScopedUser([$this->hq()->id], ['m08.screen']);
        Opportunity::where('branch_id', $this->nk()->id)->exists() || $this->freshOpportunity(null, ['branch_id' => $this->nk()->id]);

        // فرع خارج النطاق ⇒ يُرفض ولا يوسّع.
        $this->actingAs($user)->get(route('reports.index', ['tab' => 'funnel', 'branch' => $this->nk()->id]))
            ->assertRedirect(route('reports.index', ['tab' => 'funnel']));

        $this->actingAs($user)->get(route('reports.index', ['tab' => 'funnel', 'branch' => $this->hq()->id]))->assertOk();
    }

    public function test_web_reports_respect_user_branch_scope(): void
    {
        $user = $this->branchScopedUser([$this->hq()->id], ['m08.screen']);
        $insights = app(ReportInsightService::class);
        $before = $insights->overview(\App\Support\ReportScreen::filter($user, \App\Support\ReportScreen::normalize($user, 'overview', [])))['metrics']['new_leads'];

        $this->freshOpportunity(null, ['branch_id' => $this->nk()->id, 'first_name' => 'OutOfScope']);

        $after = $insights->overview(\App\Support\ReportScreen::filter($user, \App\Support\ReportScreen::normalize($user, 'overview', [])))['metrics']['new_leads'];
        $this->assertSame($before, $after);
    }

    public function test_invalid_filters_are_refused(): void
    {
        $admin = $this->primaryAdmin();

        foreach ([['period' => 'forever'], ['year' => 999999], ['campaign' => 'abc'], ['period' => 'custom', 'from' => '2026-05-01', 'to' => '2026-01-01']] as $bad) {
            $this->actingAs($admin)->get(route('reports.index', ['tab' => 'overview'] + $bad))
                ->assertRedirect(route('reports.index', ['tab' => 'overview']))
                ->assertSessionHasErrors(null, null, 'm08');
        }

        $this->actingAs($admin)->get(route('reports.index', ['tab' => 'overview', 'period' => 'last_30']))->assertOk()->assertSee('آخر 30 يومًا');
    }

    public function test_team_screen_shows_only_own_row_without_admin_permission(): void
    {
        $user = $this->branchScopedUser([$this->hq()->id], ['m08.screen']);
        $this->actingAs($user)->get(route('reports.index', ['tab' => 'team']))
            ->assertOk()
            ->assertSee(__('m08.team.own_only'))
            ->assertDontSee('مدير القبول');

        $this->actingAs($this->primaryAdmin())->get(route('reports.index', ['tab' => 'team']))
            ->assertOk()->assertDontSee(__('m08.team.own_only'));
    }

    public function test_export_requires_export_permission_and_is_audited(): void
    {
        $viewer = $this->branchScopedUser([$this->hq()->id], ['m08.screen']);
        $this->actingAs($viewer)->get(route('reports.export', ['tab' => 'sources']))->assertForbidden();
        $this->actingAs($viewer)->get(route('reports.index', ['tab' => 'sources']))->assertSee(__('m08.why.no_export'));

        $admin = $this->primaryAdmin();
        $res = $this->actingAs($admin)->get(route('reports.export', ['tab' => 'funnel', 'period' => 'this_year']))->assertOk();
        $this->assertStringContainsString('text/csv', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('فرص تسجيل', $res->streamedContent());
        $this->assertTrue(AuditLog::where('action', 'report.exported')->where('user_id', $admin->id)->exists());
    }

    public function test_screen_without_m08_permission_is_denied(): void
    {
        $user = $this->branchScopedUser([$this->hq()->id], ['m02.screen']);
        $this->actingAs($user)->get(route('reports.index'))->assertForbidden();
        $this->actingAs($user)->post(route('reports.saved.store'), ['name' => 'x', 'tab' => 'overview', 'visibility' => 'private'])->assertForbidden();
    }

    /* ---------------- التقارير المحفوظة ---------------- */

    public function test_save_open_rename_share_and_delete_a_report(): void
    {
        $admin = $this->primaryAdmin();

        $this->actingAs($admin)->post(route('reports.saved.store'), [
            'name' => 'مسار فرع الرئيسي',
            'tab' => 'funnel',
            'visibility' => 'private',
            'filters' => ['branch' => $this->hq()->id, 'period' => 'last_90'],
        ])->assertRedirect(route('reports.index', ['tab' => 'saved']));

        $report = SavedReport::where('name', 'مسار فرع الرئيسي')->firstOrFail();
        $this->assertSame(['branch' => $this->hq()->id, 'period' => 'last_90'], array_intersect_key($report->filters, ['branch' => 1, 'period' => 1]));
        $this->assertTrue(AuditLog::where('action', 'report.saved')->where('entity_id', (string) $report->id)->exists());

        $this->actingAs($admin)->get(route('reports.index', ['tab' => 'saved']))->assertOk()->assertSee('مسار فرع الرئيسي');

        // فتح: يعيد الحساب بالمرشحات المحفوظة ويسجّل آخر تشغيل.
        $this->actingAs($admin)->get(route('reports.saved.open', $report->id))
            ->assertRedirect(route('reports.index', ['tab' => 'funnel', 'saved' => $report->id, 'branch' => $this->hq()->id, 'period' => 'last_90']));
        $this->assertNotNull($report->fresh()->last_run_at);

        $this->actingAs($admin)->patch(route('reports.saved.update', $report->id), ['name' => 'اسم جديد'])->assertRedirect();
        $this->actingAs($admin)->patch(route('reports.saved.update', $report->id), ['visibility' => 'team'])->assertRedirect();
        $this->assertSame(['اسم جديد', 'team'], [$report->fresh()->name, $report->fresh()->visibility]);

        $this->actingAs($admin)->get(route('reports.saved.export', $report->id))->assertOk();

        $this->actingAs($admin)->delete(route('reports.saved.destroy', $report->id))->assertRedirect();
        $this->assertNull(SavedReport::find($report->id));
        $this->assertTrue(AuditLog::where('action', 'report.deleted')->exists());
    }

    public function test_saved_report_validation(): void
    {
        $admin = $this->primaryAdmin();

        $this->actingAs($admin)->post(route('reports.saved.store'), ['name' => '', 'tab' => 'nope', 'visibility' => 'world'])
            ->assertSessionHasErrors(['name', 'tab', 'visibility'], null, 'm08');

        $this->actingAs($admin)->post(route('reports.saved.store'), ['name' => 'X', 'tab' => 'overview', 'visibility' => 'private', 'filters' => ['year' => 999999]])
            ->assertSessionHasErrors(['year'], null, 'm08');

        $this->actingAs($admin)->post(route('reports.saved.store'), ['name' => 'مكرر', 'tab' => 'overview', 'visibility' => 'private']);
        $this->actingAs($admin)->post(route('reports.saved.store'), ['name' => 'مكرر', 'tab' => 'funnel', 'visibility' => 'private'])
            ->assertSessionHasErrors(['name'], null, 'm08');
        $this->assertSame(1, SavedReport::where('name', 'مكرر')->count());
    }

    public function test_private_reports_are_invisible_and_shared_ones_read_only_for_others(): void
    {
        $admin = $this->primaryAdmin();
        $other = $this->branchScopedUser([$this->hq()->id], ['m08.screen']);

        $private = SavedReport::create(['organization_id' => $admin->organization_id, 'user_id' => $admin->id, 'name' => 'خاص', 'tab' => 'overview', 'filters' => [], 'visibility' => 'private']);
        $shared = SavedReport::create(['organization_id' => $admin->organization_id, 'user_id' => $admin->id, 'name' => 'مشترك', 'tab' => 'funnel', 'filters' => ['branch' => $this->nk()->id, 'period' => 'all'], 'visibility' => 'team']);

        $this->actingAs($other)->get(route('reports.saved.open', $private->id))->assertNotFound();
        $this->actingAs($other)->delete(route('reports.saved.destroy', $private->id))->assertNotFound();

        $this->actingAs($other)->get(route('reports.index', ['tab' => 'saved', 'segment' => 'team']))->assertOk()->assertSee('مشترك')->assertDontSee('>خاص<', false);

        // يفتح المشترك بصلاحياته هو: الفرع المحفوظ خارج نطاقه ⇒ لا بيانات ولا توسيع.
        $this->actingAs($other)->get(route('reports.index', ['tab' => 'funnel', 'saved' => $shared->id, 'branch' => $this->nk()->id]))
            ->assertRedirect(); // الفرع خارج النطاق يُرفض في الرابط المباشر.
        $filter = \App\Support\ReportScreen::filter($other, app(\App\Services\Reports\SavedReportService::class)->restore($shared));
        $this->assertSame([], $filter->branchIds);

        // ليس المالك ⇒ لا تعديل ولا حذف.
        $this->actingAs($other)->patch(route('reports.saved.update', $shared->id), ['name' => 'سرقة'])->assertForbidden();
        $this->actingAs($other)->delete(route('reports.saved.destroy', $shared->id))->assertForbidden();
        $this->assertSame('مشترك', $shared->fresh()->name);
    }

    public function test_other_organization_cannot_see_reports(): void
    {
        $rival = $this->rivalTenant(['M08']);
        $admin = $this->primaryAdmin();
        $report = SavedReport::create(['organization_id' => $admin->organization_id, 'user_id' => $admin->id, 'name' => 'مشترك', 'tab' => 'overview', 'filters' => [], 'visibility' => 'team']);

        $this->actingAs($rival['user'])->get(route('reports.saved.open', $report->id))->assertNotFound();
        $this->actingAs($rival['user'])->get(route('reports.saved.export', $report->id))->assertNotFound();
    }
}
