@php
/*
 * M07 S01 — الحملات (تصميم الصفحة 38): مقاطع الحالة المعروضة بعدّاداتها، مرشحات الباقة/الفرع/المرحلة/الفترة،
 * جدول (الحملة · الباقة · مواضع الظهور · فترة العرض · الحالة · سعر الباقة · النتائج المنسوبة) وإجراءات كل صف.
 * «متعذرة» حالة معروضة لحملة نشطة/موقوفة لا يمكن تشغيلها الآن (CampaignOpsService::blockedReason).
 */
$moduleName = __('messages.module.M07');
$grid = 'lg:grid-cols-[minmax(13rem,1.2fr)_6rem_8.5rem_9rem_6.5rem_7.5rem_minmax(0,1.1fr)]';
$qs = fn (array $over = []) => array_filter(array_merge($filters, $over), fn ($v) => filled($v));
$monthLabel = fn (string $ym) => \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $ym . '-01')->translatedFormat('F Y');
$period = function ($c) {
    if (! $c->start_at || ! $c->end_at) {
        return null;
    }
    $s = $c->start_at; $e = $c->end_at;
    if ($s->format('Y-m') === $e->format('Y-m')) {
        return $s->format('j') . ' – ' . $e->translatedFormat('j F Y');
    }
    return $s->translatedFormat('j F') . ' – ' . $e->translatedFormat('j F Y');
};
$placements = function ($c) use ($packages) {
    $list = $c->package ? ($packages[$c->package]['placements'] ?? []) : [];
    if ($list === []) {
        return '—';
    }
    if (count($list) === count(config('schoolfinder.campaigns.placements', []))) {
        return __('m07.list.all_placements');
    }
    return collect($list)->map(fn ($p) => __('m07.placements_short.' . $p))->implode(' · ');
};
$price = function ($c) use ($packages) {
    if (! $c->package) {
        return '—';
    }
    if ($c->paid_amount !== null) {
        return number_format((float) $c->paid_amount) . ' ج.م';
    }
    $p = $packages[$c->package]['price'] ?? null;
    return $p === null
        ? __('messages.campaigns.package.price_placeholder') . ' / أسبوع'
        : __('messages.campaigns.package.per_week', ['price' => number_format($p)]);
};
$applied = collect([
    'package' => isset($filters['package']) ? __('m07.list.f_package') . ' ' . ($filters['package'] === 'none' ? __('m07.list.f_no_package') : __('messages.campaigns.packages.' . $filters['package'] . '.name')) : null,
    'branch' => isset($filters['branch']) ? __('m07.list.f_branch') . ' ' . ($branches->firstWhere('id', (int) $filters['branch'])?->name ?? '—') : null,
    'stage' => isset($filters['stage']) ? __('m07.list.f_stage') . ' ' . __('messages.campaigns.stages.' . $filters['stage']) : null,
    'month' => isset($filters['month']) ? __('m07.list.f_period') . ' ' . $monthLabel($filters['month']) : null,
    'state' => isset($filters['state']) ? __('m07.states.' . $filters['state']) : null,
])->filter()->implode('، ');
@endphp

<x-app-layout
    :active="'M07'"
    title="{{ $moduleName }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName, 'url' => route('campaigns.index')],
        ['label' => __('messages.campaigns.tabs.campaigns')],
    ]"
