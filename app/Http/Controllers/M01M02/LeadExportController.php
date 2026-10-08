<?php

namespace App\Http\Controllers\M01M02;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\AuditLogService;
use App\Services\InquiryService;
use App\Services\LeadListService;
use App\Services\PermissionScopeService;
use App\Services\ReportService;
use App\Services\TaskService;
use App\Support\M01M02\CampaignResultsFilter;
use App\Support\M01M02\Periods;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * «تصدير» في رؤوس شاشات M02 (لوحة التصميم ص 68–70): الاستفسارات · المهام · نتائج الحملات.
 * يُستدعى من LeadController@export عبر ?kind= (المسار القائم leads.export؛ m02.export مفحوصة هناك).
 * نفس النطاق والمرشحات المعروضة في الشاشة، وكل تصدير يُسجَّل في التدقيق.
 */
class LeadExportController extends Controller
{
    public const KINDS = ['inquiries', 'tasks', 'campaigns'];

    public function __invoke(Request $request, string $kind): Response
    {
        $user = $request->user();
        $orgId = (int) $user->organization_id;
        $branchIds = PermissionScopeService::coversAllBranches($user, $orgId)
            ? Branch::where('organization_id', $orgId)->pluck('id')->all()
            : array_values(array_map('intval', PermissionScopeService::branchScope($user, $orgId) ?? []));
        $request->validate([
            'view' => ['nullable', 'string', 'max:40'],
            'assignee' => ['nullable'],
            'branch' => ['nullable', 'integer'],
            'channel' => ['nullable', 'string', 'in:'.implode(',', (array) config('schoolfinder.opportunity.channels', []))],
            'received' => ['nullable', 'in:'.implode(',', array_keys(Periods::PERIODS))],
        ]);
        $branch = $request->integer('branch') ?: null;
        if ($branch !== null && ! in_array($branch, $branchIds, true)) {
            $branch = null;
        }

        [$header, $rows] = match ($kind) {
            'inquiries' => $this->inquiries($request, $orgId, $branchIds, $branch),
            'tasks' => $this->tasks($request, $orgId, $branchIds, $branch),
            'campaigns' => $this->campaigns($request, $orgId, $branchIds),
        };

        app(AuditLogService::class)->log(
            'leads.exported', 'M02', null, null, null,
            ['kind' => $kind, 'count' => count($rows)],
            $user->id, $orgId,
        );

        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $kind.'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function inquiries(Request $request, int $orgId, array $branchIds, ?int $branch): array
    {
        $view = in_array($request->query('view'), LeadListService::INQUIRY_VIEWS, true) ? $request->query('view') : 'open';
        $assignee = $request->query('assignee');
        $q = LeadListService::applyInquiryView(LeadListService::inquiryThreads($orgId, $branchIds), $view)
            ->when($assignee === 'none', fn ($q) => $q->whereNull('inquiries.assigned_to'))
            ->when($assignee && $assignee !== 'none', fn ($q) => $q->where('inquiries.assigned_to', (int) $assignee))
            ->when($branch, fn ($q) => $q->whereHas('opportunity', fn ($o) => $o->where('branch_id', $branch)))
            ->when($request->query('channel'), fn ($q, $c) => $q->where('inquiries.channel', $c))
            ->when(Periods::since($request->query('received')), fn ($q, $since) => $q->where('inquiries.created_at', '>=', $since))
            ->with(['opportunity.branch', 'assignee', 'messages'])
            ->orderByDesc('inquiries.id')->limit(5000)->get();

        $rows = $q->map(function ($r) {
            $w = InquiryService::waiting($r);
            $last = InquiryService::lastReply($r);

            return [
                $r->opportunity?->reference, $r->opportunity?->contact_name, $r->topic ?: $r->content, $r->channel_label,
                ($r->sent_at ?? $r->created_at)?->format('Y-m-d H:i'), ($last?->sent_at ?? $last?->created_at)?->format('Y-m-d H:i'),
                $r->assignee?->name, $r->processing_status_label,
                $w['waiting'] ? __('m02.inquiry.waiting.'.$w['waiting']) : '', $w['delivery_failed'] ? __('m02.inquiry.delivery_failed') : '',
            ];
        })->all();

        return [array_map(fn ($c) => __('m01m02.export.inquiries.'.$c), ['lead', 'client', 'topic', 'channel', 'received', 'last_reply', 'assignee', 'status', 'waiting', 'delivery']), $rows];
    }

    private function tasks(Request $request, int $orgId, array $branchIds, ?int $branch): array
    {
        $views = ['open', 'overdue', 'today', 'this_week', 'later', 'done', 'cancelled', 'all'];
        $view = in_array($request->query('view'), $views, true) ? $request->query('view') : 'open';
        $assignee = $request->query('assignee');
        $weekStart = TaskService::weekStartsOn($request->user()->organization);
        $scoped = TaskService::scoped($orgId, $branchIds)
            ->when($assignee && $assignee !== 'none', fn ($q) => $q->where('opportunity_tasks.assigned_to', (int) $assignee))
            ->when($branch, fn ($q) => $q->whereHas('opportunity', fn ($o) => $o->where('branch_id', $branch)));

        $tasks = LeadListService::taskListQuery(LeadListService::applyTaskView($scoped, $view, now(), $weekStart))->limit(5000)->get();

        $rows = $tasks->map(fn ($t) => [
            $t->title, $t->opportunity?->reference, $t->opportunity?->contact_name, $t->due_at?->format('Y-m-d H:i'),
            TaskService::isActiveStatus($t->status) ? __('m02.task.buckets.'.TaskService::bucket($t)) : '',
            $t->assignee?->name, $t->status_label, $t->result, (int) $t->postpone_count,
        ])->all();

        return [array_map(fn ($c) => __('m01m02.export.tasks.'.$c), ['title', 'lead', 'client', 'due_at', 'bucket', 'assignee', 'status', 'result', 'postponed']), $rows];
    }

    private function campaigns(Request $request, int $orgId, array $branchIds): array
    {
        $results = CampaignResultsFilter::apply(app(ReportService::class), $request, $orgId, $branchIds);

        $rows = collect($results['rows'])->map(fn ($r) => [
            $r['name'], $r['package'] ?? '', $r['status_label'], $r['leads'], $r['qualified'],
            $r['visits_booked'], $r['visits_done'], $r['drafts'], $r['submitted'], $r['accepted'], $r['enrolled'],
            $r['enrollment_rate'] === null ? '' : $r['enrollment_rate'].'%', $r['overdue'],
        ])->all();

        return [array_map(fn ($c) => __('m01m02.export.campaigns.'.$c), ['campaign', 'package', 'status', 'leads', 'qualified', 'visits_booked', 'visits_done', 'drafts', 'submitted', 'accepted', 'enrolled', 'rate', 'overdue']), $rows];
    }
}
