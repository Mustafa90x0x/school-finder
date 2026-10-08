{{--
    M02 — المصادر والحملات / نتائج الحملات (PDF ص 7). شاشة تشغيل لفريق القبول: من جاء من كل حملة وأين وصل.
    الأرقام من ReportService::campaignResults (مقيَّدة بنطاق الفروع). إنشاء الحملة في M07، والتحليل في M08.
    المسودة لا تظهر لأنها لم تُعرض. نموذج الإسناد ونافذته [ ] معلّقان — لا يُخترعان هنا.
--}}
@php $r = $campaignResults; $t = $r['totals']; @endphp

@php
    $cq = request()->except(['page']);
    $cUrl = fn (string $key, $value) => route('leads.index', array_filter(array_merge($cq, ['tab' => 'campaigns', $key => $value]), fn ($v) => $v !== null && $v !== ''));
    $opts = $campaignFilterOptions ?? collect();
    $realFilters = [
        'campaign' => [__('m02.campaigns.cols.campaign'), $opts->pluck('name', 'id')->all()],
        'package' => [__('m02.campaigns.cols.package'), $opts->pluck('package')->filter()->unique()->mapWithKeys(fn ($p) => [$p => __('messages.campaigns.packages.'.$p.'.name')])->all()],
        'goal' => [__('m01m02.campaigns.f_goal'), $opts->pluck('outcome')->filter()->unique()->mapWithKeys(fn ($o) => [$o => __('messages.campaigns.outcomes.'.$o)])->all()],
        'run_status' => [__('m02.campaigns.cols.status'), $opts->pluck('status')->unique()->mapWithKeys(fn ($st) => [$st => \App\Services\CampaignService::statusLabel($st)])->all()],
        'branch' => [__('messages.leads.list.f_branch'), $branches->pluck('name', 'id')->all()],
        'year' => [__('messages.leads.list.f_year'), $years->pluck('name', 'id')->all()],
        'period' => [__('m01m02.campaigns.f_period'), \App\Support\M01M02\Periods::options()],
    ];
    $inertFilters = [
        'type' => __('m01m02.campaigns.inert.type'),
        'source' => __('m01m02.campaigns.inert.source'),
        'model' => __('m01m02.campaigns.inert.model'),
        'grade' => __('m01m02.campaigns.inert.grade'),
    ];
@endphp

<div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('messages.leads.list.filters_label') }}">
    @foreach ($realFilters as $key => [$label, $options])
        @include('leads._filter_pill', ['key' => $key, 'label' => $label, 'options' => $options, 'current' => request($key), 'url' => $cUrl])
    @endforeach
    @foreach ($inertFilters as $key => $why)
        <button type="button" class="sf-filter-pill opacity-60 cursor-not-allowed" aria-disabled="true" title="{{ $why }}">{{ __('m01m02.campaigns.inert_labels.'.$key) }} <x-icon name="chevron-down" class="w-3.5 h-3.5" /></button>
    @endforeach
</div>
<p class="text-xs text-muted">{{ __('m02.campaigns.shown', ['count' => $t['campaigns'], 'date' => $r['computed_at']->translatedFormat('j F Y')]) }}</p>
<p class="text-xs text-muted leading-relaxed">{{ __('m01m02.campaigns.filters_note') }}</p>

<div class="sf-card px-5 py-3 flex items-start gap-3 text-xs text-muted leading-relaxed">
    <x-icon name="info" class="w-4 h-4 shrink-0 mt-0.5" />
    <p>{!! __('m01m02.campaigns.note') !!}</p>
</div>

