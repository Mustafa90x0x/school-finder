<?php

namespace App\Http\Controllers;

use App\Models\AdsCampaign;
use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Opportunity;
use App\Services\CampaignService;
use App\Services\PermissionScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class CampaignController extends Controller
{
    public function __construct(private CampaignService $campaigns)
    {
    }

    private function denyRecord(): Response
    {
        return response()->view('errors.permission', [
            'module' => 'M07',
            'requiredPermission' => 'm07.record',
            'record' => true,
        ], 403);
    }

    /** الحملة في مؤسسة المستخدم وضمن نطاق فروعه. */
    private function guardScope(Request $request, AdsCampaign $campaign): bool
    {
        return app(\App\Services\Ads\CampaignOpsService::class)->canSee($request->user(), $campaign);
    }

    /** إجراء كتابة: نطاق + صلاحية سجل M07. */
    private function guardWrite(Request $request, AdsCampaign $campaign): bool
    {
        return $this->guardScope($request, $campaign) && \App\Services\Ads\CampaignOpsService::canManage($request->user());
    }

    private function canEdit(Request $request, ?AdsCampaign $campaign): bool
    {
        return \App\Services\Ads\CampaignOpsService::canManage($request->user())
            && ($campaign === null || $this->guardScope($request, $campaign));
    }

    /* ------------------------------------------------------------------ */
    /* قائمة الحملات                                                         */
    /* ------------------------------------------------------------------ */

    public function index(Request $request): View|Response
    {
        $user = $request->user();
        $orgId = $user->organization_id;
        $ops = app(\App\Services\Ads\CampaignOpsService::class);
        $ops->expireDue($orgId);

        // ?status= القديم يبقى صالحاً (draft/active/paused/ended/archived) ويُقرأ كحالة معروضة.
        $legacy = ['archived' => 'ended'];
        $stateIn = $request->query('state', $request->query('status'));
        $stateIn = $legacy[$stateIn] ?? $stateIn;

        $v = Validator::make([
            'state' => $stateIn,
            'package' => $request->query('package'),
            'branch' => $request->query('branch'),
            'stage' => $request->query('stage'),
            'month' => $request->query('month'),
        ], [
            'state' => ['nullable', Rule::in(['active', 'draft', 'paused', 'ended', 'blocked'])],
            'package' => ['nullable', Rule::in([...array_keys(CampaignService::packages()), 'none'])],
            'branch' => ['nullable', 'integer'],
            'stage' => ['nullable', Rule::in(CampaignService::stages())],
            'month' => ['nullable', 'date_format:Y-m'],
        ]);
        // مرشح غير صالح يُهمل (لا خطأ صامت يُخفي القائمة).
        $f = collect($v->getData())->filter(fn ($val, $k) => filled($val) && ! $v->errors()->has($k))->all();

        $listing = $ops->listing($user, $f);
        $rows = $listing['rows'];

        if ($request->query('format') === 'csv') {
            if (! PermissionScopeService::can($user, 'M07', 'export')) {
                return response()->view('errors.permission', ['module' => 'M07', 'requiredPermission' => 'm07.export'], 403);
            }
            $csv = $ops->exportCsv($rows, $ops->results($orgId, $rows->pluck('id')->all()));

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="'.__('m07.export.filename').'-'.now()->format('Ymd').'.csv"',
            ]);
        }

        $perPage = 10;
        $page = max(1, (int) $request->query('page', 1));
        $paginator = new \Illuminate\Pagination\LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(), $rows->count(), $perPage, $page,
            ['path' => route('campaigns.index'), 'query' => $request->except('page')],
        );

        $branchIds = $ops->branchIds($user);
        $months = $ops->visibleQuery($user)->whereNotNull('start_at')->pluck('start_at')
            ->map(fn ($d) => $d->format('Y-m'))->push(now()->format('Y-m'))->unique()->sortDesc()->values();

        return view('campaigns.index', [
            'paginator' => $paginator,
            'results' => $ops->results($orgId, $paginator->getCollection()->pluck('id')->all()),
            'counts' => $listing['counts'],
            'total' => $listing['total'],
            'filters' => $f,
            'filtered' => $rows->count(),
            'hasFilters' => $f !== [],
            'resumeStep' => fn (AdsCampaign $c) => $this->campaigns->nextStep($c),
            'packages' => CampaignService::packages(),
            'stages' => CampaignService::stages(),
            'months' => $months,
            'branches' => Branch::where('organization_id', $orgId)
                ->when($branchIds !== null, fn ($q) => $q->whereIn('id', $branchIds ?: [0]))
                ->orderBy('sort')->orderBy('id')->get(['id', 'name']),
            'canManage' => \App\Services\Ads\CampaignOpsService::canManage($user),
            'canExport' => PermissionScopeService::can($user, 'M07', 'export'),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* معالج الإنشاء (4 خطوات)                                               */
    /* ------------------------------------------------------------------ */

    public function create(Request $request, int $step): View|RedirectResponse|Response
    {
        if (! in_array($step, [1, 2, 3, 4], true)) {
            return redirect()->route('campaigns.index');
        }

        $orgId = $request->user()->organization_id;
        $campaign = $this->resolveDraft($request);

        if ($campaign !== null && ($campaign->organization_id !== $orgId || $campaign->status !== 'draft')) {
            return $this->denyRecord();
        }
        // إنشاء حملة وتعديلها إذن «سجل» (m07.record)، والمسودة ضمن نطاق فروع المستخدم.
        if (! $this->canEdit($request, $campaign)) {
            return $this->denyRecord();
        }

        // خطوة لم تكتمل الخطوات قبلها لا تُفتح: يُعاد المستخدم إلى أول خطوة ناقصة
        // مع بيان السبب، بدل أن يُرمى صامتاً إلى «الأساسيات».
        $steps = $this->campaigns->stepStates($campaign);

        if (! $steps[$step]['reachable']) {
            $target = $this->campaigns->nextStep($campaign);

            return redirect()
                ->route('campaigns.create', array_filter(['step' => $target, 'campaign' => $campaign?->id]))
                ->with('sf_toast', ['type' => 'info', 'message' => __('messages.campaigns.wizard.step_locked', [
                    'step' => __('messages.campaigns.steps.'.$target),
                ])]);
        }

        return view('campaigns.create', $this->wizardViewData($request, $campaign, $step, $steps));
    }

    /** بيانات عرض المعالج — تُستخدم أيضاً في تعديل حملة منشورة (CampaignOpsController::edit). */
    public function wizardViewData(Request $request, ?AdsCampaign $campaign, int $step, array $steps = []): array
    {
        $user = $request->user();
        $orgId = $user->organization_id;
        $branchIds = PermissionScopeService::coversAllBranches($user, $orgId)
            ? null
            : (PermissionScopeService::branchScope($user, $orgId) ?? []);

        return [
            'step' => $step,
            'steps' => $steps,
            'campaign' => $campaign,
            'stepMissing' => $campaign ? $this->campaigns->wizardMissing($campaign) : [],
            'branches' => Branch::where('organization_id', $orgId)
                ->when($branchIds !== null, fn ($q) => $q->whereIn('id', $branchIds))
                ->orderBy('sort')->orderBy('id')->get(['id', 'name']),
            'years' => AcademicYear::where('organization_id', $orgId)->orderByDesc('sort')->get(['id', 'name', 'is_current']),
            'outcomes' => CampaignService::outcomes(),
            'ctas' => CampaignService::ctas(),
            'stages' => CampaignService::stages(),
            'curricula' => CampaignService::curricula(),
            'geo' => CampaignService::geography($orgId),
            'channels' => CampaignService::channels(),
            'currencies' => CampaignService::currencies(),
            'organizationName' => $user->organization?->name,
            // عملة المؤسسة (S01) افتراضاً حتى تُحفظ الباقة؛ عمود الجدول افتراضه SAR.
            'orgCurrency' => $user->organization ? (string) (new \App\Services\SettingService)->get($user->organization, 'currency') : 'EGP',
            'packages' => CampaignService::packages(),
            'templates' => config('schoolfinder.campaigns.creative_templates', []),
            'allowedCtas' => CampaignService::ctasFor($campaign?->outcome),
            'defaultLanding' => $campaign ? CampaignService::defaultLanding($campaign, $user->organization?->slug) : null,
            'pathEnabled' => $campaign ? $this->campaigns->pathEnabled($campaign, $user->organization) : false,
            'paymentMethods' => \App\Models\PaymentMethod::where('organization_id', $orgId)->orderByDesc('is_default')->get(),
            'canPay' => CampaignService::canPay($user),
            'maxDays' => CampaignService::maxDays(),
            // أيام «محجوزة بالكامل» لكل باقة خلال 120 يوماً قادمة (تقويم الجدولة).
            'bookedDays' => $step === 3 ? collect(CampaignService::packages())->keys()->mapWithKeys(fn ($p) => [
                $p => $this->campaigns->bookedDays($p, now(), now()->addDays(120), $campaign?->id),
            ])->all() : [],
            'launchChecks' => $campaign && $step === 4 ? $this->campaigns->launchChecks($campaign) : [],
            'gatewayConnected' => \App\Services\Ads\CampaignOpsService::gatewayConnected(),
            'invoice' => $campaign?->invoice_id ? \App\Models\Invoice::whereKey($campaign->invoice_id)->first() : null,
            'mode' => 'create',
        ];
    }

    /**
     * حفظ خطوة. «intent=next» يتحقق من الخطوة كاملة وينتقل إلى التالية؛
     * «intent=draft» (حفظ كمسودة) يشترط اسم الحملة فقط ويعود إلى قائمة الحملات.
     */
    public function saveStep(Request $request, int $step): RedirectResponse|Response
    {
        if (! in_array($step, [1, 2, 3, 4], true)) {
            return redirect()->route('campaigns.index');
        }

        $user = $request->user();
        $orgId = $user->organization_id;
        $campaign = $this->resolveDraft($request);

        if ($campaign !== null && ($campaign->organization_id !== $orgId || $campaign->status !== 'draft')) {
            return $this->denyRecord();
        }

        if (! $this->canEdit($request, $campaign)) {
            return $this->denyRecord();
        }

        if ($campaign === null && $step > 1) {
            return redirect()->route('campaigns.create', ['step' => 1]);
        }

        // تعارض تعديل: حُفظت المسودة بعد فتح هذه الصفحة — لا يُكتب فوق تعديل الآخر.
        if ($campaign !== null && $request->filled('loaded_at')
            && $campaign->updated_at && $campaign->updated_at->timestamp > (int) $request->input('loaded_at')) {
            return back()->withErrors(['conflict' => __('m07.wizard.stale')]);
        }

        // الفرع المختار ضمن نطاق فروع المستخدم.
        if ($step === 1 && $request->filled('branch_id')) {
            $scope = app(\App\Services\Ads\CampaignOpsService::class)->branchIds($user);
            if ($scope !== null && ! in_array((int) $request->input('branch_id'), $scope, true)) {
                return back()->withErrors(['branch_id' => __('m07.wizard.branch_scope'), 'step_form' => __('m07.wizard.branch_scope')])->withInput();
            }
        }

        $draft = $request->input('intent') === 'draft';
        $need = $draft ? 'nullable' : 'required';
        $geo = CampaignService::geography($request->user()->organization_id);

        $rules = match ($step) {
            1 => [
                'name' => ['required', 'string', 'min:2', 'max:160'],
                'outcome' => [$need, Rule::in(array_keys(CampaignService::outcomes()))],
                'branch_id' => [$need, 'integer'],
                'academic_year_id' => [$need, 'integer'],
                'governorate' => [$need, Rule::in(array_keys($geo))],
                'area' => [
                    Rule::requiredIf(fn () => ! $draft && ($geo[$request->input('governorate')] ?? []) !== []),
                    'nullable', 'string', 'max:60',
                ],
                'neighborhoods' => ['nullable', 'array'],
                'neighborhoods.*' => ['string', 'max:60'],
                'stages' => [$need, 'array', $draft ? 'min:0' : 'min:1'],
                'stages.*' => [Rule::in(CampaignService::stages())],
                'curricula' => ['nullable', 'array'],
                'curricula.*' => [Rule::in(CampaignService::curricula())],
            ],
            2 => [
                'headline' => [$need, 'string', 'max:60'],
                'body' => [$need, 'string', 'max:150'],
                'cta' => [$need, Rule::in(CampaignService::ctasFor($campaign?->outcome))],
                'landing_url' => ['nullable', 'string', 'max:255'],
                'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:'.config('schoolfinder.campaigns.image.max_kb', 5120)],
            ],
            3 => [
                'package' => [$need, Rule::in(array_keys(CampaignService::packages()))],
                'start_at' => [$need, 'nullable', 'date', 'after_or_equal:today'],
                'end_at' => [$need, 'nullable', 'date', 'after_or_equal:start_at'],
                'payment_method_id' => [
                    Rule::requiredIf(fn () => ! $draft && CampaignService::canPay($user) && $campaign?->paid_at === null),
                    'nullable', 'integer',
                    Rule::exists('payment_methods', 'id')->where('organization_id', $orgId),
                ],
            ],
            4 => [
                'commit' => ['required', Rule::in(['launch', 'save'])],
            ],
        };

        $validator = Validator::make($request->all(), $rules, [], [...__('messages.campaigns.wizard_attributes'), 'today' => app()->getLocale() === 'ar' ? 'اليوم' : 'today']);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'step_form' => collect($validator->errors()->all())->flatten()->implode(' • ')])->withInput();
        }

        $data = $validator->validated();

        try {
            $campaign = match ($step) {
                1 => $this->campaigns->saveTargeting($user, $campaign, $data),
                2 => $this->campaigns->saveCreative($user, $campaign, $this->withImage($request, $campaign, $data)),
                3 => $this->campaigns->savePackage($user, $campaign, $data, ! $draft),
                4 => $campaign,
            };

            if ($step === 4 && $data['commit'] === 'launch') {
                // النشر يشترط اكتمال الخطوات الثلاث في المعالج، لا الحد الأدنى لعقد الـ API فقط.
                if (($missing = $this->campaigns->wizardMissing($campaign)) !== []) {
                    return back()->withErrors(['step_form' => __('messages.campaigns.launch_incomplete').' — '.implode('، ', $missing)]);
                }
                // شروط الإطلاق الأربعة (التصميم): اسم صالح · الفرع متاح · المسار مفعّل · دفع الباقة.
                $failed = array_keys(array_filter($this->campaigns->launchChecks($campaign), fn ($ok) => ! $ok));
                if ($failed !== []) {
                    return back()->withErrors(['step_form' => __('messages.campaigns.launch_incomplete').' — '
                        .implode('، ', array_map(fn ($k) => __('messages.campaigns.review.checks.'.$k), $failed))]);
                }
                $campaign = $this->campaigns->launch($user, $campaign);
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'step_form' => collect($e->errors())->flatten()->implode(' • ')])->withInput();
        }

        if ($draft) {
            return redirect()->route('campaigns.index')
                ->with('sf_toast', ['type' => 'success', 'message' => __('messages.campaigns.wizard.draft_saved', ['name' => $campaign->name])]);
        }

        return match ($step) {
            1, 2, 3 => redirect()->route('campaigns.create', ['step' => $step + 1, 'campaign' => $campaign->id]),
            default => $data['commit'] === 'launch'
                ? redirect()->route('campaigns.show', ['campaign' => $campaign])->with('sf_toast', ['type' => 'success', 'message' => __('messages.campaigns.launched')])
                : redirect()->route('campaigns.show', ['campaign' => $campaign])->with('sf_toast', ['type' => 'success', 'message' => __('messages.campaigns.created')]),
        };
    }

    /**
     * صورة الإعلان (الخطوة 2): JPG/PNG حتى 5 ميغابايت بنسبة 1.91:1 تقريباً، على القرص الخاص
     * وتُعرض عبر campaigns.image بعد التحقق من المؤسسة.
     */
    private function withImage(Request $request, AdsCampaign $campaign, array $data): array
    {
        unset($data['image']);
        $file = $request->file('image');
        if (! $file) {
            return $data;
        }

        return $data + ['image_path' => $this->campaigns->storeImage($request->user(), $campaign, $file)->image_path];
    }

    public function image(Request $request, AdsCampaign $campaign)
    {
        if (! $this->guardScope($request, $campaign) || ! $campaign->image_path
            || ! \Illuminate\Support\Facades\Storage::disk('local')->exists($campaign->image_path)) {
            abort(404);
        }

        return \Illuminate\Support\Facades\Storage::disk('local')->response($campaign->image_path, null, ['Cache-Control' => 'private, max-age=300']);
    }

    private function resolveDraft(Request $request): ?AdsCampaign
    {
        $draftId = $request->query('campaign') ?? $request->input('campaign_id');

        if (blank($draftId)) {
            return null;
        }

        return AdsCampaign::where('id', $draftId)->first();
    }

    /* ------------------------------------------------------------------ */
    /* ملف الحملة                                                             */
    /* ------------------------------------------------------------------ */

    public function show(Request $request, AdsCampaign $campaign): View|Response
    {
        if (! $this->guardScope($request, $campaign)) {
            return $this->denyRecord();
        }

        $user = $request->user();
        $orgId = $user->organization_id;
        $ops = app(\App\Services\Ads\CampaignOpsService::class);
        $ops->expireDue($orgId);
        $campaign = $ops->syncPayment($campaign->fresh());

        // ملف الحملة (M07 S03): «الملخص والأداء · الباقة والمحتوى والاستهداف». المسودة بلا أداء بعد، فتفتح على الإعداد.
        $default = $campaign->status === 'draft' ? 'settings' : 'performance';
        $tab = $request->query('tab', $default);
        $tab = in_array($tab, ['settings', 'performance'], true) ? $tab : $default;

        $attributed = Opportunity::where('organization_id', $orgId)
            ->where('campaign_id', $campaign->id)
            ->latest('id')
            ->limit(200)
            ->get();

        $branchIds = $ops->branchIds($user);
        $unattributed = Opportunity::where('organization_id', $orgId)
            ->whereNull('campaign_id')
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds ?: [0]))
            ->latest('id')
            ->limit(200)
            ->get();

        $org = $user->organization;

        return view('campaigns.show', [
            'tab' => $tab,
            'campaign' => $campaign->load(['branch', 'academicYear']),
            'state' => $ops->displayState($campaign, $org),
            'perf' => $ops->performance($campaign),
            'kpis' => $this->campaigns->kpis($campaign),
            'attributed' => $attributed,
            'unattributed' => $unattributed,
            'creatives' => $ops->creatives($campaign),
            'versions' => $campaign->versions()->with('author:id,name')->latest('version')->limit(20)->get(),
            'canManage' => \App\Services\Ads\CampaignOpsService::canManage($user),
            'upgradeBlocker' => $ops->upgradeBlocker($user, $campaign),
            'upgradeTargets' => collect(\App\Services\Ads\CampaignOpsService::upgradeTargets($campaign->package))
                ->mapWithKeys(fn ($p) => [$p => \App\Services\Ads\CampaignOpsService::upgradeAmount($campaign, $p)])->all(),
            'paymentMethods' => \App\Models\PaymentMethod::where('organization_id', $orgId)->orderByDesc('is_default')->get(),
            'gatewayConnected' => \App\Services\Ads\CampaignOpsService::gatewayConnected(),
            'pendingInvoice' => $campaign->pending_invoice_id ? \App\Models\Invoice::find($campaign->pending_invoice_id) : null,
            'pathEnabled' => $this->campaigns->pathEnabled($campaign, $org),
            'resumeStep' => $campaign->status === 'draft' ? $this->campaigns->nextStep($campaign) : null,
            'packages' => CampaignService::packages(),
            'objectives' => CampaignService::objectives(),
            'currencies' => CampaignService::currencies(),
        ]);
    }

    public function updateSettings(Request $request, AdsCampaign $campaign): RedirectResponse|Response
    {
        if (! $this->guardWrite($request, $campaign)) {
            return $this->denyRecord();
        }

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:160'],
            'objective' => ['required', Rule::in(array_keys(CampaignService::objectives()))],
            'notes' => ['nullable', 'string', 'max:2000'],
            'budget' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['required', Rule::in(CampaignService::currencies())],
            'start_at' => ['nullable', 'date'],
            'end_at' => ['nullable', 'date', 'after_or_equal:start_at'],
            'goal_leads' => ['nullable', 'integer', 'min:0'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'settings_form' => collect($validator->errors()->all())->flatten()->implode(' • ')])->withInput();
        }

        $this->campaigns->updateSettings($request->user(), $campaign, $validator->validated());

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.campaigns.settings_updated')]);
    }

    public function status(Request $request, AdsCampaign $campaign, string $action): RedirectResponse|Response
    {
        if (! $this->guardWrite($request, $campaign)) {
            return $this->denyRecord();
        }

        $allowed = [
            'launch' => 'launched',
            'pause' => 'paused',
            'resume' => 'resumed',
            'end' => 'ended',
            'archive' => 'archived',
        ];

        if (! array_key_exists($action, $allowed)) {
            return $this->denyRecord();
        }

        try {
            match ($action) {
                'launch' => $this->campaigns->launch($request->user(), $campaign),
                'pause' => $this->campaigns->pause($request->user(), $campaign),
                'resume' => $this->campaigns->resume($request->user(), $campaign),
                'end' => $this->campaigns->end($request->user(), $campaign),
                'archive' => $this->campaigns->archive($request->user(), $campaign),
            };
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'status_form' => collect($e->errors())->flatten()->implode(' • ')]);
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.campaigns.' . $allowed[$action])]);
    }

    public function destroy(Request $request, AdsCampaign $campaign): RedirectResponse|Response
    {
        if (! $this->guardWrite($request, $campaign)) {
            return $this->denyRecord();
        }

        try {
            $this->campaigns->deleteDraft($request->user(), $campaign);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'status_form' => collect($e->errors())->flatten()->implode(' • ')]);
        }

        return redirect()->route('campaigns.index')->with('sf_toast', ['type' => 'success', 'message' => __('messages.campaigns.deleted')]);
    }

    public function attribute(Request $request, AdsCampaign $campaign): RedirectResponse|Response
    {
        if (! $this->guardWrite($request, $campaign)) {
            return $this->denyRecord();
        }

        $validator = Validator::make($request->all(), [
            'opportunity_ids' => ['required', 'array', 'min:1'],
            'opportunity_ids.*' => ['required', 'integer'],
        ]);

        $errors = $validator->validated()['opportunity_ids'] ?? [];

        try {
            $count = $this->campaigns->attribute($request->user(), $campaign, $errors);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'attribution_form' => collect($e->errors())->flatten()->implode(' • ')]);
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.campaigns.attributed') . ' (' . $count . ')']);
    }

    public function unattribute(Request $request, AdsCampaign $campaign): RedirectResponse|Response
    {
        if (! $this->guardWrite($request, $campaign)) {
            return $this->denyRecord();
        }

        $validator = Validator::make($request->all(), [
            'opportunity_ids' => ['required', 'array', 'min:1'],
            'opportunity_ids.*' => ['required', 'integer'],
        ]);

        $ids = $validator->validated()['opportunity_ids'] ?? [];

        try {
            $count = $this->campaigns->unattribute($request->user(), $campaign, $ids);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'attribution_form' => collect($e->errors())->flatten()->implode(' • ')]);
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.campaigns.unattributed') . ' (' . $count . ')']);
    }
}