<?php

namespace App\Support\M01M02;

use App\Models\AcademicYear;
use App\Services\ReportService;
use App\Support\ReportFilter;
use Illuminate\Http\Request;

/**
 * مرشحات «نتائج الحملات» (لوحة التصميم ص 70). ما يُطبَّق فعلًا:
 *  - الفرع · العام · الفترة ⇐ ReportFilter (نطاق الفرص المحتسبة نفسها).
 *  - الحملة · الباقة · النتيجة المطلوبة · حالة التشغيل ⇐ تضييق صفوف الحملات، والإجمالي يُعاد حسابه من الصفوف الظاهرة.
 * «النوع» و«المصدر» و«المرحلة» و«نموذج الإسناد» لا يُرشَّح بها: لا حقل نوع للحملة، والمصدر/المرحلة
 * خصائص الفرصة لا الحملة، والنموذج قرار معلّق — تُعرض معطّلة بسببها.
 */
final class CampaignResultsFilter
{
    public const KEYS = ['campaign', 'package', 'goal', 'run_status', 'branch', 'year', 'period'];

    /** @param  array<int, int>  $branchIds */
    public static function apply(ReportService $reports, Request $request, int $orgId, array $branchIds): array
    {
        $branch = $request->integer('branch') ?: null;
        $scope = ($branch !== null && in_array($branch, $branchIds, true)) ? [$branch] : $branchIds;
        $year = $request->integer('year') ?: null;
        if ($year !== null && ! AcademicYear::where('organization_id', $orgId)->whereKey($year)->exists()) {
            $year = null;
        }
        $since = Periods::since($request->query('period'));

        $results = $reports->campaignResults(ReportFilter::make($orgId, $scope, $since, $since ? now() : null, $year));

        $campaign = $request->integer('campaign') ?: null;
        $package = $request->query('package');
        $outcome = $request->query('goal');
        $status = $request->query('run_status');

        $rows = collect($results['rows'])
            ->when($campaign, fn ($c) => $c->where('id', $campaign))
            ->when(is_string($package) && $package !== '', fn ($c) => $c->where('package', $package))
            ->when(is_string($outcome) && $outcome !== '', fn ($c) => $c->where('outcome', $outcome))
            ->when(is_string($status) && $status !== '', fn ($c) => $c->where('status', $status))
            ->values();

        if ($rows->count() !== count($results['rows'])) {
            $sum = fn (string $key) => (int) $rows->sum($key);
            $results['totals'] = ['campaigns' => $rows->count()] + collect(['leads', 'qualified', 'visits_booked', 'visits_done', 'drafts', 'submitted', 'accepted', 'enrolled', 'overdue'])
                ->mapWithKeys(fn ($k) => [$k => $sum($k)])->all();
        }
        $results['rows'] = $rows->all();
        $results['all_rows_count'] = $results['totals']['campaigns'];

        return $results;
    }
}
