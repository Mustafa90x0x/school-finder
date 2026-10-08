<?php

namespace App\Services\Reports;

use App\Models\User;
use App\Services\AuditLogService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * تنزيل شاشة تقرير CSV — «ما تراه فقط»: الأرقام نفسها التي حسبتها الشاشة بنطاق
 * من ينزّل وبمرشحاته. الإذن مستقل (m08.export) ويُفحص في المتحكم، وكل تنزيل يُقيَّد
 * في سجل التدقيق.
 */
class ReportExportService
{
    public function __construct(private readonly AuditLogService $audit) {}

    /**
     * @param  array<string, mixed>  $data  ناتج ReportInsightService للشاشة.
     * @param  array<string, mixed>  $filters  المرشحات المطبَّعة.
     */
    public function download(User $user, string $tab, array $data, array $filters, ?int $savedId = null): StreamedResponse
    {
        [$headers, $rows] = $this->table($tab, $data);

        $this->audit->log('report.exported', 'M08', null, null, null, [
            'tab' => $tab,
            'filters' => $filters,
            'rows' => count($rows),
            'saved_report_id' => $savedId,
            'format' => 'csv',
        ], $user->id, $user->organization_id);

        $name = 'report-'.$tab.'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM ليفتحه Excel بالعربية صحيحًا
            fputcsv($out, $headers);
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($v) => $v === null ? '' : $v, $row));
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{0: array<int, string>, 1: array<int, array<int, mixed>>}
     */
    public function table(string $tab, array $data): array
    {
        $t = fn (string $k) => __('m08.'.$k);

        return match ($tab) {
            'overview' => [
                [$t('funnel.cols.step'), $t('funnel.cols.count')],
                collect(['impressions', 'sessions', 'new_leads', 'submitted', 'accepted', 'enrolled'])
                    ->map(fn ($k) => [$t('overview.'.$k), $data['metrics'][$k] ?? $t('states.not_connected')])
                    ->merge(collect($data['trend'])->map(fn ($m) => [
                        $m['month'], $t('overview.legend_leads').' '.$m['leads'].' / '.$t('overview.legend_submitted').' '.$m['submitted'].' / '.$t('overview.legend_enrolled').' '.$m['enrolled'],
                    ]))->all(),
            ],
            'funnel' => [
                [$t('funnel.cols.step'), $t('funnel.cols.count'), $t('funnel.cols.pct'), $t('funnel.cols.time')],
                collect($data['steps'])->map(fn ($s) => [
                    __('m08.funnel.steps.'.$s['key'])[0],
                    $s['count'] ?? $t('states.not_connected'),
                    $s['pct'] === null ? '' : $s['pct'].'%',
                    $s['median'] === null ? '' : ReportInsightService::formatDays($s['median']),
                ])->all(),
            ],
            'sources' => [
                array_values(__('m08.sources.cols')),
                collect($data['rows'])->map(fn ($r) => [
                    $r['label'],
                    $r['funded'] ? $t('sources.funded') : $t('sources.unfunded'),
                    $r['leads'], $r['submitted'], $r['enrolled'],
                    $r['funded'] ? $t('sources.cost_pending') : '',
                    $r['conversion'] === null ? '' : $r['conversion'].'%',
                ])->all(),
            ],
            'team' => [
                array_values(__('m08.team.cols')),
                collect($data['rows'])->map(fn ($r) => [
                    $r['name'], $r['branch'], $r['workload'], ReportInsightService::formatHm($r['median_response']),
                    $r['unassigned'], $r['overdue'], $r['done'],
                ])->when($data['unassigned'], fn ($c) => $c->push([
                    $t('team.unassigned'), '', $data['unassigned']['workload'], '', $data['unassigned']['unassigned'], '', '',
                ]))->all(),
            ],
            'visits' => [
                [$t('funnel.cols.step'), $t('funnel.cols.count')],
                collect($data['counts'])->map(fn ($n, $k) => [__('m08.visits.statuses.'.$k), $n])->values()->all(),
            ],
            'applications' => [
                [$t('funnel.cols.step'), $t('funnel.cols.count')],
                collect($data['counts'])->map(fn ($n, $k) => [__('m08.admissions.states.'.$k), $n])->values()->all(),
            ],
            'capacity' => [
                array_values(__('m08.seats.cols')),
                collect($data['rows'])->map(fn ($r) => [
                    $r['grade'], $r['approved'], $r['enrolled'], $r['holds'], $r['available'],
                    $r['approved'] > 0 ? (int) round(($r['enrolled'] + $r['holds']) / $r['approved'] * 100).'%' : '',
                ])->all(),
            ],
            default => [[], []],
        };
    }
}
