<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\AdmissionFormField;
use App\Models\Branch;
use App\Models\DataImport;
use App\Models\DataRequest;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\Role;
use App\Services\AdmissionFieldService;
use App\Services\AuditLogService;
use App\Services\CurrencyService;
use App\Services\DataImportService;
use App\Services\DataRequestService;
use App\Services\IntegrationStatusService;
use App\Services\PermissionScopeService;
use App\Services\SettingsConflictException;
use App\Services\SettingsPageService;
use App\Services\StructureService;
use App\Services\UserSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M11 — شاشات الإعدادات الإحدى عشرة كما في لوحة التصميم (ص 62–75).
 * القراءة بـ m11.screen (middleware)، وكل كتابة بـ m11.settings.manage، وما يمس سجلات موديول آخر
 * (الاستيراد، الفروع) يحتاج أيضاً صلاحية ذلك الموديول ونطاق فروعه.
 */
class SettingsPageController extends Controller
{
    public function __construct(private SettingsPageService $pages)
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

    private function canManage(Request $request): bool
    {
        return (bool) $request->user()?->can('m11.settings.manage');
    }

    /* ------------------------------------------------------------------ */
    /* العرض                                                                */
    /* ------------------------------------------------------------------ */

    public function show(Request $request, string $page): View
    {
        $user = $request->user();
        $org = $user->organization;
        $canManage = $this->canManage($request);

        $values = $this->pages->values($org, $page);
        $rows = $this->presentRows($page, $values, $org);
        $editable = $this->pages->editableKeys($page);
        $adoptedAny = collect($values)->contains(fn ($v) => $v['adopted']);

        $data = [
            'page' => $page,
            'canManage' => $canManage,
            'values' => $values,
            'rows' => $rows,
            'others' => $this->pages->otherFields()[$page] ?? [],
            'pages' => $this->pages,
            'org' => $org,
            'loadedAt' => now()->timestamp,
            'isEmpty' => $editable !== [] && ! $adoptedAny,
            'branches' => Branch::where('organization_id', $org->id)->orderBy('sort')->orderBy('id')->get(['id', 'name', 'code']),
        ];

        $data += match ($page) {
            'structure' => $this->structureData($request),
            'admissions' => $this->admissionsData($request),
            'attribution' => ['definitionVersion' => config('schoolfinder.attribution.definition_version')],
            'integrations' => ['integrations' => app(IntegrationStatusService::class)->all($org)],
            'import' => $this->importData($request),
            'data' => $this->dataPageData($request),
            'security' => $this->securityData($request),
            default => [],
        };

        if ($page === 'structure') {
            $data['isEmpty'] = $data['branches']->isEmpty();
        } elseif ($page === 'integrations') {
            $data['isEmpty'] = false;
        } elseif ($page === 'import') {
            $data['isEmpty'] = $data['lastImport'] === null;
        }

        return view('settings.page', $data);
    }

