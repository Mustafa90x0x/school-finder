<?php

namespace Tests\Feature\Fx3Misc;

use App\Models\Application;
use App\Models\Capacity;
use App\Models\DeliveryLog;
use App\Models\ReadinessPreflightRun;
use App\Models\Visit;
use App\Services\CommsService;
use App\Services\Reports\ReportInsightService;
use App\Services\SeatScreenService;
use App\Support\ReportFilter;
use Tests\Feature\m09m10\M09M10TestCase;

/** إصلاحات الجولة الثالثة: ص 46/49 · 51 · 60 · 78 · 80. */
class RoundThreeFixesTest extends M09M10TestCase
{
    private function app_(int $opportunityId, string $createdAt): Application
    {
        $opp = \App\Models\Opportunity::findOrFail($opportunityId);
        $a = Application::create([
            'organization_id' => $opp->organization_id, 'opportunity_id' => $opp->id,
            'academic_year_id' => $opp->academic_year_id, 'branch_id' => $opp->branch_id,
            'grade' => $opp->grade, 'status' => 'draft', 'first_name' => 'Fx3', 'phone' => $opp->phone,
        ]);
        $a->forceFill(['created_at' => $createdAt])->save();

        return $a;
    }

    /* ---------- ص 46 / 49: المسار المباشر = أثر الزيارة ---------- */

    public function test_funnel_direct_path_and_visit_impact_share_one_calculation(): void
    {
        $orgId = $this->primaryOrg()->id;

        // زارت ثم قدّمت · قدّمت ثم زارت (الحالة التي تباعدت فيها الشاشتان) · قدّمت بلا زيارة · زارت بلا تقديم.
        [, $visitedThenApplied] = $this->visit(['status' => 'completed', 'result' => 'attended', 'scheduled_at' => now()->subDays(3)]);
        $this->app_($visitedThenApplied->id, now()->subDays(2)->toDateTimeString());
        [, $appliedThenVisited] = $this->visit(['status' => 'completed', 'result' => 'attended', 'scheduled_at' => now()->subDay()]);
        $this->app_($appliedThenVisited->id, now()->subDays(2)->toDateTimeString());
        $this->app_($this->freshOpportunity()->id, now()->subDay()->toDateTimeString());
        $this->visit(['status' => 'completed', 'result' => 'attended', 'scheduled_at' => now()->subDay()]);

        $ri = app(ReportInsightService::class);
        foreach ([ReportFilter::make($orgId, null), ReportFilter::make($orgId, null, now()->subDays(1)->startOfDay(), now()->endOfDay())] as $f) {
            $funnel = $ri->funnel($f);
            $impact = $ri->visits($f)['impact'];
            $started = collect($funnel['steps'])->firstWhere('key', 'started')['count'];

            $this->assertSame($impact['visited_applied'], $funnel['direct']['after_visit']);
            $this->assertSame($impact['not_visited_applied'], $funnel['direct']['without_visit']);
            $this->assertSame($started, $funnel['direct']['after_visit'] + $funnel['direct']['without_visit']);
            $this->assertSame($funnel['direct']['started'], $started);
        }

        $split = $ri->visitPathSplit(ReportFilter::make($orgId, null));
        $this->assertGreaterThanOrEqual(2, $split['visited_applied'], 'applied-then-visited counts as visited too');
    }

    /* ---------- ص 51: الإشغال حسب الصف بترتيب المرحلة ثم الصف ---------- */

    public function test_seat_report_rows_follow_stage_then_grade_order(): void
    {
        $org = $this->primaryOrg();
        $mk = fn (string $grade, ?string $stage) => Capacity::create([
            'organization_id' => $org->id, 'branch_id' => $this->branch()->id, 'academic_year_id' => $this->year()->id,
            'grade' => $grade, 'stage' => $stage, 'approved' => 10, 'status' => 'active',
        ]);
        $mk('الثالث فكس', 'secondary');
        $mk('الثاني فكس', 'secondary');
        $mk('الأول فكس', 'secondary');
        $mk('KG2 فكس', 'kg');
        $mk('KG1 فكس', 'kg');

        $rows = app(ReportInsightService::class)->seats(ReportFilter::make($org->id, null))['rows'];
        $mine = collect($rows)->pluck('grade')->filter(fn ($g) => str_contains($g, 'فكس'))->values()->all();
        $this->assertSame(['KG1 فكس', 'KG2 فكس', 'الأول فكس', 'الثاني فكس', 'الثالث فكس'], $mine);

        // كل الصفوف مرتبة بالمفتاح المشترك مع مصفوفة المقاعد.
        $stages = Capacity::where('organization_id', $org->id)->pluck('stage', 'grade');
        $keys = collect($rows)->map(fn ($r) => SeatScreenService::gradeSortKey($stages[$r['grade']] ?? null, $r['grade']))->all();
        $sorted = $keys;
        usort($sorted, fn ($a, $b) => $a <=> $b);
        $this->assertSame($sorted, $keys);

        $this->assertSame(11, SeatScreenService::gradeOrdinal('الحادي عشر'));
        $this->assertSame(2, SeatScreenService::gradeOrdinal('الثاني الثانوي'));
        $this->assertSame(3, SeatScreenService::gradeOrdinal('الثالث المتوسط'));
    }

