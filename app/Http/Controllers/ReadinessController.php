<?php

namespace App\Http\Controllers;

use App\Models\ReadinessPreflightRun;
use App\Models\ReadinessStep;
use App\Services\PermissionScopeService;
use App\Services\Readiness\ReadinessService;
use App\Services\SettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * جاهزية التشغيل (لوحة التصميم ص 79–81): الجاهزية · فحص ما قبل التشغيل · خريطة الاعتماديات.
 * الصفحة تكشف حالة كل الإعدادات، فتتبع m11.settings.manage (صلاحية مالك المؤسسة) لا m11.screen وحدها.
 */
class ReadinessController extends Controller
{
    private const TABS = ['checklist', 'preflight', 'map'];

    public function __construct(private ReadinessService $readiness, private SettingService $settings)
    {
    }

    private function canManage(Request $request): bool
    {
        return PermissionScopeService::canKey($request->user(), 'm11.settings.manage');
    }

    public function index(Request $request): Response
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'checklist';
        $user = $request->user();

        if (! $this->canManage($request)) {
            return response()->view('settings.readiness.index', ['tab' => $tab, 'denied' => true], 403);
        }

        $facts = $this->readiness->facts($user);
        $steps = $this->readiness->steps($user, $facts);
        $data = [
            'tab' => $tab,
            'denied' => false,
            'facts' => $facts,
            'steps' => $steps,
            'summary' => $this->readiness->summary($steps),
        ];

        if ($tab === 'checklist') {
            // مهام الإطلاق اليدوية (R01–R10) تبقى قابلة للإدارة هنا، منفصلة عن الحساب المقروء من الموديولات.
            $data['legacy'] = $this->settings->readiness($user->organization);
        }

        if ($tab === 'preflight') {
            $run = $this->readiness->latestRun($user);
            $data['run'] = $run;
            $data['stale'] = $run ? $this->readiness->isStale($user, $run) : false;
            $data['scopeNow'] = $this->readiness->scopeOf($facts);
            // قبل أول تشغيل محفوظ: النتيجة نفسها محسوبة لحظيًا (معاينة غير محفوظة ولا تُقَرّ).
            $data['liveFindings'] = $run ? [] : $this->readiness->findings($user, $facts);
        }

        if ($tab === 'map') {
            $data['nodes'] = $this->readiness->mapNodes($steps);
        }

        return response()->view('settings.readiness.index', $data);
    }

    public function run(Request $request): RedirectResponse|Response
    {
        if (! $this->canManage($request)) {
            return $this->deny();
        }

        $run = $this->readiness->run($request->user());

        return redirect()->route('settings.readiness.index', ['tab' => 'preflight'])
            ->with('sf_toast', ['type' => 'success', 'message' => __('m12.preflight.ran_toast', [
                'blockers' => $run->blockers, 'warnings' => $run->warnings, 'passes' => $run->passes,
            ])]);
    }

    public function acknowledge(Request $request, ReadinessPreflightRun $run): RedirectResponse|Response
    {
        if (! $this->canManage($request)) {
            return $this->deny();
        }
        if ($run->organization_id !== $request->user()->organization_id) {
            return $this->deny();
        }

        try {
            $this->readiness->acknowledge($request->user(), $run);
        } catch (ValidationException $e) {
            return redirect()->route('settings.readiness.index', ['tab' => 'preflight'])->withErrors($e->errors());
        }

        return redirect()->route('settings.readiness.index', ['tab' => 'preflight'])
            ->with('sf_toast', ['type' => 'success', 'message' => __('m12.preflight.ack_toast')]);
    }

    private function deny(): Response
    {
        return response()->view('errors.permission', [
            'module' => 'M11',
            'requiredPermission' => 'm11.settings.manage',
            'record' => true,
        ], 403);
    }
}
