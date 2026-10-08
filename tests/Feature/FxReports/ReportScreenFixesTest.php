<?php

namespace Tests\Feature\FxReports;

use App\Models\AcademicYear;
use App\Models\AdsCampaign;
use App\Models\Branch;
use App\Models\FeeSchedule;
use App\Models\FeeScheduleAmount;
use App\Models\FeeScheduleItem;
use App\Services\Reports\ReportInsightService as RI;
use App\Support\ReportFilter;
use Tests\Feature\Api\ApiTestCase;

/** إصلاحات مراجعة شاشات التقارير (ص 46–52). */
class ReportScreenFixesTest extends ApiTestCase
{
    public function test_days_use_correct_arabic_number_agreement(): void
    {
        $d = fn (int $days) => RI::formatDays($days * 86400);

        $this->assertSame('أقل من يوم', RI::formatDays(3600));
        $this->assertSame('أقل من يوم', RI::formatDays(0));
        $this->assertSame('يوم واحد', $d(1));
        $this->assertSame('يومان', $d(2));
        $this->assertSame('3 أيام', $d(3));
        $this->assertSame('10 أيام', $d(10));
        $this->assertSame('11 يومًا', $d(11));
        $this->assertSame('20 يومًا', $d(20));
        $this->assertSame('100 يوم', $d(100));
        $this->assertSame('103 أيام', $d(103));
        $this->assertSame('—', RI::formatDays(null));
    }

    public function test_response_time_uses_design_hours_minutes_and_days_in_words(): void
    {
        $this->assertSame('2 س 40 د', RI::formatHm(2 * 3600 + 40 * 60));
        $this->assertSame('40 د', RI::formatHm(40 * 60));
        $this->assertSame('9 أيام', RI::formatHm(9 * 86400));
        $this->assertSame('يومان و5 س', RI::formatHm(2 * 86400 + 5 * 3600));
        $this->assertSame('—', RI::formatHm(null));
    }

    public function test_team_limits_card_shows_arabic_permission_name_not_raw_key(): void
    {
        $this->actingAs($this->primaryAdmin())->get(route('reports.index', ['tab' => 'team']))
            ->assertOk()
            ->assertDontSee('m09.members.manage')
            ->assertSee('«إدارة أعضاء الفريق»', false)
            ->assertDontSee(' ي ', false);
    }

    public function test_campaign_table_shows_package_and_cost_columns(): void
    {
        $admin = $this->primaryAdmin();
        $campaign = AdsCampaign::create([
            'organization_id' => $admin->organization_id, 'name' => 'حملة اختبار الباقة', 'status' => 'active', 'package' => 'growth',
        ]);

        $f = ReportFilter::make($admin->organization_id, null);
        $row = collect(app(RI::class)->sources($f)['campaigns'])->firstWhere('id', $campaign->id);
        $this->assertSame($campaign->package, $row['package']);
        $this->assertSame(__('messages.campaigns.packages.'.$campaign->package.'.name'), $row['package_label']);

        $this->actingAs($admin)->get(route('reports.index', ['tab' => 'sources']))
            ->assertOk()
            ->assertSeeInOrder(['حسب الحملة', 'الباقة', 'فرص', 'تكلفة الفرصة', 'فرصة ← طلب'], false)
            ->assertSee($row['package_label']);
    }

    public function test_saved_screen_shows_visible_reason_for_disabled_import_and_schedule(): void
    {
        $this->actingAs($this->primaryAdmin())->get(route('reports.index', ['tab' => 'saved']))
            ->assertOk()
            ->assertSee('id="m08-why-import"', false)
            ->assertSee(__('m08.saved.why_import'))
            ->assertSee(__('m08.saved.why_schedule'));
    }

    public function test_fee_table_reads_periodicity_from_approved_fee_schedule(): void
    {
        $admin = $this->primaryAdmin();
        $org = $admin->organization_id;
        $year = AcademicYear::where('organization_id', $org)->where('is_current', true)->firstOrFail();
        $schedule = FeeSchedule::where('organization_id', $org)->where('academic_year_id', $year->id)
            ->where('status', 'approved')->firstOrFail();

        $f = ReportFilter::make($org, null);
        $data = app(RI::class)->seats($f)['fee_schedule'];
        $this->assertNotNull($data);
        $items = collect($data['items']);
        $this->assertSame($schedule->items()->count(), $items->count());
        $this->assertEqualsCanonicalizing(
            $schedule->items()->pluck('periodicity')->unique()->values()->all(),
            $items->pluck('periodicity')->unique()->values()->all(),
        );

        $this->actingAs($admin)->get(route('reports.index', ['tab' => 'capacity']))
            ->assertOk()
            ->assertSeeInOrder(['البند', 'المبلغ', 'الدورية', 'النطاق'], false)
            ->assertSee('مرة واحدة')
            ->assertSee('سنوي');
    }

    public function test_per_grade_fee_range_stays_inside_branch_scope(): void
    {
        $admin = $this->primaryAdmin();
        $org = $admin->organization_id;
        $year = AcademicYear::where('organization_id', $org)->where('is_current', true)->firstOrFail();
        $schedule = FeeSchedule::where('organization_id', $org)->where('academic_year_id', $year->id)
            ->where('status', 'approved')->firstOrFail();
        [$a, $b] = Branch::where('organization_id', $org)->orderBy('id')->take(2)->get()->all();

        $item = FeeScheduleItem::create([
            'fee_schedule_id' => $schedule->id, 'organization_id' => $org, 'name' => 'بند اختبار النطاق',
            'amount' => null, 'periodicity' => 'term', 'scope' => 'per_branch_grade', 'sort' => 99,
        ]);
        FeeScheduleAmount::create(['fee_schedule_item_id' => $item->id, 'branch_id' => $a->id, 'grade' => 'KG1', 'amount' => 1000]);
        FeeScheduleAmount::create(['fee_schedule_item_id' => $item->id, 'branch_id' => $b->id, 'grade' => 'KG1', 'amount' => 9000]);

        $row = fn (?array $branches) => collect(app(RI::class)->seats(ReportFilter::make($org, $branches))['fee_schedule']['items'])
            ->firstWhere('name', 'بند اختبار النطاق');

        $this->assertSame([1000.0, 9000.0], [$row(null)['amount_min'], $row(null)['amount_max']]);
        $this->assertSame([1000.0, 1000.0], [$row([$a->id])['amount_min'], $row([$a->id])['amount_max']]);
        $this->assertSame('فصلي', $row([$a->id])['periodicity_label']);
    }

    public function test_fee_table_falls_back_to_kind_column_without_approved_schedule(): void
    {
        $admin = $this->primaryAdmin();
        FeeSchedule::where('organization_id', $admin->organization_id)->update(['status' => 'draft']);

        $this->assertNull(app(RI::class)->seats(ReportFilter::make($admin->organization_id, null))['fee_schedule']);

        $this->actingAs($admin)->get(route('reports.index', ['tab' => 'capacity']))
            ->assertOk()
            ->assertSee(__('m08.seats.fees_hint'))
            ->assertDontSee('الدورية');
    }

    public function test_report_open_buttons_are_full_width(): void
    {
        $this->actingAs($this->primaryAdmin())->get(route('reports.index', ['tab' => 'capacity']))
            ->assertOk()
            ->assertSee('class="sf-btn sf-btn-secondary w-full mt-3">'.__('m08.seats.open_matrix'), false);
    }
}
