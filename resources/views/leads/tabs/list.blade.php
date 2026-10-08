{{--
    M02 — «العملاء المحتملون» (PDF ص 3) و«كل الأعمدة» (ص 4): القائمة نفسها بأعمدتها الخمسة أو الأحد عشر —
    نفس السجلات ونفس العروض ونفس المرشحات ونفس الصلاحيات والنطاق والترقيم (?cols=all).
    العروض المحفوظة اختصارات إلى أسئلة العمل، والمرشحات تضيّق داخل العرض المختار والعدّاد يحسبهما معاً.
--}}
@php
    $query = request()->except(['page', 'preview']);
    $filterUrl = fn (string $key, $value) => route('leads.index', array_filter(
        array_merge($query, [$key => $value]),
        fn ($v) => $v !== null && $v !== '' && $v !== false
    ));
    $viewUrl = fn (string $v) => route('leads.index', array_filter(array_merge(request()->except(['page', 'preview', 'view']), ['tab' => 'all', 'view' => $v === 'all' ? null : $v])));
    $previewUrl = fn ($lead) => route('leads.index', array_merge(request()->except('preview'), ['preview' => $lead->id]));
    $closePreviewUrl = route('leads.index', request()->except('preview'));
    $allCols = $cols === 'all';

    $filterOptions = [
        'outcome' => collect(config('schoolfinder.opportunity.outcomes', []))->mapWithKeys(fn ($o) => [$o => __('m02.outcome.'.$o)])->all(),
        'assignee' => ['none' => __('messages.leads.list.unassigned')] + $team->pluck('name', 'id')->all(),
        'source' => collect(config('schoolfinder.opportunity.channels', []))->mapWithKeys(fn ($c) => [$c => __('messages.leads.channels.' . $c)])->all(),
        'campaign' => ['none' => __('messages.leads.list.unattributed')] + $campaignOptions->pluck('name', 'id')->all(),
        'branch' => $branches->pluck('name', 'id')->all(),
        'grade' => $gradeOptions->mapWithKeys(fn ($g) => [$g => $g])->all(),
        'year' => $years->pluck('name', 'id')->all(),
        'crm_stage' => collect(\App\Services\OpportunityService::crmStageKeys())->mapWithKeys(fn ($s) => [$s => __('m02.stages.'.$s)])->all(),
        'complete' => ['yes' => __('m02.completeness.complete'), 'no' => __('m02.completeness.incomplete')],
        'entered' => \App\Support\M01M02\Periods::options(),
    ];
    $filterLabels = [
        'outcome' => __('m02.list.f_outcome'),
        'assignee' => __('messages.leads.list.f_assignee'),
        'source' => __('messages.leads.list.f_source'),
        'campaign' => __('messages.leads.list.f_campaign'),
        'branch' => __('messages.leads.list.f_branch'),
        'grade' => __('messages.leads.list.f_grade'),
        'year' => __('messages.leads.list.f_year'),
        'crm_stage' => __('m02.list.f_crm_stage'),
        'complete' => __('m02.list.f_complete'),
    ];
    // ترتيب الشرائح كما في التصميم (ص 3): الحالة · المسؤول · المصدر · الحملة · الفرع · المرحلة · العام · تاريخ الدخول · [المتابعة المستحقة] · مرحلة CRM · اكتمال البيانات.
    $filterLabels = array_merge(
        array_intersect_key($filterLabels, array_flip(['outcome', 'assignee', 'source', 'campaign', 'branch', 'grade', 'year'])),
        ['entered' => __('m01m02.list.f_entered')],
    );
    $tailFilters = ['crm_stage' => __('m02.list.f_crm_stage'), 'complete' => __('m02.list.f_complete')];
    $viewGroups = ['all' => ['all'], 'stages' => ['new', 'qualified', 'ready', 'converted'], 'operational' => ['needs_follow_up', 'no_reply', 'overdue'], 'events' => ['visit_booked']];
    $bucketBadge = ['overdue' => 'badge-red', 'today' => 'badge-amber'];
