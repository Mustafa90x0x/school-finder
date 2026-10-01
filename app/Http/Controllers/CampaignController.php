<?php

namespace App\Http\Controllers;

use App\Models\AdsCampaign;
use App\Models\Branch;
use App\Models\Opportunity;
use App\Services\CampaignService;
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

    private function guardScope(Request $request, AdsCampaign $campaign): bool
    {
        return $campaign->organization_id === $request->user()->organization_id;
    }

    /* ------------------------------------------------------------------ */
    /* قائمة الحملات                                                         */
    /* ------------------------------------------------------------------ */

    public function index(Request $request): View
    {
        $user = $request->user();
        $orgId = $user->organization_id;
        $filter = $request->query('status');

        $campaigns = AdsCampaign::where('organization_id', $orgId)
            ->when($filter && array_key_exists($filter, CampaignService::statuses()), fn ($q) => $q->where('status', $filter))
            ->with('author')
            ->latest('id')
            ->limit(100)
            ->get();

        return view('campaigns.index', [
            'filter' => $filter,
            'hasFilters' => (bool) $filter,
            'campaigns' => $campaigns,
            'totals' => $this->campaigns->indexTotals($orgId, $filter),
            'statuses' => CampaignService::statuses(),
            'objectives' => CampaignService::objectives(),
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

        if ($campaign === null && $step > 1) {
            return redirect()->route('campaigns.create', ['step' => 1]);
        }

        if ($campaign !== null && ($campaign->organization_id !== $orgId || $campaign->status !== 'draft')) {
            return $this->denyRecord();
        }

        return view('campaigns.create', [
            'step' => $step,
            'campaign' => $campaign,
            'grades' => CampaignService::targetGrades(),
            'branches' => Branch::where('organization_id', $orgId)->orderBy('sort')->orderBy('id')->get(),
            'channels' => CampaignService::channels(),
            'currencies' => CampaignService::currencies(),
            'objectives' => CampaignService::objectives(),
            'statuses' => CampaignService::statuses(),
            'wizard' => CampaignService::wizardSteps(),
        ]);
    }

    public function saveStep(Request $request, int $step): RedirectResponse|Response
    {
        if (! in_array($step, [1, 2, 3, 4], true)) {
            return redirect()->route('campaigns.index');
        }

        $orgId = $request->user()->organization_id;
        $campaign = $this->resolveDraft($request);

        if ($campaign !== null && ($campaign->organization_id !== $orgId || $campaign->status !== 'draft')) {
            return $this->denyRecord();
        }

        $rules = match ($step) {
            1 => [
                'name' => ['required', 'string', 'max:160'],
                'objective' => ['required', Rule::in(array_keys(CampaignService::objectives()))],
                'notes' => ['nullable', 'string', 'max:2000'],
            ],
            2 => [
                'target_grades' => ['required', 'array', 'min:1'],
                'target_grades.*' => ['required', Rule::in(CampaignService::targetGrades())],
                'target_branches' => ['required', 'array', 'min:1'],
                'target_branches.*' => ['required', 'integer'],
            ],
            3 => [
                'channels' => ['required', 'array', 'min:1'],
                'channels.*' => ['required', Rule::in(array_keys(CampaignService::channels()))],
                'budget' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
                'currency' => ['required', Rule::in(CampaignService::currencies())],
                'start_at' => ['nullable', 'date'],
                'end_at' => ['nullable', 'date', 'after_or_equal:start_at'],
                'goal_leads' => ['nullable', 'integer', 'min:0', 'max:100000'],
            ],
            4 => [
                'commit' => ['required', Rule::in(['launch', 'save'])],
            ],
        };

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'step_form' => collect($validator->errors()->all())->flatten()->implode(' • ')])->withInput();
        }

        try {
            $campaign = $this->campaigns->saveStep($request->user(), $campaign, $step, $validator->validated());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'step_form' => collect($e->errors())->flatten()->implode(' • ')])->withInput();
        }

        return match ($step) {
            1 => redirect()->route('campaigns.create', ['step' => 2, 'campaign' => $campaign->id]),
            2 => redirect()->route('campaigns.create', ['step' => 3, 'campaign' => $campaign->id]),
            3 => redirect()->route('campaigns.create', ['step' => 4, 'campaign' => $campaign->id]),
            default => ($validator->validated()['commit'] === 'launch')
                ? redirect()->route('campaigns.show', ['campaign' => $campaign])->with('sf_toast', ['type' => 'success', 'message' => __('messages.campaigns.launched')])
                : redirect()->route('campaigns.show', ['campaign' => $campaign])->with('sf_toast', ['type' => 'success', 'message' => __('messages.campaigns.created')]),
        };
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
        $tab = $request->query('tab', 'settings');
        $tab = in_array($tab, ['settings', 'performance'], true) ? $tab : 'settings';

        $stages = collect(\App\Services\OpportunityService::stages())->map(fn ($cfg, $key) => [
            'key' => $key,
            'label' => \App\Services\OpportunityService::stageLabel($key),
            'color' => $cfg['color'],
        ])->values();

        $attributed = Opportunity::where('organization_id', $orgId)
            ->where('campaign_id', $campaign->id)
            ->latest('id')
            ->limit(200)
            ->get();

        $unattributed = Opportunity::where('organization_id', $orgId)
            ->whereNull('campaign_id')
            ->latest('id')
            ->limit(200)
            ->get();

        return view('campaigns.show', [
            'tab' => $tab,
            'campaign' => $campaign,
            'kpis' => $this->campaigns->kpis($campaign),
            'attributed' => $attributed,
            'unattributed' => $unattributed,
            'branches' => Branch::where('organization_id', $orgId)->get()->keyBy('id'),
            'channels' => CampaignService::channels(),
            'objectives' => CampaignService::objectives(),
            'statuses' => CampaignService::statuses(),
            'currencies' => CampaignService::currencies(),
            'stages' => $stages,
        ]);
    }

    public function updateSettings(Request $request, AdsCampaign $campaign): RedirectResponse|Response
    {
        if (! $this->guardScope($request, $campaign)) {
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
        if (! $this->guardScope($request, $campaign)) {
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
        if (! $this->guardScope($request, $campaign)) {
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
        if (! $this->guardScope($request, $campaign)) {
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
        if (! $this->guardScope($request, $campaign)) {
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