<?php

namespace App\Http\Controllers;

use App\Models\SavedReport;
use App\Models\User;
use App\Services\PermissionScopeService;
use App\Services\Reports\ReportExportService;
use App\Services\Reports\ReportInsightService;
use App\Services\Reports\SavedReportService;
use App\Support\ReportFilter;
use App\Support\ReportScreen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M08 التقارير والتحليلات — شاشات لوحة التصميم (ص 45–52).
 *
 * كل شاشة تُحسب من القاعدة بنطاق فروع المستخدم (لا «كل المؤسسة» افتراضيًا)،
 * والمرشحات الحقيقية (الفرع · الحملة · العام · الفترة) تُتحقق وتُحفظ مع التقرير.
 * التنزيل إذن مستقل (m08.export)، والتقارير المحفوظة تخزّن الإعداد لا النتائج.
 * واجهة الـ API القائمة (/api/v1/reports) عقد مستقل لم يتغيّر.
 */
class ReportController extends Controller
{
    public function __construct(
        private ReportInsightService $insights,
        private SavedReportService $saved,
        private ReportExportService $exporter,
    ) {}

    /** تبويبات الموديول بترتيب لوحة التصميم. */
    public const WEB_TABS = ['overview', 'funnel', 'sources', 'team', 'visits', 'applications', 'capacity', 'saved'];

    /** روابط قديمة: «الفرص» صارت جزءاً من مسار التحويل، و«الحملات» جزءاً من المصادر (الإسناد). */
    private const LEGACY_TABS = ['opportunities' => 'funnel', 'campaigns' => 'sources'];

    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        $tab = (string) $request->query('tab', 'overview');
        $tab = self::LEGACY_TABS[$tab] ?? $tab;

        if (! in_array($tab, self::WEB_TABS, true)) {
            $tab = 'overview';
        }

        $canExport = PermissionScopeService::can($user, 'M08', 'export');

        if ($tab === 'saved') {
            return $this->savedIndex($request, $canExport);
        }

        try {
            $normalized = ReportScreen::normalize($user, $tab, $request->query());
        } catch (ValidationException $e) {
            return redirect()->route('reports.index', ['tab' => $tab])
                ->withErrors($e->errors(), 'm08')
                ->with('m08_filter_invalid', true);
        }

        // تقرير محفوظ مفتوح: شريط باسمه، وتنبيه إن كان فرعه خارج نطاق من يفتح.
        $savedReport = $request->filled('saved') && ctype_digit((string) $request->query('saved'))
            ? $this->saved->find($user, (int) $request->query('saved'))
            : null;

        $filter = ReportScreen::filter($user, $normalized);
        $data = $this->compute($user, $tab, $filter);