@endphp

{{-- العروض السريعة مصنَّفة (ص 3): الكل · مراحل · حالات تشغيلية · أحداث --}}
<nav class="flex flex-wrap items-center gap-x-4 gap-y-2" aria-label="{{ __('m02.views.label') }}">
    @foreach ($viewGroups as $group => $keys)
        <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="{{ __('m01m02.list.view_groups.'.$group) }}">
            <span class="text-xs text-muted me-1">{{ __('m01m02.list.view_groups.'.$group) }}</span>
            @foreach ($keys as $v)
                <a href="{{ $viewUrl($v) }}" title="{{ __('m02.views.hints.'.$v) }}"
                   class="sf-chip {{ $view === $v ? 'sf-chip-active' : '' }}" @if ($view === $v) aria-current="true" @endif>
                    {{ __('m02.views.'.$v) }}
                    <span class="sf-tab-count">{{ Number::format($viewCounts[$v]) }}</span>
                </a>
            @endforeach
        </div>
    @endforeach
</nav>
<p class="text-xs text-muted leading-relaxed">{!! $allCols ? e(__('m01m02.list.views_note_full')) : __('m01m02.list.views_note') !!}</p>

{{-- شرائح المرشحات + عدد الفرص --}}
<div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('messages.leads.list.filters_label') }}">
    @foreach ($filterLabels as $key => $label)
        @include('leads._filter_pill', [
            'key' => $key,
            'label' => $label,
            'options' => $filterOptions[$key],
            'current' => $filters[$key] ?? null,
            'url' => $filterUrl,
        ])
    @endforeach

    <a href="{{ $filterUrl('due', $filters['due'] ? null : 1) }}"
       class="sf-filter-pill {{ $filters['due'] ? 'is-set' : '' }}" aria-pressed="{{ $filters['due'] ? 'true' : 'false' }}">
        <x-icon name="clock" class="w-3.5 h-3.5" />
        {{ __('messages.leads.list.f_due') }}
    </a>

    @foreach ($tailFilters as $key => $label)
        @include('leads._filter_pill', [
            'key' => $key,
            'label' => $label,
            'options' => $filterOptions[$key],
            'current' => $filters[$key] ?? null,
            'url' => $filterUrl,
        ])
    @endforeach

    <form method="GET" action="{{ route('leads.index') }}" class="sf-filter-pill !py-0 !pe-1">
        @foreach (collect($query)->except('search') as $k => $v)
            @if (! is_array($v))
                <input type="hidden" name="{{ $k }}" value="{{ $v }}">
            @endif
        @endforeach
        <x-icon name="search" class="w-3.5 h-3.5 text-muted" />
        <input type="search" name="search" value="{{ $search }}"
               class="w-36 border-0 bg-transparent p-0 text-[0.8125rem] focus:ring-0"
               placeholder="{{ __('messages.leads.search_placeholder') }}" aria-label="{{ __('messages.common.search') }}">
    </form>

    @if ($hasFilters)
        <a href="{{ route('leads.index', array_filter(['tab' => 'all', 'view' => $view === 'all' ? null : $view, 'cols' => $allCols ? 'all' : null])) }}" class="text-xs font-semibold text-primary-700 hover:underline px-1">
            {{ __('messages.leads.list.clear') }}
        </a>
    @endif

    <span class="ms-auto text-sm text-muted" role="status">
        {{ __('messages.leads.list.count', ['count' => Number::format($leads->total())]) }}
    </span>
</div>

