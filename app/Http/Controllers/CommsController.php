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

    /** كل كتابة في M12 تحتاج m12.record (الشاشة وحدها للقراءة). */
    private function denyWrite(Request $request): ?Response
    {
        return PermissionScopeService::can($request->user(), 'M12', 'record') ? null : $this->denyRecord();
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

    public function index(Request $request, \App\Services\SettingService $settings, \App\Services\Comms\CommsProviderRegistry $providers, \App\Services\Comms\TemplateRenderer $renderer): View
    {
        $user = $request->user();
        $orgId = $user->organization_id;
        $organization = $user->organization;

        $tab = $request->query('tab', 'channels');
        $activeTab = in_array($tab, ['channels', 'templates', 'deliveries'], true) ? $tab : 'channels';

        $channelFilter = in_array($request->query('channel'), CommsService::channelKeys(), true) ? $request->query('channel') : null;
        $statusFilter = in_array($request->query('status'), array_keys(CommsService::deliveryStatuses()), true) ? $request->query('status') : null;
        $periodFilter = in_array($request->query('period'), ['today', '7d', '30d'], true) ? $request->query('period') : null;

        $enabled = CommsService::enabledChannelsFor($orgId);
        $rows = \App\Models\CommChannel::where('organization_id', $orgId)->get()->keyBy('key');

        // قنوات التصميم بترتيبه: البريد · WhatsApp · SMS (الهاتف قناة استفسار لا قالب، فلا تظهر هنا).
        $channels = collect(['email', 'whatsapp', 'sms'])
            ->filter(fn ($key) => in_array($key, CommsService::channelKeys(), true))
            ->map(fn ($key) => [
                'key' => $key,
                'label' => CommsService::channelLabel($key),
                'enabled' => (bool) ($enabled[$key] ?? false),
                'blockedBySettings' => $organization ? ! (bool) $settings->get($organization, 'channel_'.$key) : false,
                'sender' => $rows[$key]->sender ?? null,
                'notes' => $rows[$key]->notes ?? null,
                'provider' => $providers->status($key),
            ])->values();

        $templates = MessageTemplate::where('organization_id', $orgId)
            ->when($channelFilter, fn ($q) => $q->where('channel', $channelFilter))
            ->with('approver')
            ->orderBy('is_approved')
            ->orderByDesc('id')
            ->get();

        // القالب الواحد قد يُكتب لأكثر من قناة: يُعرض صفاً واحداً «بريد + WhatsApp».
        $reminderLead = $organization ? $settings->adoptedValue($organization, 'reminder_lead_min') : null;
        $allTemplates = MessageTemplate::where('organization_id', $orgId)->orderByDesc('id')->get();
        $groupTemplates = fn ($list) => $list
            ->groupBy(fn ($t) => $t->scenario.'|'.$t->name)
            ->map(function ($group) use ($reminderLead, $providers) {
                $first = $group->first();
                $trigger = CommsService::trigger((string) $first->scenario);
                $approvalStates = $group->map(fn ($t) => $providers->templateApprovalState((string) $t->channel))->unique()->values();

                return [
                    'key' => $first->scenario.'|'.$first->name,
                    'name' => $first->name,
                    'scenario' => $first->scenario,
                    'channels' => $group->pluck('channel')->unique()
                        ->sortBy(fn ($c) => array_search($c, ['email', 'whatsapp', 'sms', 'phone'], true))->values()->all(),
                    'active' => $group->contains('is_active', true),
                    'approved' => $group->every(fn ($t) => $t->is_approved),
                    'items' => $group->values(),
                    'variables' => \App\Services\Comms\TemplateRenderer::variables(...$group->flatMap(fn ($t) => [$t->subject, $t->body])->all()),
                    'unknown' => $group->flatMap(fn ($t) => \App\Services\Comms\TemplateRenderer::unknownVariables($t))->unique()->values()->all(),
                    // حالة اعتماد الموفر: الأسوأ بين القنوات (غير متصل ← لا يحتاج).
                    'provider_approval' => $approvalStates->contains('provider_not_connected') ? 'provider_not_connected'
                        : ($approvalStates->contains('not_submitted') ? 'not_submitted' : 'not_required'),
                    'trigger' => $trigger,
                    'trigger_label' => match ($trigger['key']) {
                        'before_visit' => $reminderLead
                            ? __('m12.templates.trigger.before_visit', ['time' => $this->leadTime((int) $reminderLead)])
                            : __('m12.templates.trigger.before_visit_pending'),
                        default => __('m12.templates.trigger.'.$trigger['key']),
                    },
                    'note' => match ($first->scenario) {
                        'acceptance' => __('messages.comms.ui.needs_send_permission'),
                        'visit_reminder' => $reminderLead
                            ? __('messages.comms.ui.before', ['time' => $this->leadTime((int) $reminderLead)])
                            : __('messages.comms.ui.before_pending'),
                        default => null,
                    },
                    // التوقيت غير معتمد بعد ← رابط إلى شاشة «قواعد الزيارة» المالكة له.
                    'note_url' => $first->scenario === 'visit_reminder' && ! $reminderLead
                        ? route('settings.index', ['tab' => 'visits']) : null,
                ];
            })->values();
        $templateGroups = $groupTemplates($allTemplates);
        $filteredGroups = $channelFilter ? $groupTemplates($allTemplates->where('channel', $channelFilter)) : $templateGroups;

        // معاينة القالب: القالب المختار (?preview=) أو أول قالب، بمتغيرات من سجل حقيقي داخل النطاق.
        $previewTemplate = $request->filled('preview')
            ? $allTemplates->firstWhere('id', (int) $request->query('preview'))
            : $filteredGroups->first()['items'][0] ?? null;
        $scopeOpportunities = $this->scopeOpportunities($request);
        $previewRecord = $request->filled('record')
            ? $scopeOpportunities->firstWhere('id', (int) $request->query('record'))
            : $scopeOpportunities->sortByDesc('id')->first(fn ($o) => filled($o->guardian_name)) ?? $scopeOpportunities->sortByDesc('id')->first();
        $preview = null;
        if ($previewTemplate) {
            $siblings = $allTemplates->filter(fn ($t) => $t->scenario === $previewTemplate->scenario && $t->name === $previewTemplate->name)->values();
            $preview = [
                'template' => $previewTemplate,
                'record' => $previewRecord,
                // اعتمادان منفصلان: داخلي (is_approved) واعتماد الموفر لقناة القالب — يُعرضان معًا بوضوح.
                'items' => $siblings->map(fn ($t) => [
                    'template' => $t,
                    'rendered' => $renderer->render($t, $previewRecord),
                    'provider_approval' => $providers->templateApprovalState((string) $t->channel),
                ]),
            ];
        }

        // سجل التسليم: نطاق الفروع + المرشحات + الفترة، مرقّم.
        $deliveryBase = CommsService::scopedDeliveries($user)
            ->when($channelFilter, fn ($q) => $q->where('channel', $channelFilter));
        CommsService::applyPeriod($deliveryBase, $periodFilter ?? 'all');
        $summary = CommsService::summary(clone $deliveryBase);
        $deliveries = (clone $deliveryBase)
            ->when($statusFilter, fn ($q) => $q->where('status', $statusFilter))
            ->with(['opportunity', 'application', 'template', 'sender'])
            ->tap(fn ($q) => CommsService::orderBySendTime($q))
            ->paginate(20)
            ->withQueryString();
        $deliveryTotal = CommsService::scopedDeliveries($user)->count();

        return view('communications.index', [
            'tab' => $activeTab,
            'channels' => $channels,
            'allChannels' => collect(CommsService::channelKeys())->map(fn ($key) => ['key' => $key, 'label' => CommsService::channelLabel($key), 'enabled' => (bool) ($enabled[$key] ?? false)]),
            'inappEnabled' => $organization ? (bool) $settings->get($organization, 'channel_inapp') : false,
            'templates' => $templates,
            'templateGroups' => $templateGroups,
            'filteredGroups' => $filteredGroups,
            'preview' => $preview,
            'deliveries' => $deliveries,
            'deliveryTotal' => $deliveryTotal,
            'summary' => $summary,
            'opportunities' => $scopeOpportunities,
            'scenarios' => CommsService::scenarios(),
            'deliveryStatuses' => CommsService::deliveryStatuses(),
            'channelFilter' => $channelFilter,
            'statusFilter' => $statusFilter,
            'periodFilter' => $periodFilter,
            'hasFilters' => (bool) $channelFilter || (bool) $statusFilter || (bool) $periodFilter,
            'anyProvider' => $channels->contains(fn ($c) => $c['provider']['connected']),
            'canRecord' => PermissionScopeService::can($user, 'M12', 'record'),
            'canExport' => PermissionScopeService::can($user, 'M12', 'export'),
        ]);
    }

    /** «24 ساعة» / «90 دقيقة» من دقائق التذكير المعتمدة (S05). */
    private function leadTime(int $minutes): string
    {
        return $minutes % 60 === 0
            ? __('messages.comms.ui.hours', ['n' => intdiv($minutes, 60)])
            : __('messages.comms.ui.minutes', ['n' => $minutes]);
    }

    /** «تعديل» القناة: التفعيل والمرسل المعتمد. */
    public function updateChannel(Request $request, string $channel): RedirectResponse|Response
    {
        if ($denied = $this->denyWrite($request)) {
            return $denied;
        }

        $validator = Validator::make(['channel' => $channel] + $request->only(['enabled', 'sender', 'notes']), [
            'channel' => ['required', Rule::in(CommsService::channelKeys())],
            'enabled' => ['required', 'boolean'],
            'sender' => array_values(array_filter(['nullable', 'string', 'max:160', $channel === 'email' ? 'email' : null])),
            'notes' => ['nullable', 'string', 'max:500'],
        ], [], (array) __('messages.comms.ui.attributes'));

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'channel_form' => $channel])->withInput();
        }

        $this->comms->updateChannel($request->user(), $channel, $validator->validated());

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.comms.channel_updated')]);
    }

    /* ------------------------------------------------------------------ */
    /* القنوات                                                              */
    /* ------------------------------------------------------------------ */

    public function toggleChannel(Request $request, string $channel): RedirectResponse|Response
    {
        if ($denied = $this->denyWrite($request)) {
            return $denied;
        }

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

    public function storeTemplate(Request $request): RedirectResponse|Response
    {
        if ($denied = $this->denyWrite($request)) {
            return $denied;
        }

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
        if ($denied = $this->denyWrite($request)) {
            return $denied;
        }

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

    public function send(Request $request): RedirectResponse|Response
    {
        if ($denied = $this->denyWrite($request)) {
            return $denied;
        }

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

        $opportunityId = $validator->validated()['opportunity_id'] ?? null;
        if ($opportunityId !== null && $template->organization_id === $user->organization_id
            && ! $this->scopeOpportunities($request)->contains('id', (int) $opportunityId)) {
            return back()->withErrors(['opportunity_id' => __('messages.comms.opportunity_scope'), 'send_form' => __('messages.comms.opportunity_scope')])->withInput();
        }

        try {
            $log = $this->comms->send(
                $user,
                $template,
                $validator->validated()['channel'],
                $validator->validated()['opportunity_id'] ?? null,
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'send_form' => collect($e->errors())->flatten()->implode(' • ')])->withInput();
        }

        return redirect()->route('communications.index', ['tab' => 'deliveries'])
            ->with('sf_toast', ['type' => 'success', 'message' => __('m12.log.recorded_manual', ['id' => $log->id])]);
    }

    public function updateStatus(Request $request, DeliveryLog $delivery): RedirectResponse|Response
    {
        if ($denied = $this->denyWrite($request)) {
            return $denied;
        }

        $user = $request->user();

        if ($delivery->organization_id !== $user->organization_id
            || ! CommsService::scopedDeliveries($user)->whereKey($delivery->id)->exists()) {
            return $this->denyRecord();
        }

        $validator = Validator::make($request->all(), [
            'status' => ['required', Rule::in(array_keys(CommsService::deliveryStatuses()))],
            'failure_reason' => ['nullable', Rule::in(CommsService::failureReasons())],
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        try {
            $this->comms->updateStatus($user, $delivery, $validator->validated()['status'], $validator->validated()['failure_reason'] ?? null);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.comms.status_updated')]);
    }

    /* ------------------------------------------------------------------ */
    /* تصدير سجل التسليم (m12.export) — نفس النطاق والمرشحات المعروضة        */
    /* ------------------------------------------------------------------ */

    public function exportDeliveries(Request $request, \App\Services\AuditLogService $audit): \Symfony\Component\HttpFoundation\StreamedResponse|Response
    {
        $user = $request->user();

        if (! PermissionScopeService::can($user, 'M12', 'export')) {
            return response()->view('errors.permission', [
                'module' => 'M12',
                'requiredPermission' => 'm12.export',
                'record' => true,
            ], 403);
        }

        $validated = Validator::make($request->query(), [
            'channel' => ['nullable', Rule::in(CommsService::channelKeys())],
            'status' => ['nullable', Rule::in(array_keys(CommsService::deliveryStatuses()))],
            'period' => ['nullable', Rule::in(['today', '7d', '30d'])],
        ])->validate();

        $query = CommsService::scopedDeliveries($user)
            ->when($validated['channel'] ?? null, fn ($q, $v) => $q->where('channel', $v))
            ->when($validated['status'] ?? null, fn ($q, $v) => $q->where('status', $v));
        CommsService::applyPeriod($query, $validated['period'] ?? 'all');
        $rows = CommsService::orderBySendTime($query->with(['opportunity', 'template', 'sender']))->get();

        $audit->log('comms.deliveries_exported', 'M12', null, null, null, [
            'count' => $rows->count(),
            'filters' => array_filter($validated),
        ], $user->id, $user->organization_id);

        $filename = 'deliveries-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, (array) __('m12.log.csv_header'));
            foreach ($rows as $log) {
                fputcsv($out, [
                    $log->id,
                    $log->created_at?->format('Y-m-d H:i'),
                    $log->opportunity?->contact_name ?? '',
                    $log->recipient,
                    CommsService::channelLabel((string) $log->channel),
                    $log->template?->name ?? '',
                    CommsService::deliveryStatusLabel((string) $log->status),
                    $log->sender?->name ?? '',
                    $log->transport ? __('m12.log.transport.'.$log->transport) : '',
                    $log->failure_reason ? __('m12.log.reasons.'.$log->failure_reason) : '',
                    $log->attempts,
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