    /**
     * عنوان كل صف ونص ملخصه من القيم الحالية. النص بين [ ] قرار معلق يظهر كما هو.
     *
     * @return array<string, array<string, mixed>>
     */
    private function presentRows(string $page, array $values, Organization $org): array
    {
        $v = fn (string $key) => $values[$key]['value'] ?? null;
        $out = [];

        foreach ($this->pages->rows()[$page] ?? [] as $rowKey => $row) {
            $lang = __('m11.rows.'.$page.'.'.$rowKey);
            $title = is_array($lang) ? $lang[0] : $rowKey;
            $placeholder = is_array($lang) ? $lang[1] : '';
            $adopted = $this->pages->rowAdopted($values, $row);
            $bracketed = ($row['bracket'] ?? false) && ! $adopted;

            $summary = $bracketed ? $placeholder : $this->summary($page, $rowKey, $placeholder, $v, $org, $values);

            // مفاتيح قديمة موطنها هذا الصف: تُلحق بالملخص؛ غير المعتمد منها يُوسم «افتراضي».
            foreach ($row['extra'] ?? [] as $key) {
                $piece = __('m11.extra.'.$key, ['v' => $this->pages->displayValue($key, $v($key))]);
                $summary .= ' · '.$piece.(($values[$key]['adopted'] ?? false) ? '' : ' ('.__('m11.default_suffix').')');
            }

            // قيمة قديمة مخزّنة لصف معطّل بقرار معلق: للقراءة فقط، دون تحرير ولا تغيير صامت.
            $readonly = collect($row['readonly'] ?? [])
                ->filter(fn ($key) => $values[$key]['adopted'] ?? false)
                ->map(fn ($key) => __('m11.readonly_stored', ['value' => $this->pages->label($key).': '.$this->pages->displayValue($key, $v($key))]))
                ->values()->all();

            $out[$rowKey] = $row + [
                'key' => $rowKey,
                'title' => $title,
                'summary' => $summary,
                'readonly_notes' => $readonly,
                'edit_fields' => isset($row['locked']) ? [] : $this->pages->rowEditFields($row),
                'adopted' => $adopted,
                'bracketed' => $bracketed,
            ];
        }

        return $out;
    }