<div class="grid grid-cols-1 {{ $preview && ! $allCols ? 'xl:grid-cols-[minmax(0,1fr)_22rem]' : '' }} gap-4 items-start">
    <div class="min-w-0 space-y-3"
         x-data="{
            selected: [],
            ids: @js($leads->pluck('id')->all()),
            get allOn() { return this.ids.length > 0 && this.selected.length === this.ids.length; },
            toggleAll() { this.selected = this.allOn ? [] : [...this.ids]; },
            get exportHref() { return @js(route('leads.export')) + '?' + this.selected.map(id => 'ids[]=' + id).join('&'); },
         }">

        {{-- شريط الإجراءات الجماعية — يظهر عند تحديد صف أو أكثر --}}
        @if ($canRecord)
            <form x-cloak x-show="selected.length > 0" x-transition.opacity
                  method="POST" action="{{ route('leads.bulk') }}"
                  class="sf-bulk-bar sticky top-2 z-20" role="region" aria-label="{{ __('messages.leads.list.bulk_label') }}"
                  x-data="{ panel: null }" @keydown.escape="panel = null">
                @csrf
                <template x-for="id in selected" :key="id">
                    <input type="hidden" name="ids[]" :value="id">
                </template>

                <span class="px-2 text-sm font-semibold" aria-live="polite"
                      x-text="@js(__('messages.leads.list.selected', ['count' => '__N__'])).replace('__N__', selected.length)"></span>

                <div class="relative" @click.outside="panel === 'assign' && (panel = null)">
                    <button type="button" class="sf-bulk-btn" @click="panel = panel === 'assign' ? null : 'assign'" :aria-expanded="(panel === 'assign').toString()">
                        <x-icon name="user-plus" class="w-4 h-4" />
                        {{ __('messages.leads.list.assign') }}
                    </button>
                    <div x-show="panel === 'assign'" class="absolute top-full mt-2 start-0 z-30 w-64 sf-card shadow-pop p-3 text-ink">
                        <label for="bulk-assignee" class="sf-field-label !text-xs">{{ __('messages.leads.bulk.assignee') }}</label>
                        <select id="bulk-assignee" name="assigned_to" class="sf-input" :disabled="panel !== 'assign'">
                            <option value="">{{ __('messages.leads.list.choose_member') }}</option>
                            @foreach ($team as $member)
                                <option value="{{ $member->id }}">{{ $member->name }}</option>
                            @endforeach
                        </select>
                        <button type="submit" name="action" value="assign" class="sf-btn sf-btn-primary sf-btn-sm mt-3 w-full">{{ __('messages.leads.list.apply') }}</button>
                    </div>
                </div>

                <div class="relative" @click.outside="panel === 'followup' && (panel = null)">
                    <button type="button" class="sf-bulk-btn" @click="panel = panel === 'followup' ? null : 'followup'" :aria-expanded="(panel === 'followup').toString()">
                        <x-icon name="clock" class="w-4 h-4" />
                        {{ __('messages.leads.list.followup') }}
                    </button>
                    <div x-show="panel === 'followup'" class="absolute top-full mt-2 start-0 z-30 w-64 sf-card shadow-pop p-3 text-ink">
                        <label for="bulk-followup" class="sf-field-label !text-xs">{{ __('messages.leads.bulk.follow_up_date') }}</label>
                        <input id="bulk-followup" type="date" name="follow_up_at" class="sf-input bidi-ltr" min="{{ now()->format('Y-m-d') }}" :disabled="panel !== 'followup'">
                        <button type="submit" name="action" value="followup" class="sf-btn sf-btn-primary sf-btn-sm mt-3 w-full">{{ __('messages.leads.list.apply') }}</button>
                    </div>
                </div>

                @if ($canExport)
                    <a :href="exportHref" href="{{ route('leads.export') }}" class="sf-bulk-btn">
                        <x-icon name="download" class="w-4 h-4" />
                        {{ __('messages.leads.list.export') }}
                    </a>
                @endif

                <button type="button" class="sf-bulk-btn !border-transparent ms-auto" @click="selected = []" aria-label="{{ __('messages.leads.list.clear_selection') }}">
                    <x-icon name="x" class="w-4 h-4" />
                </button>
            </form>
        @endif

        <div class="sf-card px-5 py-3 flex items-start gap-3 text-xs text-muted leading-relaxed">
            <x-icon name="info" class="w-4 h-4 shrink-0 mt-0.5" />
            <p>{!! $allCols ? __('m01m02.list.full_note') : __('m01m02.list.screen_note') !!}</p>
        </div>

        <div class="sf-card overflow-hidden">
            @if ($leads->isEmpty())
                @if ($hasFilters || $view !== 'all')
                    <x-state-filtered-empty icon="filter" :title="__('m01m02.list.no_match_title')" :hint="__('m01m02.list.no_match_body')">
                        <x-slot name="actions">
                            <a href="{{ route('leads.index', array_filter(['tab' => 'all', 'cols' => $allCols ? 'all' : null])) }}" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m01m02.list.clear_all') }}</a>
                        </x-slot>
                    </x-state-filtered-empty>
                @else
                    <x-state-empty icon="users" :title="__('m01m02.list.empty_title')" :hint="__('m01m02.list.empty_body')">
                        @if ($canRecord)
                            <x-slot name="actions">
                                <button type="button" class="sf-btn sf-btn-primary sf-btn-sm" x-data @click="$dispatch('sf-open-add-lead')">
                                    <x-icon name="plus" class="w-4 h-4" /> {{ __('messages.leads.list.add') }}
                                </button>
                            </x-slot>
                        @endif
                    </x-state-empty>
                @endif
            @else
                <div class="overflow-x-auto" @if ($allCols) tabindex="0" role="region" aria-label="{{ __('m02.list.all_columns_title') }}" @endif>
                    <table class="sf-table w-full text-sm {{ $allCols ? 'min-w-[96rem]' : '' }}">
                        <thead>
                            <tr>
                                @if ($canRecord)
                                    <th class="w-10">
                                        <input type="checkbox" class="rounded border-line text-primary-600"
                                               :checked="allOn" @change="toggleAll()"
                                               aria-label="{{ __('messages.leads.list.select_all') }}">
                                    </th>
                                @endif
                                @foreach ($allCols
                                    ? ['guardian', 'child', 'grade', 'branch', 'status', 'source', 'campaign', 'assignee', 'last_contact', 'next', 'next_due']
                                    : ['guardian_child', 'stage', 'assignee', 'next', 'last_activity', 'open'] as $col)
                                    <th scope="col" class="text-right whitespace-nowrap">{{ __('m01m02.list.cols.'.$col) }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($leads as $lead)
                                @php
                                    $next = \App\Services\OpportunityService::nextAction($lead);
                                    $out = \App\Services\OpportunityService::outcome($lead);
                                    $dup = $duplicates[$lead->id] ?? null;
                                    $outcomeLine = $out['label'].($out['note'] ? ($out['closed'] ? ' — ' : ' · ').$out['note'] : '');
                                    $nextTask = $lead->tasks->filter(fn ($t) => \App\Services\TaskService::isActiveStatus($t->status))->sortBy(fn ($t) => $t->due_at?->timestamp ?? PHP_INT_MAX)->first();
                                    $bucket = $nextTask ? \App\Services\TaskService::bucket($nextTask) : null;
                                    $hasNext = ! $lead->isClosed() && $next['label'] !== '—';
                                    $span = ($allCols ? 11 : 6);
                                @endphp
                                <tr class="sf-lead-row align-top" :class="selected.includes({{ $lead->id }}) && 'is-selected'">
                                    @if ($canRecord)
                                        <td>
                                            <input type="checkbox" class="rounded border-line text-primary-600"
                                                   value="{{ $lead->id }}" x-model.number="selected"
                                                   aria-label="{{ __('messages.leads.list.select_row', ['name' => $lead->contact_name]) }}">
                                        </td>
                                    @endif
                                    @if ($allCols)
                                        <td>
                                            <a href="{{ route('leads.show', $lead) }}" class="font-semibold text-ink hover:text-primary-700">{{ $lead->contact_name }}</a>
                                            <div class="text-xs text-muted bidi-ltr text-right">{{ $lead->reference }}</div>
                                        </td>
                                        <td class="{{ filled($lead->first_name) ? '' : 'text-muted' }}">{{ filled($lead->first_name) ? $lead->first_name : __('m02.list.not_set') }}</td>
                                        <td class="{{ $lead->grade ? '' : 'text-muted' }}">{{ $lead->grade ?: __('m02.list.not_set') }}
                                            @if ($lead->grade && isset($gradePrograms[$lead->grade]))<div class="text-xs text-muted">{{ $gradePrograms[$lead->grade] }}</div>@endif
                                        </td>
                                        <td>{{ $lead->branch?->name ?? '—' }}</td>
                                        <td>
                                            <x-status-badge :label="$lead->crm_stage_label" :tone="$out['closed'] ? 'gray' : $lead->crm_stage_color" />
                                            <div class="mt-1 text-xs text-muted">{{ $outcomeLine }}</div>
                                        </td>
                                        <td>{{ __('messages.leads.channels.' . $lead->source) }}</td>
                                        <td class="{{ $lead->campaign ? '' : 'text-muted' }}">{{ $lead->campaign?->name ?? __('messages.leads.list.no_campaign') }}</td>
                                        <td class="{{ $lead->assignee ? '' : 'text-muted' }}">{{ $lead->assignee?->name ?? __('messages.leads.list.unassigned') }}</td>
                                        <td class="text-muted">{{ $lead->last_activity_at?->diffForHumans() ?? '—' }}</td>
                                        <td class="{{ $hasNext ? '' : 'text-muted' }}">{{ $hasNext ? $next['label'] : '—' }}</td>
                                        <td>
                                            @if ($nextTask)
                                                <span class="{{ isset($bucketBadge[$bucket]) ? 'sf-badge '.$bucketBadge[$bucket] : '' }}">{{ __('m02.task.buckets.'.$bucket) }}</span>
                                                <div class="mt-0.5 text-xs text-muted bidi-ltr text-right">{{ $nextTask->due_at?->format('Y-m-d H:i') }}</div>
                                            @else
                                                <span class="text-muted">—</span>
                                                <div class="mt-0.5 text-xs text-muted">{{ __('m01m02.list.no_open_task') }}</div>
                                            @endif
                                        </td>
                                    @else
                                        <td>
                                            <a href="{{ route('leads.show', $lead) }}" class="font-semibold text-ink hover:text-primary-700">{{ $lead->contact_name }}</a>
                                            <div class="mt-0.5 text-xs text-muted">
                                                {{ filled($lead->first_name) ? __('messages.leads.list.child_line', ['name' => $lead->first_name]) : __('m02.list.child_not_set') }}@if ($lead->grade) · {{ $lead->grade }}@endif @if ($lead->branch) · {{ $lead->branch->name }}@endif
                                            </div>
                                            <a href="{{ route('leads.show', $lead) }}" class="mt-0.5 block text-xs text-muted bidi-ltr text-right hover:underline">{{ $lead->reference }}</a>
                                        </td>
                                        <td>
                                            <x-status-badge :label="$lead->crm_stage_label" :tone="$out['closed'] ? 'gray' : $lead->crm_stage_color" />
                                            <div class="mt-1 text-xs text-muted">{{ $outcomeLine }}</div>
                                        </td>
                                        <td class="{{ $lead->assignee ? '' : 'text-muted' }}">{{ $lead->assignee?->name ?? __('messages.leads.list.unassigned') }}</td>
                                        <td>
                                            <div class="{{ $hasNext ? ($next['overdue'] ? 'text-red-700 font-semibold' : 'text-ink') : 'text-muted' }}">{{ $hasNext ? $next['label'] : '—' }}</div>
                                            @if ($nextTask)
                                                <span class="mt-1 inline-block {{ isset($bucketBadge[$bucket]) ? 'sf-badge '.$bucketBadge[$bucket] : 'text-xs text-muted' }}">{{ __('m02.task.buckets.'.$bucket) }}</span>
                                            @else
                                                <div class="mt-0.5 text-xs text-muted">{{ __('m01m02.list.no_open_task') }}</div>
                                            @endif
                                        </td>
                                        <td class="text-sm">{{ $lead->last_activity_at?->diffForHumans() ?? '—' }}</td>
                                        <td><a href="{{ route('leads.show', $lead) }}" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('m01m02.list.open_file') }}</a></td>
                                    @endif
                                </tr>
                                @if ($dup)
                                    @php $dupApp = $dup->applications->sortByDesc('id')->first(); @endphp
                                    <tr class="sf-lead-subrow">
                                        <td colspan="{{ $span + ($canRecord ? 1 : 0) }}" class="!pt-0">
                                            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-500/30 bg-amber-50 px-4 py-2.5 text-xs text-amber-900" role="note">
                                                <p>
                                                    <strong>{{ __('m02.duplicates.title') }}</strong> —
                                                    {{ __('m02.duplicates.line', ['ref' => $dup->reference]) }}
                                                    @if ($dupApp) {{ __('m02.duplicates.has_application', ['ref' => $dupApp->reference]) }} @endif
                                                    {{ __('m01m02.list.dup_policy') }}
                                                </p>
                                                <span class="flex gap-2">
                                                    <a href="{{ route('leads.show', $dup->id) }}" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m01m02.list.dup_open_lead') }}</a>
                                                    @if ($dupApp && \App\Services\PermissionScopeService::can(auth()->user(), 'M04', 'screen'))
                                                        <a href="{{ route('applications.show', $dupApp->id) }}" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m01m02.list.dup_open_app') }}</a>
                                                    @else
                                                        <x-action-button variant="secondary" size="sm" :disabled="true" :reason="$dupApp ? __('messages.ui.permission_required', ['permission' => 'm04.screen']) : __('m01m02.list.dup_no_app')" reason-display="hidden">{{ __('m01m02.list.dup_open_app') }}</x-action-button>
                                                    @endif
                                                </span>
                                            </div>
                                        </td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <x-pagination :paginator="$leads" :always="true" :label="__('messages.leads.list.pagination')" />
            @endif
        </div>
    </div>

    @if ($preview && ! $allCols)
        @include('leads.tabs._preview')
    @endif