    /* ---------- ص 60: سبب تعطيل «تنزيل» ظاهر مرة واحدة ---------- */

    public function test_invoice_download_reason_is_visible_once_and_linked(): void
    {
        config(['m09m10.billing.invoice_pdf' => false]);
        $html = $this->actingAs($this->superAdmin())->get(route('subscription.index', ['tab' => 'invoices']))
            ->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'id="m10-pdf-reason"'));
        // السطر الظاهر مرة واحدة (لا نسخة sr-only لكل صف).
        $this->assertSame(1, substr_count($html, e(__('messages.ui.blocked_prefix').' — '.__('m09m10.invoices.download'))));
        $this->assertMatchesRegularExpression('/<p id="m10-pdf-reason" class="(?![^"]*sr-only)[^"]*">/', $html);
        $this->assertGreaterThan(0, substr_count($html, 'aria-describedby="m10-pdf-reason"'));
    }

    /* ---------- ص 78: ترتيب السجل بوقت الإرسال وأسباب الفشل = مؤشر «فشلت» ---------- */

    public function test_delivery_log_is_sorted_by_send_time_desc(): void
    {
        $org = $this->primaryOrg()->id;
        DeliveryLog::query()->where('organization_id', $org)->delete();
        $mk = fn (string $recipient, $sentAt) => DeliveryLog::create([
            'organization_id' => $org, 'channel' => 'sms', 'recipient' => $recipient,
            'direction' => 'out', 'status' => 'sent', 'transport' => 'manual', 'sent_at' => $sentAt,
        ]);
        $mk('0100-TODAY-EARLY', now()->setTime(6, 21));
        $mk('0100-YESTERDAY', now()->subDay()->setTime(20, 0));
        $mk('0100-TODAY-LATE', now()->setTime(8, 41));

        $order = CommsService::orderBySendTime(CommsService::scopedDeliveries($this->primaryAdmin()))->pluck('recipient')->all();
        $this->assertSame(['0100-TODAY-LATE', '0100-TODAY-EARLY', '0100-YESTERDAY'], $order);

        $this->actingAs($this->primaryAdmin())->get(route('communications.index', ['tab' => 'deliveries']))
            ->assertOk()->assertSeeInOrder(['0100-TODAY-LATE', '0100-TODAY-EARLY', '0100-YESTERDAY']);
    }

    public function test_failure_reasons_sum_to_failed_kpi_with_other_row(): void
    {
        $org = $this->primaryOrg()->id;
        DeliveryLog::query()->where('organization_id', $org)->delete();
        foreach (['invalid_recipient', 'outside_window', null] as $i => $reason) {
            DeliveryLog::create([
                'organization_id' => $org, 'channel' => 'sms', 'recipient' => '0100'.$i,
                'direction' => 'out', 'status' => 'failed', 'failure_reason' => $reason, 'transport' => 'manual', 'sent_at' => now(),
            ]);
        }

        $summary = CommsService::summary(CommsService::scopedDeliveries($this->primaryAdmin()));
        $this->assertSame(3, $summary['failed']);
        $this->assertSame($summary['failed'], array_sum($summary['reasons']));
        $this->assertSame(1, $summary['reasons']['other']);

        $this->actingAs($this->primaryAdmin())->get(route('communications.index', ['tab' => 'deliveries']))
            ->assertOk()
            ->assertSeeInOrder([__('m12.log.reasons_title'), __('m12.log.reasons.recipient_opted_out'), __('m12.log.reasons_other_row'), __('m12.log.reasons_note')]);
    }

    /* ---------- ص 80: نص حالة المنع حين يوجد حاجب ---------- */

    public function test_preflight_side_card_shows_blocked_copy_when_blockers_exist(): void
    {
        $this->actingAs($this->primaryAdmin());
        $this->post(route('settings.readiness.preflight.run'));
        $run = ReadinessPreflightRun::firstOrFail();
        $this->assertGreaterThan(0, $run->blockers);

        $this->get(route('settings.readiness.index', ['tab' => 'preflight']))
            ->assertOk()
            ->assertSee(trans_choice('m12.preflight.ack_blocked_open_body', $run->blockers, ['count' => $run->blockers]))
            ->assertDontSee(__('m12.preflight.ack_blocked_body'));
    }
}