    private function summary(string $page, string $row, string $text, callable $v, Organization $org, array $values): string
    {
        $t = fn (string $key, array $r = []) => __('m11.rows.'.$page.'.'.$key, $r);
        $opt = fn (string $set, $value) => __('messages.settings.options.'.$set.'.'.$value);
        $channels = collect(config('schoolfinder.opportunity.channels'))->map(fn ($c) => __('messages.leads.channels.'.$c))->implode(' · ');

        return match ("$page.$row") {
            'org.operating_name' => $v('operating_name')
                ? str_replace(':name', $v('operating_name'), $text)
                : $t('operating_name_fallback', ['name' => $org->name]),
            'org.locale' => str_replace([':locale', ':other'], [__('m11.locale_names.'.$v('org_locale')), __('m11.locale_names.'.($v('org_locale') === 'ar' ? 'en' : 'ar'))], $text),
            'org.timezone' => str_replace([':tz', ':offset'], [$this->tzName((string) $v('org_timezone')), $this->gmtOffset((string) $v('org_timezone'))], $text),
            'org.currency' => str_replace([':label', ':code'], [CurrencyService::name((string) $v('currency')), $v('currency')], $text),
            'org.week_start' => str_replace(':day', $opt('weeks', $v('week_start')), $text),
            'org.date_format' => str_replace(':example', SettingsPageService::dateFormatLabel($v('date_format')), $text),
            'org.contact_phone' => str_replace(':phone', $v('admin_contact_phone') ? "\u{2066}".$v('admin_contact_phone')."\u{2069}" : $t('contact_phone_unset'), $text),

            'leads.manual_stages' => str_replace(':stages', collect(config('schoolfinder.opportunity.crm_stages'))->filter(fn ($s) => $s['manual'])->keys()->push('ready')->map(fn ($k) => \App\Services\OpportunityService::crmStageLabel($k))->implode(' · '), $text),
            'leads.system_stages' => strtr($text, [':stages' => \App\Services\OpportunityService::crmStageLabel('converted'), ':visit_stages' => $t('system_stages_visit')]),
            'leads.close_reasons' => implode(' · ', (array) $v('close_reasons')),
            'leads.sources', 'attribution.channels' => str_replace(':sources', $channels, $text),
            'leads.assignment' => strtr($text, [':mode' => $v('assignment_auto') ? $t('assignment_auto') : $t('assignment_manual'), ':model' => $opt('models', $v('assignment_model'))]),
            'leads.followup' => str_replace([':first', ':every'], [$v('first_response_hours') ?? '—', $v('followup_reminder_days') ?? '—'], $text),
            'leads.dedupe' => $v('dedupe_merge_on_contact') ? $t('dedupe_on') : $t('dedupe_off'),

            'admissions.periods' => collect((array) $v('application_periods'))->map(function ($p, $branchId) {
                $branch = Branch::find($branchId);

                return ($branch?->name ?? '#'.$branchId).': '.Carbon::parse($p['from'])->translatedFormat('j F').' – '.Carbon::parse($p['to'])->translatedFormat('j F Y');
            })->implode(' · '),
            'admissions.documents' => str_replace(':docs', trim(
                (($v('docs_required') ?? []) !== [] ? $t('documents_required', ['list' => collect($v('docs_required'))->map(fn ($d) => __('messages.settings.doc_types.'.$d))->implode('، ')]) : '')
                .(($v('docs_optional') ?? []) !== [] ? ' · '.$t('documents_optional', ['list' => collect($v('docs_optional'))->map(fn ($d) => __('messages.settings.doc_types.'.$d))->implode('، ')]) : ''),
                ' ·'), $text),
            'admissions.assessment' => ($v('assessment_stages') ?? []) === []
                ? $text
                : $t('assessment_on', ['stages' => collect($v('assessment_stages'))->map(fn ($s) => __('messages.campaigns.stages.'.$s))->implode('، ')]),
            'admissions.interview' => $v('interview_decision_required') ? $t('interview_on') : $t('interview_off'),
            'admissions.publication' => (function () use ($t, $text, $v) {
                $parts = [];
                if ($v('waitlist_enabled') !== null && $v('waitlist_enabled') !== '') {
                    $parts[] = $v('waitlist_enabled') === 1 || $v('waitlist_enabled') === true || $v('waitlist_enabled') === '1' ? $t('waitlist_on') : $t('waitlist_off');
                }
                if ($v('registration_open_at') !== null && $v('registration_open_at') !== '') {
                    $parts[] = str_replace(':date', (string) $v('registration_open_at'), $t('registration_open_at', ['date' => '__']));
                }

                return $parts !== [] ? implode(' · ', $parts) : $text;
            })(),
            'admissions.authority' => $this->authoritySummary($org, $text),
            'admissions.proxy' => $v('guardianship_proxy_allowed') ? $t('proxy_on') : $t('proxy_off'),

            'visits.duration' => str_replace([':duration', ':gap'], [$v('appointment_duration_min') ?? '—', $v('appointment_gap_min') !== null ? $t('gap_minutes', ['n' => $v('appointment_gap_min')]) : $t('gap_unset')], $text),
            'visits.concurrency' => $t('concurrency_value', ['n' => $v('concurrent_capacity')]),
            'visits.advance' => $t('advance_value', ['n' => $v('max_advance_days')]),
            'visits.cancel' => str_replace(':hours', (string) ($v('appointment_cancel_hours') ?? '—'), $text),
            'visits.reminder' => str_replace(':minutes', (string) ($v('reminder_lead_min') ?? '—'), $text),

            'enrollment.seat_before_offer' => $v('seat_required_before_offer') ? $t('seat_before_offer_on') : $t('seat_before_offer_off'),
            'enrollment.hold_days' => str_replace(':days', (string) ($v('seat_hold_days') ?? '—'), $text),
            'enrollment.extension' => $t('extension_value', ['times' => $v('seat_hold_extension_max') ?? '—', 'days' => $v('seat_hold_extension_days') ?? '—']),
            'enrollment.release' => $v('seat_hold_auto_release') ? $t('release_on') : $t('release_off'),
            'enrollment.requirements' => $t('requirements_value', ['list' => collect((array) $v('enrollment_requirements'))->map(fn ($r) => __('m11.options.enrollment_requirements.'.$r))->implode(' · ')]),
            'enrollment.refunds' => $t('refunds_value', ['mid' => $v('withdrawal_refund_mid') ?? '—', 'late' => $v('withdrawal_refund_late') ?? '—']),

            'data.archive' => $t('archive_value', ['n' => $v('archive_closed_after_months')]),
            'data.audit_retention' => $t('audit_value', ['n' => $v('retain_audit_months')]),
            'data.documents_retention' => $t('documents_value', ['n' => $v('retain_documents_months')]),
            'data.records_retention' => strtr($text, [
                ':conversations' => $v('retain_conversations_months') ?? '—', ':activities' => $v('retain_activities_months') ?? '—',
                ':visits' => $v('retain_visits_months') ?? '—', ':inquiries' => $v('retain_inquiries_months') ?? '—',
            ]),
            'data.corrections' => str_replace(':n', (string) DataRequest::where('organization_id', $org->id)->where('type', 'correction')->where('status', 'open')->count(), $text),
            'data.deletion' => str_replace(':n', (string) DataRequest::where('organization_id', $org->id)->where('type', 'deletion')->where('status', 'open')->count(), $text),

            'security.two_factor' => str_replace(':value', $v('two_factor_required') ? $t('two_factor_on') : $t('two_factor_off'), $text),
            'security.session' => str_replace([':server', ':org'], [(string) config('session.lifetime'), $v('session_timeout_min') !== null ? $t('session_value', ['n' => $v('session_timeout_min')]) : $t('session_unset')], $text),
            'security.lockout' => str_replace(':n', (string) ($v('ip_lockout_attempts') ?? 5), $text),
            'security.password' => strtr($text, [
                ':min' => (string) ($v('password_min_length') ?? '—'),
                ':expiry' => $v('password_expiry_days') ? $t('password_expiry', ['n' => $v('password_expiry_days')]) : $t('password_no_expiry'),
            ]),
            'security.domains' => implode(' · ', (array) $v('allowed_email_domains')),

            default => $text,
        };
    }