</div>

@unless ($allCols)
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <x-card :title="__('m02.distribution.title')">
            <dl class="divide-y divide-line text-sm">
                @foreach (['open', 'closed', 'converted', 'unassigned', 'total'] as $k)
                    <div class="flex items-center justify-between py-2 {{ in_array($k, ['converted', 'unassigned'], true) ? 'ps-4 text-muted' : '' }}">
                        <dt>{{ __('m02.distribution.'.$k) }}</dt>
                        <dd class="font-semibold bidi-ltr">{{ Number::format($distribution[$k]) }}</dd>
                    </div>
                @endforeach
            </dl>
            <p class="mt-2 text-[11px] text-muted">{{ __('m02.distribution.hint') }}</p>
        </x-card>
        <x-card :title="__('m02.conversion.title')">
            <p class="text-sm text-muted leading-relaxed">{{ __('m01m02.list.conversion_rule', ['count' => Number::format($distribution['converted'])]) }}</p>
            <p class="mt-2 text-[11px] text-muted">{{ __('m02.conversion.order') }}</p>
            <div class="mt-3 flex gap-2">
                <a href="{{ route('applications.index') }}" class="sf-btn sf-btn-secondary">{{ __('m02.conversion.open_applications') }}</a>
                <a href="{{ route('leads.index', array_merge(request()->except(['page', 'preview']), ['tab' => 'all', 'cols' => 'all'])) }}" class="sf-btn sf-btn-secondary">{{ __('m01m02.list.all_columns_short') }}</a>
            </div>
        </x-card>
    </div>
@endunless
