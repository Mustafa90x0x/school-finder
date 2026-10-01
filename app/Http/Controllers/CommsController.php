<?php

namespace App\Http\Controllers;

use App\Models\DeliveryLog;
use App\Models\MessageTemplate;
use App\Models\Opportunity;
use App\Services\CommsService;
use App\Services\PermissionScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class CommsController extends Controller
{
    public function __construct(private CommsService $comms)
    {
    }

    private function denyRecord(): Response
    {
        return response()->view('errors.permission', [
            'module' => 'M12',
            'requiredPermission' => 'm12.record',
            'record' => true,
        ], 403);
    }

    private function scopeOpportunities(Request $request): \Illuminate\Support\Collection
    {
        $user = $request->user();

        return PermissionScopeService::coversAllBranches($user, $user->organization_id)
            ? Opportunity::where('organization_id', $user->organization_id)->get()
            : Opportunity::whereIn('branch_id', PermissionScopeService::branchScope($user, $user->organization_id))->get();
    }

    /* ------------------------------------------------------------------ */
    /* القائمة (3 تبويبات: القنوات / القوالب / سجل التسليم)                   */
    /* ------------------------------------------------------------------ */

    public function index(Request $request): View
    {
        $user = $request->user();
        $orgId = $user->organization_id;

        $tab = $request->query('tab', 'channels');
        $activeTab = in_array($tab, ['channels', 'templates', 'deliveries'], true) ? $tab : 'channels';

        $channelFilter = $request->query('channel');
        $statusFilter = $request->query('status');

        $channels = collect(CommsService::channels())->map(fn ($cfg, $key) => [
            'key' => $key,
            'label' => CommsService::channelLabel($key),
            'color' => $cfg['color'] ?? 'gray',
            'enabled' => CommsService::enabledChannelsFor($orgId)[$key],
        ]);

        $templates = MessageTemplate::where('organization_id', $orgId)
            ->when($channelFilter && in_array($channelFilter, CommsService::channelKeys(), true), fn ($q) => $q->where('channel', $channelFilter))
            ->with('approver')
            ->orderBy('is_approved')
            ->orderByDesc('id')
            ->get();

        $deliveries = DeliveryLog::where('organization_id', $orgId)
            ->when($channelFilter && in_array($channelFilter, CommsService::channelKeys(), true), fn ($q) => $q->where('channel', $channelFilter))
            ->when($statusFilter && in_array($statusFilter, array_keys(CommsService::deliveryStatuses()), true), fn ($q) => $q->where('status', $statusFilter))
            ->with(['opportunity', 'application', 'template'])
            ->orderByDesc('id')
            ->limit(60)
            ->get();

        $totals = [
            'channels_on' => $channels->where('enabled', true)->count(),
            'templates' => $templates->count(),
            'approved' => $templates->where('is_approved', true)->count(),
            'today' => DeliveryLog::where('organization_id', $orgId)->whereDate('created_at', today())->count(),
            'failed' => DeliveryLog::where('organization_id', $orgId)->where('status', 'failed')->count(),
        ];

        return view('communications.index', [
            'tab' => $activeTab,
            'channels' => $channels,
            'templates' => $templates,
            'deliveries' => $deliveries,
            'opportunities' => $this->scopeOpportunities($request),
            'scenarios' => CommsService::scenarios(),
            'deliveryStatuses' => CommsService::deliveryStatuses(),
            'channelFilter' => $channelFilter,
            'statusFilter' => $statusFilter,
            'hasFilters' => (bool) $channelFilter || (bool) $statusFilter,
            'totals' => $totals,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* القنوات                                                              */
    /* ------------------------------------------------------------------ */

    public function toggleChannel(Request $request, string $channel): RedirectResponse
    {
        $user = $request->user();

        $validator = Validator::make(['channel' => $channel] + $request->only('enabled'), [
            'channel' => ['required', Rule::in(CommsService::channelKeys())],
            'enabled' => ['required', 'boolean'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $this->comms->setChannelEnabled($user, $channel, (bool) $validator->validated()['enabled']);

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.comms.channel_updated')]);
    }

    /* ------------------------------------------------------------------ */
    /* القوالب                                                              */
    /* ------------------------------------------------------------------ */

    public function storeTemplate(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:120'],
            'scenario' => ['required', Rule::in(CommsService::scenarios())],
            'channel' => ['required', Rule::in(CommsService::channelKeys())],
            'subject' => ['nullable', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'template_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        $template = $this->comms->createTemplate($user, $validator->validated());

        return redirect()->route('communications.index', ['tab' => 'templates'])
            ->with('sf_toast', ['type' => 'success', 'message' => __('messages.comms.template_created')]);
    }

    public function approveTemplate(Request $request, MessageTemplate $template): RedirectResponse|Response
    {
        $user = $request->user();

        if ($template->organization_id !== $user->organization_id) {
            return $this->denyRecord();
        }

        try {
            $this->comms->approveTemplate($user, $template);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.comms.template_approved')]);
    }

    /* ------------------------------------------------------------------ */
    /* سجل التسليم                                                          */
    /* ------------------------------------------------------------------ */

    public function send(Request $request): RedirectResponse
    {
        $user = $request->user();
        $templateId = $request->input('template_id');
        $template = MessageTemplate::find($templateId);

        $validator = Validator::make($request->all(), [
            'template_id' => ['required', 'integer', 'exists:message_templates,id'],
            'channel' => ['required', Rule::in(CommsService::channelKeys())],
            'opportunity_id' => ['nullable', 'integer', 'exists:opportunities,id'],
        ]);

        if ($validator->fails() || $template === null) {
            return back()->withErrors([...$validator->errors()->toArray(), 'send_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        try {
            $log = $this->comms->send(
                $user,
                $template,
                $validator->validated()['channel'],
                $validator->validated()['opportunity_id'] ?? null,
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'send_form' => collect($e->errors())->implode(' • ')])->withInput();
        }

        return redirect()->route('communications.index', ['tab' => 'deliveries'])
            ->with('sf_toast', ['type' => 'success', 'message' => __('messages.comms.delivery_sent') . ' #' . $log->id]);
    }

    public function updateStatus(Request $request, DeliveryLog $delivery): RedirectResponse|Response
    {
        $user = $request->user();

        if ($delivery->organization_id !== $user->organization_id) {
            return $this->denyRecord();
        }

        $validator = Validator::make($request->all(), [
            'status' => ['required', Rule::in(array_keys(CommsService::deliveryStatuses()))],
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        try {
            $this->comms->updateStatus($user, $delivery, $validator->validated()['status']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.comms.status_updated')]);
    }
}