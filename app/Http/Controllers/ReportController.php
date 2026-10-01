<?php

namespace App\Http\Controllers;

use App\Services\ReportService;
use App\Support\ReportFilter;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function __construct(private ReportService $reports)
    {
    }

    public function index(Request $request): View
    {
        $orgId = $request->user()->organization_id;
        $tab = $request->query('tab', 'overview');

        if (! in_array($tab, ReportService::tabs(), true)) {
            $tab = 'overview';
        }

        // لوحة الويب بلا معاملات: كل فروع المؤسسة وبلا مدى. أبعاد
        // التصفية في واجهة الـ API وحدها، وإلا عرضت الشاشة رقماً
        // أضيق من نطاق القارئ دون أن تدري أنه أضيق.
        $filter = ReportFilter::everything($orgId);

        $data = match ($tab) {
            'funnel' => $this->reports->funnel($filter),
            'sources' => $this->reports->sources($filter),
            'opportunities' => $this->reports->opportunities($filter),
            'applications' => $this->reports->applications($filter),
            'visits' => $this->reports->visits($filter),
            'capacity' => $this->reports->capacity($filter),
            'campaigns' => $this->reports->campaigns($filter),
            default => $this->reports->overview($filter),
        };

        return view('reports.index', [
            'tab' => $tab,
            'tabs' => ReportService::tabs(),
            'data' => $data,
            'hasData' => $this->hasData($tab, $data),
        ]);
    }

    private function hasData(string $tab, array $data): bool
    {
        if ($tab === 'overview') {
            return ($data['leads'] ?? 0) > 0 || ($data['active_campaigns'] ?? 0) > 0;
        }

        if ($tab === 'funnel' || $tab === 'sources') {
            return collect($data['rows'] ?? ($data['leads_by_source'] ?? []))->sum('count') > 0
                || ($tab === 'sources' && ($data['inquiries_by_channel'] ?? []) !== []);
        }

        if ($tab === 'opportunities') {
            return ($data['matrix'][0]['count'] ?? 0) > 0;
        }

        if ($tab === 'applications') {
            return ($data['total'] ?? 0) > 0;
        }

        if ($tab === 'visits') {
            return ($data['total'] ?? 0) > 0;
        }

        if ($tab === 'capacity') {
            return ($data['rows'] ?? collect())->isNotEmpty();
        }

        return ($data['total'] ?? 0) > 0;
    }
}