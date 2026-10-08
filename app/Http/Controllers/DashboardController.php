<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use App\Services\PermissionScopeService;
use App\Support\PanelContext;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M01 — الرئيسية (لوحة الويب). العام من مُبدّل الرأس (?year=)، والفترة آخر 30 يوماً. */
class DashboardController extends Controller
{
    public function __construct(private DashboardService $dashboard)
    {
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $year = PanelContext::selectedYear();
        $days = (int) $request->query('days', 30);
        $days = in_array($days, [7, 30, 90], true) ? $days : 30;

        $can = fn (string $module, string $level = 'screen') => PermissionScopeService::can($user, $module, $level);

        return view('dashboard', [
            'data' => $this->dashboard->build($user, $year, $days),
            'year' => $year,
            'branchLabel' => PanelContext::branchScopeLabel(),
            'can' => [
                'leads' => $can('M02'), 'leads_record' => $can('M02', 'record'),
                'visits' => $can('M03'), 'visits_record' => $can('M03', 'record'),
                'applications' => $can('M04'), 'applications_record' => $can('M04', 'record'),
                'seats' => $can('M05'),
                'campaigns' => $can('M07'), 'campaigns_record' => $can('M07', 'record'),
                'reports' => $can('M08'),
            ],
        ]);
    }
}
