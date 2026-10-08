<?php

namespace App\Http\Controllers;

use App\Models\ReadinessStep;
use App\Services\SettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class SettingsController extends Controller
{
    public function __construct(private SettingService $settings)
    {
    }

    private function denyManage(): Response
    {
        return response()->view('errors.permission', [
            'module' => 'M11',
            'requiredPermission' => 'm11.settings.manage',
            'record' => true,
        ], 403);
    }

    /* ------------------------------------------------------------------ */
    /* القائمة (11 مجموعة + الجاهزية)                                       */
    /* ------------------------------------------------------------------ */

    public function index(Request $request): View|RedirectResponse
    {
        /*
         * شاشات لوحة التصميم (M11 S01…S12): ?tab=org|structure|… تُعرض من SettingsPageController.
         * الروابط القديمة ?tab=s01…s11 تفتح الشاشة المقابلة (SettingsPageService::LEGACY_TABS)؛
         * s02 (قنوات التواصل — تبويب M12) و readiness يبقيان على العرض القديم أدناه.
         */
        $requested = (string) $request->query('tab', 'org');
        if ($requested !== 'readiness' && $requested !== 's02') {
            $page = \App\Services\SettingsPageService::LEGACY_TABS[$requested] ?? $requested;
            $page = in_array($page, \App\Services\SettingsPageService::PAGES, true) ? $page : 'org';

            return app(SettingsPageController::class)->show($request, $page);
        }

        $user = $request->user();
        $groups = $this->settings->groups();

        // «جاهزية التشغيل» صفحة مستقلة (لوحة التصميم ص 79–81).
        if ($request->query('tab') === 'readiness') {
            return redirect()->route('settings.readiness.index');
        }

        $tab = $request->query('tab', 's01');
        $tab = in_array($tab, $groups, true) ? $tab : ($tab === 'readiness' ? 'readiness' : 's01');

        $values = $this->settings->allGroups($user->organization);

        $changed = 0;
        $fields = 0;
        foreach ($values as $group => $rows) {
            foreach ($rows as $key => $value) {
                $fields++;
                if ($value !== $this->settings->default($key)) {
                    $changed++;
                }
            }
        }

        $readiness = $this->settings->readiness($user->organization);

        $tabCounts = [];
        foreach ($values as $group => $rows) {
            $tabCounts[$group] = collect($rows)->filter(fn ($value, $key) => $value !== $this->settings->default($key))->count();
        }

        $totals = [
            'groups' => count($groups),
            'fields' => $fields,
            'changed' => $changed,
            'readiness_done' => $readiness['done'],
            'readiness_total' => $readiness['total'],
            'readiness_progress' => $readiness['progress'],
        ];

        return view('settings.index', [
            'tab' => $tab,
            'values' => $values,
            'schema' => $this->settings->schema(),
            'docTypes' => $this->settings->documentTypes(),
            'readiness' => $readiness,
            'tabCounts' => $tabCounts,
            'totals' => $totals,
            'canManage' => $user->can('m11.settings.manage'),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* حفظ مجموعة                                                        */
    /* ------------------------------------------------------------------ */

    public function update(Request $request, string $group): RedirectResponse|Response
    {
        if (! $request->user()->can('m11.settings.manage')) {
            return $this->denyManage();
        }

        try {
            $this->settings->updateGroup($request->user(), $request->user()->organization, $group, $request->all());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'settings_form' => collect($e->errors())->flatten()->implode(' • ')]);
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.settings.saved_toast')]);
    }

    /* ------------------------------------------------------------------ */
    /* الجاهزية S12                                                        */
    /* ------------------------------------------------------------------ */

    public function readiness(Request $request, ReadinessStep $step): RedirectResponse|Response
    {
        if (! $request->user()->can('m11.settings.manage')) {
            return $this->denyManage();
        }

        $request->validate([
            'action' => ['nullable', Rule::in(['start', 'done', 'reopen'])],
        ]);

        try {
            $this->settings->toggleReadiness($request->user(), $step, $request->input('action', 'done'));
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'readiness_form' => collect($e->errors())->flatten()->implode(' • ')]);
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.settings.readiness_updated_toast')]);
    }
}