<section class="sf-card overflow-hidden" aria-label="{{ __('messages.leads.campaign_results.title') }}">
    @if ($r['rows'] === [] && $r['unattributed'] === 0)
        <x-state-empty icon="megaphone" :title="__('messages.leads.campaign_results.empty_title')" :hint="__('messages.leads.campaign_results.empty_hint')">
            <x-slot name="actions">
                <a href="{{ route('campaigns.index') }}" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('messages.leads.campaign_results.go_m07') }}</a>
            </x-slot>
        </x-state-empty>
    @else
        <div class="overflow-x-auto" tabindex="0" role="region" aria-label="{{ __('messages.leads.campaign_results.title') }}">
            <table class="sf-table w-full text-sm min-w-[64rem]">
                <thead>
                    <tr>
                        @foreach (['campaign', 'package', 'status', 'leads', 'qualified', 'visits', 'applications', 'results', 'rate', 'overdue'] as $col)
                            <th class="text-right whitespace-nowrap">{{ __('m02.campaigns.cols.'.$col) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($r['rows'] as $row)
                        <tr>
                            <td>
                                @if (\App\Services\PermissionScopeService::can(auth()->user(), 'M07', 'screen'))
                                    <a href="{{ route('campaigns.show', $row['id']) }}" class="font-semibold hover:underline">{{ $row['name'] }}</a>
                                @else
                                    <span class="font-semibold">{{ $row['name'] }}</span>
                                @endif
                                @if ($row['outcome'])
                                    <div class="text-[11px] text-muted">{{ __('m02.campaigns.outcome', ['outcome' => __('messages.campaigns.outcomes.'.$row['outcome'])]) }}</div>
                                @endif
                            </td>
                            <td>{{ $row['package'] ? __('messages.campaigns.packages.'.$row['package'].'.name') : '—' }}<div class="text-[11px] text-muted">[{{ __('m02.campaigns.package_price') }}]</div></td>
                            <td><x-status-badge :label="$row['status_label']" :tone="$row['status_color']" /></td>
                            <td class="bidi-ltr text-right">
                                <a href="{{ route('leads.index', ['tab' => 'all', 'campaign' => $row['id']]) }}" class="font-semibold text-primary-700 underline underline-offset-2">{{ Number::format($row['leads']) }}</a>
                            </td>
                            <td class="bidi-ltr text-right">{{ Number::format($row['qualified']) }}</td>
                            <td class="bidi-ltr text-right">{{ $row['visits_booked'] }} / {{ $row['visits_done'] }}</td>
                            <td class="bidi-ltr text-right">{{ $row['drafts'] }} / {{ $row['submitted'] }}</td>
                            <td class="bidi-ltr text-right">{{ $row['accepted'] }} / {{ $row['enrolled'] }}</td>
                            <td class="bidi-ltr text-right">{{ $row['enrollment_rate'] === null ? '—' : $row['enrollment_rate'].'٪' }}</td>
                            <td class="bidi-ltr text-right {{ $row['overdue'] > 0 ? 'text-red-700 font-semibold' : '' }}">{{ $row['overdue'] }}</td>
                        </tr>
                    @endforeach
                    <tr class="font-semibold">
                        <td colspan="3">{{ __('m02.campaigns.totals', ['count' => $t['campaigns']]) }}</td>
                        <td class="bidi-ltr text-right">{{ Number::format($t['leads']) }}</td>
                        <td class="bidi-ltr text-right">{{ Number::format($t['qualified']) }}</td>
                        <td class="bidi-ltr text-right">{{ $t['visits_booked'] }} / {{ $t['visits_done'] }}</td>
                        <td class="bidi-ltr text-right">{{ $t['drafts'] }} / {{ $t['submitted'] }}</td>
                        <td class="bidi-ltr text-right">{{ $t['accepted'] }} / {{ $t['enrolled'] }}</td>
                        <td class="text-muted">—</td>
                        <td class="bidi-ltr text-right">{{ $t['overdue'] }}</td>
                    </tr>
                    <tr>
                        <td colspan="3" class="text-muted">{{ config('schoolfinder.attribution.unattributed_label') }}</td>
                        <td class="bidi-ltr text-right">
                            <a href="{{ route('leads.index', ['tab' => 'all', 'campaign' => 'none']) }}" class="text-primary-700 underline underline-offset-2">{{ Number::format($r['unattributed']) }}</a>
                        </td>
                        <td colspan="6" class="text-[11px] text-muted">{{ __('m02.campaigns.unattributed_hint') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="px-5 py-3 text-[11px] text-muted">{{ __('m02.campaigns.links_note') }}</p>
    @endif
</section>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <x-card>
        <h3 class="sf-card-title mb-2">{{ __('m02.campaigns.units.title') }}</h3>
        <dl class="divide-y divide-line text-sm">
            @foreach (['leads', 'visits', 'applications', 'results'] as $k)
                <div class="flex justify-between gap-3 py-2"><dt class="text-muted">{{ __('m02.campaigns.cols.'.$k) }}</dt><dd class="text-end">{{ __('m02.campaigns.units.'.$k) }}</dd></div>
            @endforeach
        </dl>
        <p class="mt-2 text-[11px] text-muted">{{ __('m02.campaigns.units.sum', ['count' => $t['leads']]) }}</p>
        @if (\App\Services\PermissionScopeService::can(auth()->user(), 'M08', 'screen'))
            <a href="{{ route('reports.index', ['tab' => 'sources']) }}" class="mt-3 inline-flex text-xs text-primary-700 underline underline-offset-2">{{ __('fx_leads.attribution.details_in_reports') }} ←</a>
        @endif
    </x-card>
    <x-card>
        <h3 class="sf-card-title mb-2">{{ __('m02.campaigns.attribution.title') }}</h3>
        <dl class="divide-y divide-line text-sm">
            {{-- fx-leads: صياغة التصميم (ص 70)؛ ما بين قوسين قرار معلّق (NEEDS_DECISION) لا يُخترع --}}
            <div class="flex justify-between gap-3 py-2"><dt class="text-muted whitespace-nowrap">{{ __('m02.campaigns.attribution.version') }}</dt>
                <dd class="text-end">{{ $r['attribution']['definition_version'] ? __('fx_leads.attribution.version', ['version' => $r['attribution']['definition_version']]) : __('fx_leads.attribution.version_pending') }}</dd></div>
            <div class="flex justify-between gap-3 py-2"><dt class="text-muted whitespace-nowrap">{{ __('m02.campaigns.attribution.model') }}</dt>
                <dd class="text-end">{{ $r['attribution']['model_codified'] ? __('messages.leads.campaign_results.model_manual', ['days' => $r['attribution']['window_days']]) : __('fx_leads.attribution.model_pending') }}</dd></div>
            <div class="flex justify-between gap-3 py-2"><dt class="text-muted whitespace-nowrap">{{ __('m02.campaigns.attribution.window') }}</dt>
                <dd class="text-end">{{ __('fx_leads.attribution.window_pending') }}</dd></div>
        </dl>
        <p class="mt-2 text-[11px] text-muted">{{ __('m02.campaigns.attribution.hint') }}</p>
        @if (\App\Services\PermissionScopeService::can(auth()->user(), 'M11', 'screen'))
            <a href="{{ route('settings.index', ['tab' => 'attribution']) }}" class="sf-btn sf-btn-secondary mt-3">{{ __('fx_leads.attribution.open_settings') }}</a>
        @endif
    </x-card>
    <x-card>
        <h3 class="sf-card-title mb-2">{{ __('m02.campaigns.quality.title') }}</h3>
        <dl class="divide-y divide-line text-sm">
            <div class="flex justify-between py-2"><dt>{{ __('m02.campaigns.quality.unassigned') }}</dt><dd class="bidi-ltr font-semibold">{{ $r['quality']['unassigned_campaign_leads'] }}</dd></div>
            <div class="flex justify-between py-2"><dt>{{ __('m02.campaigns.quality.overdue') }}</dt><dd class="bidi-ltr font-semibold">{{ $r['quality']['overdue'] }}</dd></div>
            <div class="flex justify-between py-2"><dt>{{ __('m02.campaigns.quality.open_tasks') }}</dt><dd class="bidi-ltr font-semibold">{{ $r['quality']['open_tasks'] }}</dd></div>
        </dl>
        <p class="mt-2 text-[11px] text-muted">{{ __('m02.campaigns.quality.hint') }}</p>
    </x-card>
</div>