>
    <x-slot name="header">
        <x-page-header :title="$moduleName">
            <x-slot name="actions">
                @if ($canExport)
                    <a class="sf-btn sf-btn-secondary" href="{{ route('campaigns.index', $qs(['format' => 'csv'])) }}">{{ __('m07.list.export') }}</a>
                @else
                    <button type="button" class="sf-btn sf-btn-secondary" disabled title="{{ __('m07.list.export_denied') }}" aria-describedby="m07-export-why">{{ __('m07.list.export') }}</button>
                    <span id="m07-export-why" class="sr-only">{{ __('m07.list.export_denied') }}</span>
                @endif
                @if ($canManage)
                    <a class="sf-btn sf-btn-primary" href="{{ route('campaigns.create', ['step' => 1]) }}">
                        <x-icon name="plus" class="w-4 h-4" />
                        {{ __('m07.list.create') }}
                    </a>
                @else
                    <button type="button" class="sf-btn sf-btn-primary" disabled title="{{ __('m07.list.create_denied') }}">
                        <x-icon name="plus" class="w-4 h-4" />
                        {{ __('m07.list.create') }}
                    </button>
                @endif
            </x-slot>
            <x-slot name="tabs">
                <x-tabs
                    :crumb="false"
                    :items="[
                        ['key' => 'campaigns', 'label' => __('messages.campaigns.tabs.campaigns'), 'url' => route('campaigns.index')],
                        ['key' => 'create', 'label' => __('messages.campaigns.tabs.create'), 'url' => route('campaigns.create', ['step' => 1])],
                    ]"
                    :active="'campaigns'"
                />
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="px-4 lg:px-8 pt-4 pb-8">
        {{-- مقاطع الحالة المعروضة — العدّادات على كل الحملات في نطاقك --}}
        <nav class="flex flex-wrap items-center gap-2" aria-label="{{ __('m07.states_label') }}">
            @foreach (['all', 'active', 'draft', 'paused', 'ended', 'blocked'] as $key)
                @php $on = $key === 'all' ? ! isset($filters['state']) : ($filters['state'] ?? null) === $key; @endphp
                <a href="{{ route('campaigns.index', $qs(['state' => $key === 'all' ? null : $key])) }}"
                   class="sf-chip {{ $on ? 'sf-chip-active' : '' }}" @if ($on) aria-current="true" @endif>
                    {{ __('m07.state_chips.' . $key) }}
                    <span class="sf-chip-count">{{ Number::format($counts[$key] ?? 0) }}</span>
                </a>
            @endforeach
        </nav>

        {{-- مرشحات الباقة والفرع والمرحلة والفترة: شرائح «التسمية: القيمة» (نمط التطبيق leads._filter_pill)؛ روابط GET تعمل دون JavaScript --}}
        <div class="mt-3 flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('m07.list.filters_label') }}">
            @php
                $pillUrl = fn (string $key, $value) => route('campaigns.index', $qs([$key => $value]));
                $selects = [
                    'package' => [__('m07.list.f_package'), collect($packages)->keys()->mapWithKeys(fn ($k) => [$k => __('messages.campaigns.packages.' . $k . '.name')])->put('none', __('m07.list.f_no_package'))],
                    'branch' => [__('m07.list.f_branch'), $branches->pluck('name', 'id')],
                    'stage' => [__('m07.list.f_stage'), collect($stages)->mapWithKeys(fn ($k) => [$k => __('messages.campaigns.stages.' . $k)])],
                    'month' => [__('m07.list.f_period'), $months->mapWithKeys(fn ($m) => [$m => $monthLabel($m)])],
                ];
            @endphp
            @foreach ($selects as $name => [$label, $options])
                @include('leads._filter_pill', ['key' => $name, 'label' => $label, 'options' => $options->all(), 'current' => $filters[$name] ?? null, 'url' => $pillUrl])
            @endforeach
            <span class="flex-grow"></span>
            <span class="text-sm text-muted" aria-live="polite">
                {{ $hasFilters ? __('m07.list.count_filtered', ['count' => $filtered, 'total' => $total]) : __('m07.list.count', ['count' => $total]) }}
            </span>
        </div>

        @unless ($canManage)
            <div class="mt-4 flex items-start gap-2.5 rounded-xl border border-amber-500/30 bg-amber-100 px-4 py-3 text-sm text-amber-800" role="note">
                <x-icon name="lock" class="w-4 h-4 shrink-0 mt-0.5" />
                <p><strong>{{ __('m07.list.perm_title') }}</strong> — {{ __('m07.list.perm_body') }}</p>
            </div>
        @endunless

        <section class="sf-card mt-4 overflow-hidden" aria-label="{{ __('messages.campaigns.tabs.campaigns') }}">
            <div class="flex items-center gap-3 border-b border-line bg-[#FAF8F4] px-5 py-3 text-sm">
                <x-icon name="info" class="w-4 h-4 shrink-0" />
                <p>{{ __('m07.list.info') }}</p>
            </div>

            @if ($total === 0)
                <div class="flex flex-col items-center px-6 py-14 text-center">
                    <x-icon name="megaphone" class="w-6 h-6 text-muted" />
                    <h2 class="mt-3 text-lg font-bold font-display">{{ __('m07.list.empty_title') }}</h2>
                    <p class="mt-1 text-sm text-muted">{{ __('m07.list.empty_body') }}</p>
                    @if ($canManage)
                        <a class="sf-btn sf-btn-primary mt-4" href="{{ route('campaigns.create', ['step' => 1]) }}">{{ __('m07.list.create') }}</a>
                    @endif
                </div>
            @elseif ($filtered === 0)
                <div class="flex flex-col items-center px-6 py-14 text-center">
                    <x-icon name="search" class="w-5 h-5 text-muted" />
                    <h2 class="mt-3 text-lg font-bold font-display">{{ __('m07.list.nores_title') }}</h2>
                    <p class="mt-1 text-sm text-muted">{{ __('m07.list.nores_body', ['filters' => $applied]) }}</p>
                    <a class="sf-btn sf-btn-secondary mt-4" href="{{ route('campaigns.index') }}">{{ __('m07.list.clear') }}</a>
                </div>
            @else
                <div role="table" aria-label="{{ __('messages.campaigns.tabs.campaigns') }}">
                    <div role="row" class="hidden lg:grid {{ $grid }} gap-4 border-b border-line px-5 py-3 text-xs font-semibold text-muted">
                        @foreach (['campaign', 'package', 'placements', 'period', 'status', 'price', 'results'] as $col)
                            <div role="columnheader">{{ __('m07.list.col.' . $col) }}</div>
                        @endforeach
                    </div>
                    @foreach ($paginator as $c)
                        @php
                            $state = $c->display;
                            $r = $results[$c->id] ?? ['leads' => 0, 'submitted' => 0, 'enrolled' => 0];
                            $btn = 'sf-btn sf-btn-secondary sf-btn-sm flex-1 justify-center min-w-0';
                            $why = $canManage ? null : __('m07.list.why_no_record');
                        @endphp
                        <div role="row" class="grid grid-cols-1 {{ $grid }} gap-x-4 gap-y-2 border-b border-line px-5 py-4 text-sm last:border-b-0">
                            <div role="cell">
                                <a href="{{ route('campaigns.show', $c) }}" class="font-semibold text-ink hover:underline">{{ $c->name }}</a>
                            </div>
                            <div role="cell"><span class="sf-badge badge-gray" @if ($c->package) dir="ltr" @endif>{{ $c->package ? __('messages.campaigns.packages.' . $c->package . '.name') : __('m07.list.no_package') }}</span></div>
                            <div role="cell">{{ $placements($c) }}</div>
                            <div role="cell" class="text-muted">{{ $period($c) ?? ($c->status === 'draft' ? __('m07.list.not_scheduled') : '—') }}</div>
                            <div role="cell"><span class="sf-badge badge-{{ $state['color'] }}">{{ $state['label'] }}</span></div>
                            <div role="cell" class="font-display">{{ $state['key'] === 'blocked' ? '—' : $price($c) }}</div>
                            <div role="cell" class="text-xs">
                                @if ($state['key'] === 'blocked')
                                    {{ $state['reason'] }}
                                @elseif ($c->status === 'draft')
                                    {{ __('m07.list.results_na') }}
                                @else
                                    {{ __('m07.list.results_value', $r) }}
                                @endif
                            </div>
                            <div role="cell" class="lg:col-start-1 lg:col-span-2 flex flex-wrap gap-1.5" aria-label="{{ __('m07.list.col.actions') }}">
                                <a class="{{ $btn }}" href="{{ route('campaigns.show', $c) }}">{{ __('m07.list.open') }}</a>
                                @switch($state['key'])
                                    @case('active')
                                        <form method="POST" action="{{ route('campaigns.status', ['campaign' => $c, 'action' => 'pause']) }}" class="flex-1 flex">@csrf
                                            <button class="{{ $btn }}" @disabled($why) @if ($why) title="{{ $why }}" @endif>{{ __('m07.list.pause') }}</button>
                                        </form>
                                        <button type="button" class="{{ $btn }}" disabled title="{{ __('m07.list.why_running') }}">{{ __('m07.list.resume') }}</button>
                                        @break
                                    @case('paused')
                                        <form method="POST" action="{{ route('campaigns.status', ['campaign' => $c, 'action' => 'resume']) }}" class="flex-1 flex">@csrf
                                            <button class="{{ $btn }}" @disabled($why) @if ($why) title="{{ $why }}" @endif>{{ __('m07.list.resume') }}</button>
                                        </form>
                                        <button type="button" class="{{ $btn }}" disabled title="{{ __('m07.list.why_paused') }}">{{ __('m07.list.pause') }}</button>
                                        @break
                                    @case('draft')
                                        @if ($why)
                                            <button type="button" class="{{ $btn }}" disabled title="{{ $why }}">{{ __('m07.list.continue') }}</button>
                                        @else
                                            <a class="{{ $btn }}" href="{{ route('campaigns.create', ['step' => $resumeStep($c), 'campaign' => $c->id]) }}">{{ __('m07.list.continue') }}</a>
                                        @endif
                                        <button type="button" class="{{ $btn }}" disabled title="{{ __('m07.list.why_draft') }}">{{ __('m07.list.pause') }}</button>
                                        @break
                                    @default
                                        <form method="POST" action="{{ route('campaigns.duplicate', $c) }}" class="flex-1 flex">@csrf
                                            <button class="{{ $btn }}" @disabled($why) @if ($why) title="{{ $why }}" @endif>{{ __('m07.list.copy') }}</button>
                                        </form>
                                        <button type="button" class="{{ $btn }}" disabled title="{{ $state['key'] === 'blocked' ? $state['reason'] : __('m07.list.why_ended') }}">{{ __('m07.list.resume') }}</button>
                                @endswitch
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="flex items-center justify-between px-4 py-3 text-sm text-muted">
                    <span>{{ __('m07.list.pagination', ['from' => $paginator->firstItem(), 'to' => $paginator->lastItem(), 'total' => $paginator->total()]) }}</span>
                    <div class="flex gap-1.5">
                        @if ($paginator->onFirstPage())
                            <button type="button" class="sf-btn sf-btn-secondary" disabled>{{ __('m07.list.prev') }}</button>
                        @else
                            <a class="sf-btn sf-btn-secondary" href="{{ $paginator->previousPageUrl() }}" rel="prev">{{ __('m07.list.prev') }}</a>
                        @endif
                        @if ($paginator->hasMorePages())
                            <a class="sf-btn sf-btn-secondary" href="{{ $paginator->nextPageUrl() }}" rel="next">{{ __('m07.list.next') }}</a>
                        @else
                            <button type="button" class="sf-btn sf-btn-secondary" disabled>{{ __('m07.list.next') }}</button>
                        @endif
                    </div>
                </div>
            @endif
        </section>
    </div>
</x-app-layout>