    /** «+3» أو «+5:30» كما في التصميم (GMT+3). */
    /** اسم عربي للمنطقة الزمنية (توقيت الرياض…)؛ المعرّف الخام لا يظهر في الواجهة إلا إن لم تكن له ترجمة. */
    private function tzName(string $tz): string
    {
        return \Illuminate\Support\Facades\Lang::has('m11.tz_names.'.$tz) ? __('m11.tz_names.'.$tz) : $tz;
    }

    private function gmtOffset(string $tz): string
    {
        try {
            $seconds = Carbon::now($tz ?: 'UTC')->getOffset();
        } catch (\Throwable) {
            return '';
        }
        if ($seconds === 0) {
            return '';
        }
        $sign = $seconds > 0 ? '+' : '-';
        $seconds = abs($seconds);
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);

        return $sign.$h.($m ? ':'.str_pad((string) $m, 2, '0', STR_PAD_LEFT) : '');
    }

    private function authoritySummary(Organization $org, string $text): string
    {
        $roles = Role::query()
            ->where(fn ($q) => $q->where('organization_id', $org->id)->orWhereNull('organization_id'))
            ->where('key', '!=', 'super-admin')
            ->whereHas('permissions', fn ($q) => $q->where('key', 'm04.record'))
            ->orderBy('name')
            ->pluck('name');

        return $roles->isEmpty()
            ? __('m11.rows.admissions.authority_none')
            : str_replace(':roles', $roles->implode('، '), $text);
    }

    private function structureData(Request $request): array
    {
        $user = $request->user();

        return [
            'items' => app(StructureService::class)->items($user),
            'coversAll' => PermissionScopeService::coversAllBranches($user, $user->organization_id),
        ];
    }

    private function admissionsData(Request $request): array
    {
        $org = $request->user()->organization;
        $service = app(AdmissionFieldService::class);

        return [
            'version' => $this->pages->currentVersion($org, 'admissions'),
            'extraFields' => AdmissionFormField::where('organization_id', $org->id)->with('branch:id,name')->orderBy('sort')->orderBy('id')->get(),
            'cap' => $service->cap(),
            'hardLimit' => (int) config('settings_pages.extra_fields_hard_limit', 50),
            'baseFields' => AdmissionFieldService::BASE_FIELDS,
            'currentYear' => AcademicYear::where('organization_id', $org->id)->where('is_current', true)->first(),
        ];
    }

    private function importData(Request $request): array
    {
        $user = $request->user();
        $service = app(DataImportService::class);
        $orgId = $user->organization_id;

        $current = null;
        if ($request->filled('import')) {
            $current = DataImport::where('organization_id', $orgId)->find((int) $request->query('import'));
        }

        $exports = [];
        foreach (['leads' => ['M02', 'leads.export'], 'applications' => ['M04', 'applications.export'], 'visits' => ['M03', 'visits.export']] as $entity => [$module, $route]) {
            $exports[$entity] = [
                'allowed' => PermissionScopeService::can($user, $module, 'export'),
                'url' => route($route),
                'key' => PermissionScopeService::permissionKey($module, 'export'),
            ];
        }
        $exports['branches'] = [
            'allowed' => PermissionScopeService::can($user, 'M06', 'export'),
            'url' => route('settings.structure.export'),
            'key' => 'm06.export',
        ];

        return [
            'templates' => $service->templates(),
            'canImport' => collect(DataImport::ENTITIES)->mapWithKeys(fn ($e) => [$e => $service->canImport($user, $e)])->all(),
            'current' => $current,
            'lastImport' => DataImport::where('organization_id', $orgId)->latest('id')->first(),
            'history' => DataImport::where('organization_id', $orgId)->latest('id')->with('user:id,name')->limit(5)->get(),
            'exports' => $exports,
            'maxRows' => DataImportService::MAX_ROWS,
        ];
    }

    private function dataPageData(Request $request): array
    {
        $user = $request->user();
        $allowed = StructureService::allowedBranchIds($user);

        $requests = DataRequest::where('organization_id', $user->organization_id)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhereIn('branch_id', $allowed))
            ->with(['opportunity:id,first_name,last_name,created_at,branch_id', 'requester:id,name', 'reviewer:id,name'])
            ->latest('id')
            ->limit(20)
            ->get();

        return [
            'requests' => $requests,
            'latestDeletion' => $requests->first(fn ($r) => $r->type === 'deletion' && $r->status === 'open'),
        ];
    }

    private function securityData(Request $request): array
    {
        $sessions = app(UserSessionService::class);

        return [
            'sessionsAvailable' => $sessions->available(),
            'sessions' => $sessions->sessions($request->user(), $request->hasSession() ? $request->session()->getId() : null),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* حفظ حقول الشاشة                                                      */
    /* ------------------------------------------------------------------ */

    public function update(Request $request, string $page): RedirectResponse|Response
    {
        if (! $this->canManage($request)) {
            return $this->denyManage();
        }
        if (! $this->pages->isPage($page)) {
            abort(404);
        }

        $request->validate(['loaded_at' => ['nullable', 'integer']]);
        $loadedAt = $request->boolean('force') ? null : ($request->filled('loaded_at') ? (int) $request->input('loaded_at') : null);
        $input = $request->except(['_token', '_method', 'loaded_at', 'force', 'row']);

        try {
            $this->pages->update($request->user(), $request->user()->organization, $page, $input, $loadedAt);
        } catch (SettingsConflictException $e) {
            return redirect()->route('settings.index', ['tab' => $page])
                ->with('settings_conflict', ['conflicts' => $e->conflicts, 'input' => $input, 'row' => $request->input('row')]);
        } catch (ValidationException $e) {
            return redirect()->route('settings.index', ['tab' => $page])
                ->withErrors([...$e->errors(), 'settings_form' => collect($e->errors())->flatten()->unique()->implode(' • ')])
                ->withInput()
                ->with('settings_row', $request->input('row'));
        }

        return redirect()->route('settings.index', ['tab' => $page])
            ->with('sf_toast', ['type' => 'success', 'message' => __('m11.saved')]);
    }

    /* ------------------------------------------------------------------ */
    /* الفروع والهيكل                                                       */
    /* ------------------------------------------------------------------ */

    private function back(string $page, array $extra = []): RedirectResponse
    {
        return redirect()->route('settings.index', ['tab' => $page] + $extra);
    }

    public function updateBranch(Request $request, Branch $branch): RedirectResponse|Response
    {
        if (! $this->canManage($request)) {
            return $this->denyManage();
        }
        if ($branch->organization_id !== $request->user()->organization_id) {
            abort(404);
        }

        $data = $request->validate($this->branchRules());

        try {
            app(StructureService::class)->updateBranch($request->user(), $branch, $data);
        } catch (ValidationException $e) {
            return $this->back('structure')->withErrors([...$e->errors(), 'structure_form' => collect($e->errors())->flatten()->implode(' • ')]);
        }

        return $this->back('structure')->with('sf_toast', ['type' => 'success', 'message' => __('m11.structure.saved')]);
    }

    public function storeBranch(Request $request): RedirectResponse|Response
    {
        if (! $this->canManage($request)) {
            return $this->denyManage();
        }

        $data = $request->validate($this->branchRules());

        try {
            app(StructureService::class)->createBranch($request->user(), $data);
        } catch (ValidationException $e) {
            return $this->back('structure')->withErrors([...$e->errors(), 'structure_form' => collect($e->errors())->flatten()->implode(' • ')]);
        }

        return $this->back('structure')->with('sf_toast', ['type' => 'success', 'message' => __('m11.structure.saved')]);
    }

    private function branchRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9_-]+$/'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function saveYear(Request $request, ?AcademicYear $year = null): RedirectResponse|Response
    {
        if (! $this->canManage($request)) {
            return $this->denyManage();
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'code' => ['required', 'string', 'max:20'],
            'starts_at' => ['required', 'date_format:Y-m-d'],
            'ends_at' => ['required', 'date_format:Y-m-d', 'after:starts_at'],
            'is_current' => ['nullable', 'boolean'],
        ]);

        try {
            app(StructureService::class)->saveYear($request->user(), $year, $data);
        } catch (ValidationException $e) {
            return $this->back('structure')->withErrors([...$e->errors(), 'structure_form' => collect($e->errors())->flatten()->implode(' • ')]);
        }

        return $this->back('structure')->with('sf_toast', ['type' => 'success', 'message' => __('m11.structure.saved')]);
    }

    public function updateYear(Request $request, AcademicYear $year): RedirectResponse|Response
    {
        if ($year->organization_id !== $request->user()->organization_id) {
            abort(404);
        }

        return $this->saveYear($request, $year);
    }

    /** تصدير الفروع ضمن نطاق المستخدم (m06.export)، ويُقيد في التدقيق. */
    public function exportBranches(Request $request): Response
    {
        $user = $request->user();
        if (! PermissionScopeService::can($user, 'M06', 'export')) {
            return response()->view('errors.permission', ['module' => 'M06', 'requiredPermission' => 'm06.export'], 403);
        }

        $branches = Branch::where('organization_id', $user->organization_id)
            ->whereIn('id', StructureService::allowedBranchIds($user))
            ->orderBy('sort')->orderBy('id')->get();

        app(AuditLogService::class)->log('settings.branches_exported', 'M11', null, null, null, ['count' => $branches->count()], $user->id, $user->organization_id);

        return response()->streamDownload(function () use ($branches) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['name', 'code', 'phone', 'email', 'address', 'is_active']);
            foreach ($branches as $b) {
                fputcsv($out, [$b->name, $b->code, $b->phone, $b->email, $b->address, $b->is_active ? 1 : 0]);
            }
            fclose($out);
        }, 'branches-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /* ------------------------------------------------------------------ */
    /* حقول القبول الإضافية                                                  */
    /* ------------------------------------------------------------------ */

    private function fieldRules(bool $partial): array
    {
        $req = $partial ? 'sometimes' : 'required';

        return [
            'name' => [$req, 'string', 'max:120'],
            'kind' => [$req, Rule::in(AdmissionFormField::KINDS)],
            'is_required' => ['sometimes', 'boolean'],
            'visible_to_guardian' => ['sometimes', 'boolean'],
            'branch_id' => ['sometimes', 'nullable'],
            'note' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    public function storeField(Request $request): RedirectResponse|Response
    {
        if (! $this->canManage($request)) {
            return $this->denyManage();
        }
        $data = $request->validate($this->fieldRules(false));

        try {
            app(AdmissionFieldService::class)->create($request->user(), $data);
        } catch (ValidationException $e) {
            return $this->back('admissions')->withErrors([...$e->errors(), 'admission_field' => collect($e->errors())->flatten()->implode(' • ')])->withFragment('extra-fields');
        }

        return $this->back('admissions')->with('sf_toast', ['type' => 'success', 'message' => __('m11.admissions.field_saved')])->withFragment('extra-fields');
    }

    public function updateField(Request $request, AdmissionFormField $field): RedirectResponse|Response
    {
        if (! $this->canManage($request)) {
            return $this->denyManage();
        }
        if ($field->organization_id !== $request->user()->organization_id) {
            abort(404);
        }
        $data = $request->validate($this->fieldRules(true));

        try {
            app(AdmissionFieldService::class)->update($request->user(), $field, $data);
        } catch (ValidationException $e) {
            return $this->back('admissions')->withErrors([...$e->errors(), 'admission_field' => collect($e->errors())->flatten()->implode(' • ')])->withFragment('extra-fields');
        }

        return $this->back('admissions')->with('sf_toast', ['type' => 'success', 'message' => __('m11.admissions.field_saved')])->withFragment('extra-fields');
    }

    public function destroyField(Request $request, AdmissionFormField $field): RedirectResponse|Response
    {
        if (! $this->canManage($request)) {
            return $this->denyManage();
        }
        if ($field->organization_id !== $request->user()->organization_id) {
            abort(404);
        }

        app(AdmissionFieldService::class)->delete($request->user(), $field);

        return $this->back('admissions')->with('sf_toast', ['type' => 'success', 'message' => __('m11.admissions.field_deleted')])->withFragment('extra-fields');
    }

    /* ------------------------------------------------------------------ */
    /* الاستيراد                                                            */
    /* ------------------------------------------------------------------ */

    public function template(Request $request, string $entity): Response
    {
        if (! in_array($entity, DataImport::ENTITIES, true)) {
            abort(404);
        }

        return response(app(DataImportService::class)->templateCsv($entity), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="template-'.$entity.'.csv"',
        ]);
    }

    public function upload(Request $request): RedirectResponse|Response
    {
        $data = $request->validate([
            'entity' => ['required', Rule::in(DataImport::ENTITIES)],
            'file' => ['required', 'file', 'max:5120'],
        ]);

        $service = app(DataImportService::class);
        if (! $service->canImport($request->user(), $data['entity'])) {
            return $this->denyManage();
        }

        try {
            $import = $service->upload($request->user(), $data['entity'], $request->file('file'));
        } catch (ValidationException $e) {
            return $this->back('import')->withErrors([...$e->errors(), 'import_form' => collect($e->errors())->flatten()->implode(' • ')]);
        }

        return $this->back('import', ['import' => $import->id])->with('sf_toast', ['type' => 'success', 'message' => __('m11.import.uploaded')]);
    }

    private function loadImport(Request $request, DataImport $import): ?Response
    {
        if ($import->organization_id !== $request->user()->organization_id) {
            abort(404);
        }
        if (! app(DataImportService::class)->canImport($request->user(), $import->entity)) {
            return $this->denyManage();
        }

        return null;
    }

    public function remap(Request $request, DataImport $import): RedirectResponse|Response
    {
        if ($deny = $this->loadImport($request, $import)) {
            return $deny;
        }
        $request->validate(['mapping' => ['required', 'array']]);

        try {
            app(DataImportService::class)->remap($request->user(), $import, $request->input('mapping'));
        } catch (ValidationException $e) {
            return $this->back('import', ['import' => $import->id])->withErrors([...$e->errors(), 'import_form' => collect($e->errors())->flatten()->implode(' • ')]);
        }

        return $this->back('import', ['import' => $import->id]);
    }

    public function commit(Request $request, DataImport $import): RedirectResponse|Response
    {
        if ($deny = $this->loadImport($request, $import)) {
            return $deny;
        }

        try {
            $import = app(DataImportService::class)->commit($request->user(), $import);
        } catch (ValidationException $e) {
            return $this->back('import', ['import' => $import->id])->withErrors([...$e->errors(), 'import_form' => collect($e->errors())->flatten()->implode(' • ')]);
        }

        return $this->back('import', ['import' => $import->id])->with('sf_toast', ['type' => 'success', 'message' => __('m11.import.committed', ['n' => $import->imported_rows])]);
    }

    public function discard(Request $request, DataImport $import): RedirectResponse|Response
    {
        if ($deny = $this->loadImport($request, $import)) {
            return $deny;
        }

        try {
            app(DataImportService::class)->discard($request->user(), $import);
        } catch (ValidationException $e) {
            return $this->back('import')->withErrors(['import_form' => collect($e->errors())->flatten()->implode(' • ')]);
        }

        return $this->back('import')->with('sf_toast', ['type' => 'success', 'message' => __('m11.import.discarded')]);
    }

    public function errorReport(Request $request, DataImport $import): Response
    {
        if ($deny = $this->loadImport($request, $import)) {
            return $deny;
        }

        return response(app(DataImportService::class)->errorReportCsv($import), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="import-'.$import->id.'-errors.csv"',
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* طلبات التصحيح والحذف                                                  */
    /* ------------------------------------------------------------------ */

    public function storeDataRequest(Request $request): RedirectResponse|Response
    {
        if (! $this->canManage($request)) {
            return $this->denyManage();
        }
        $data = $request->validate([
            'type' => ['required', Rule::in(DataRequest::TYPES)],
            'lead_reference' => ['required', 'string', 'max:40'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $ref = trim($data['lead_reference']);
        $data['opportunity_id'] = preg_match('/^L-\d{4}-(\d+)$/i', $ref, $m) ? (int) $m[1] : (ctype_digit($ref) ? (int) $ref : 0);

        try {
            app(DataRequestService::class)->create($request->user(), $data);
        } catch (ValidationException $e) {
            return $this->back('data')->withErrors([...$e->errors(), 'data_form' => collect($e->errors())->flatten()->implode(' • ')])->withInput()->withFragment('data-requests');
        }

        return $this->back('data')->with('sf_toast', ['type' => 'success', 'message' => __('m11.data.created')])->withFragment('data-requests');
    }

    public function reviewDataRequest(Request $request, DataRequest $dataRequest): RedirectResponse|Response
    {
        if (! $this->canManage($request)) {
            return $this->denyManage();
        }
        if ($dataRequest->organization_id !== $request->user()->organization_id) {
            abort(404);
        }
        $data = $request->validate([
            'action' => ['required', Rule::in(['approve', 'reject', 'resolve'])],
            'review_note' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            app(DataRequestService::class)->review($request->user(), $dataRequest, $data['action'], $data['review_note'] ?? null);
        } catch (ValidationException $e) {
            return $this->back('data')->withErrors([...$e->errors(), 'data_form' => collect($e->errors())->flatten()->implode(' • ')])->withFragment('data-requests');
        }

        return $this->back('data')->with('sf_toast', ['type' => 'success', 'message' => __('m11.data.reviewed')])->withFragment('data-requests');
    }

    /* ------------------------------------------------------------------ */
    /* الجلسات                                                              */
    /* ------------------------------------------------------------------ */

    public function terminateSessions(Request $request): RedirectResponse|Response
    {
        if (! $this->canManage($request)) {
            return $this->denyManage();
        }
        $data = $request->validate(['session' => ['nullable', 'string', 'size:16']]);

        $count = app(UserSessionService::class)->terminate(
            $request->user(),
            $request->hasSession() ? $request->session()->getId() : null,
            $data['session'] ?? null,
        );

        return $this->back('security')->with('sf_toast', ['type' => 'success', 'message' => __('m11.security.terminated', ['n' => $count])]);
    }
}