        return view('reports.index', [
            'tab' => $tab,
            'tabs' => self::WEB_TABS,
            'data' => $data,
            'hasData' => (bool) ($data['has_data'] ?? false),
            'filters' => $normalized,
            'options' => ReportScreen::options($user),
            'dimensions' => ReportScreen::DIMENSIONS[$tab],
            'canExport' => $canExport,
            'savedReport' => $savedReport,
            'outOfScope' => $normalized['branch'] !== null && $filter->branchIds === [],
            'scopeLabel' => ReportScreen::describe($user, $normalized),
            'can' => fn (string $module) => PermissionScopeService::canViewModule($user, $module),
        ]);
    }

    /** يحسب بيانات شاشة. */
    public function compute(User $user, string $tab, ReportFilter $filter): array
    {
        return match ($tab) {
            'funnel' => $this->insights->funnel($filter),
            'sources' => $this->insights->sources($filter),
            'team' => $this->insights->team($filter, $this->seesWholeTeam($user) ? null : $user->id),
            'visits' => $this->insights->visits($filter, (int) config('schoolfinder.admissions.visit_cancellation_hours', 24)),
            'applications' => $this->insights->admissions($filter),
            'capacity' => $this->insights->seats($filter),
            default => $this->insights->overview($filter),
        };
    }

    /** عرض أداء بقية الفريق يحتاج صلاحية إدارية (التصميم: «حدود العرض»). */
    public static function seesWholeTeam(User $user): bool
    {
        return PermissionScopeService::canKey($user, 'm09.members.manage');
    }

    /* ------------------------------------------------------------------ */
    /* التنزيل                                                              */
    /* ------------------------------------------------------------------ */

    public function export(Request $request): StreamedResponse|Response|RedirectResponse
    {
        $user = $request->user();

        if (! PermissionScopeService::can($user, 'M08', 'export')) {
            return response()->view('errors.permission', ['module' => 'M08', 'requiredPermission' => 'm08.export'], 403);
        }

        $tab = (string) $request->query('tab', 'overview');
        $tab = self::LEGACY_TABS[$tab] ?? $tab;

        if (! in_array($tab, ReportScreen::SCREENS, true)) {
            return redirect()->route('reports.index', ['tab' => 'overview']);
        }

        try {
            $normalized = ReportScreen::normalize($user, $tab, $request->query());
        } catch (ValidationException $e) {
            return redirect()->route('reports.index', ['tab' => $tab])->withErrors($e->errors(), 'm08');
        }

        $data = $this->compute($user, $tab, ReportScreen::filter($user, $normalized));

        return $this->exporter->download($user, $tab, $data, $normalized);
    }

    /* ------------------------------------------------------------------ */
    /* التقارير المحفوظة                                                    */
    /* ------------------------------------------------------------------ */

    private function savedIndex(Request $request, bool $canExport): View
    {
        $user = $request->user();
        $segment = in_array($request->query('segment'), ['mine', 'team', 'scheduled'], true) ? $request->query('segment') : 'mine';

        $reports = $segment === 'scheduled' ? collect() : $this->saved->list($user, $segment);

        return view('reports.index', [
            'tab' => 'saved',
            'tabs' => self::WEB_TABS,
            'data' => [],
            'hasData' => $reports->isNotEmpty(),
            'segment' => $segment,
            'reports' => $reports->map(fn (SavedReport $r) => [
                'model' => $r,
                'filters' => $this->saved->restore($r),
                'scope' => ReportScreen::describe($user, $this->saved->restore($r)),
                'mine' => (int) $r->user_id === (int) $user->id,
            ]),
            'counts' => $this->saved->counts($user) + ['scheduled' => 0],
            'canExport' => $canExport,
            'screens' => ReportScreen::SCREENS,
        ]);
    }

    public function storeSaved(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validateWithBag('m08', [
            'name' => ['required', 'string', 'max:120'],
            'tab' => ['required', 'string', Rule::in(ReportScreen::SCREENS)],
            'visibility' => ['required', Rule::in(SavedReport::VISIBILITIES)],
            'filters' => ['nullable', 'array'],
        ], [], [
            'name' => __('m08.saved.name'),
            'tab' => __('m08.saved.screen'),
            'visibility' => __('m08.saved.visibility'),
        ]);

        try {
            $report = $this->saved->create($user, $data['name'], $data['tab'], (array) ($data['filters'] ?? []), $data['visibility']);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors(), 'm08')->withInput();
        }

        return redirect()->route('reports.index', ['tab' => 'saved'])
            ->with('status', __('m08.saved.created', ['name' => $report->name]));
    }

    public function openSaved(Request $request, int $savedReport): RedirectResponse|Response
    {
        $user = $request->user();
        $report = $this->saved->find($user, $savedReport);

        if (! $report) {
            abort(404);
        }

        $filters = $this->saved->open($user, $report);

        return redirect()->route('reports.index', array_filter([
            'tab' => $report->tab,
            'saved' => $report->id,
            'branch' => $filters['branch'],
            'campaign' => $filters['campaign'],
            'year' => $filters['year'],
            'period' => $filters['period'] !== 'all' ? $filters['period'] : null,
            'from' => $filters['from'],
            'to' => $filters['to'],
        ], fn ($v) => $v !== null));
    }

    public function exportSaved(Request $request, int $savedReport): StreamedResponse|Response
    {
        $user = $request->user();
        $report = $this->saved->find($user, $savedReport);

        if (! $report) {
            abort(404);
        }

        if (! PermissionScopeService::can($user, 'M08', 'export')) {
            return response()->view('errors.permission', ['module' => 'M08', 'requiredPermission' => 'm08.export'], 403);
        }

        $filters = $this->saved->open($user, $report);
        $data = $this->compute($user, $report->tab, ReportScreen::filter($user, $filters));

        return $this->exporter->download($user, $report->tab, $data, $filters, $report->id);
    }

    public function updateSaved(Request $request, int $savedReport): RedirectResponse|Response
    {
        $user = $request->user();
        $report = $this->saved->find($user, $savedReport);

        if (! $report) {
            abort(404);
        }

        if ((int) $report->user_id !== (int) $user->id) {
            return response()->view('errors.permission', ['module' => 'M08', 'requiredPermission' => 'm08.screen'], 403);
        }

        $data = $request->validateWithBag('m08', [
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'visibility' => ['sometimes', 'required', Rule::in(SavedReport::VISIBILITIES)],
        ], [], ['name' => __('m08.saved.name'), 'visibility' => __('m08.saved.visibility')]);

        try {
            $report = $this->saved->update($user, $report, $data);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors(), 'm08');
        }

        return redirect()->route('reports.index', ['tab' => 'saved'])
            ->with('status', __('m08.saved.updated', ['name' => $report->name]));
    }

    public function destroySaved(Request $request, int $savedReport): RedirectResponse|Response
    {
        $user = $request->user();
        $report = $this->saved->find($user, $savedReport);

        if (! $report) {
            abort(404);
        }

        if ((int) $report->user_id !== (int) $user->id) {
            return response()->view('errors.permission', ['module' => 'M08', 'requiredPermission' => 'm08.screen'], 403);
        }

        $name = $report->name;
        $this->saved->delete($user, $report);

        return redirect()->route('reports.index', ['tab' => 'saved'])
            ->with('status', __('m08.saved.deleted', ['name' => $name]));
    }
}
