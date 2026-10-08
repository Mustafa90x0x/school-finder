@php
/*
 * M03 — الزيارات والمواعيد (لوحة التصميم ص 12–15): رأس الشاشة، تبويبات الموديول الثلاثة
 * (التقويم · قائمة الزيارات بعدّاد المواعيد القائمة · التوافر)، ثم محتوى التبويب.
 */
$moduleName = __('messages.module.M03');

$query = request()->except(['page']);
$filterUrl = fn (string $key, $value) => route('visits.index', array_filter(
    array_merge($query, [$key => $value, 'page' => null]),
    fn ($v) => $v !== null && $v !== ''
));
$navUrl = fn (array $params) => route('visits.index', array_filter(
    array_merge($query, ['tab' => 'calendar'], $params),
    fn ($v) => $v !== null && $v !== ''
));

$filterDefs = [
    'branch' => [__('messages.visits.filters.branch'), $branches->pluck('name', 'id')->all()],
    'coordinator' => [__('messages.visits.filters.coordinator'), ['none' => __('messages.visits.filters.unassigned')] + $team->pluck('name', 'id')->all()],
    'type' => [__('messages.visits.filters.type'), collect(\App\Services\VisitService::types())->mapWithKeys(fn ($t) => [$t => __('messages.visits.types.' . $t)])->all()],
    'status' => [__('messages.visits.filters.status'), collect(\App\Services\VisitService::displayStatuses())->mapWithKeys(fn ($s) => [$s => __('messages.visits.display.' . $s)])->all()],
];
if ($tab === 'list') {
    unset($filterDefs['status']);
    $filterDefs['period'] = [__('m03.list.filters.period'), (array) __('m03.list.filters.periods')];
}
@endphp

<x-app-layout
    :active="'M03'"
    title="{{ $moduleName }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName, 'url' => route('visits.index')],
    ]"
>
    <x-slot name="header">
        <x-page-header :title="$moduleName">
            <x-slot name="actions">
                @if ($tab === 'availability')
                    @if ($branches->isNotEmpty() && ($availBranch ?? null))
                        @include('leads._filter_pill', [
                            'key' => 'branch', 'label' => __('messages.visits.filters.branch'), 'neutral' => true,
                            'options' => $branches->pluck('name', 'id')->all(), 'current' => (string) $availBranch->id,
                            'url' => fn ($k, $v) => route('visits.index', ['tab' => 'availability', 'branch' => $v]),
                        ])
                        <button type="button" class="sf-btn sf-btn-primary" x-data @click="$dispatch('sf-open-exception')"
                                @disabled(! $canWrite) @if (! $canWrite) title="{{ __('m03.availability.no_permission') }}" @endif>
                            <x-icon name="plus" class="w-4 h-4" />
                            {{ __('m03.availability.add_period') }}
                        </button>
                    @endif
                @else
                    @if ($canExport)
                        <a href="{{ route('visits.export', array_filter(array_merge($query, ['view' => $view ?? null, 'date' => isset($date) ? $date->format('Y-m-d') : null]))) }}" class="sf-btn sf-btn-secondary">
                            {{ __('messages.visits.export') }}
                        </a>
                    @endif
                    <button type="button" class="sf-btn sf-btn-primary" x-data @click="$dispatch('sf-open-book')">
                        <x-icon name="plus" class="w-4 h-4" />
                        {{ __('messages.visits.book.button') }}
                    </button>
                @endif
            </x-slot>
            <x-slot name="tabs">
                <x-tabs
                    :items="[
                        ['key' => 'calendar',     'label' => __('messages.visits.tabs.calendar'), 'url' => route('visits.index', ['tab' => 'calendar'])],
                        ['key' => 'list',         'label' => __('messages.visits.tabs.list'), 'url' => route('visits.index', ['tab' => 'list']), 'count' => $tab === 'list' ? Number::format($liveCount) : null],
                        ['key' => 'availability', 'label' => __('messages.visits.tabs.availability'), 'url' => route('visits.index', ['tab' => 'availability'])],
                    ]"
                    :active="$tab"
                />
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="px-4 lg:px-8 pb-8 space-y-4">
        {{-- S-3/S-4: مرشح مرفوض لم يُطبَّق — App\Http\Requests\Filters --}}
        <x-error-summary bag="filters" :title="__('messages.filters.summary_title')" :hint="__('messages.filters.summary_hint')" />

        @if ($tab === 'calendar')
            {{-- شريط الأدوات + المرشحات --}}
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <nav class="sf-segmented" aria-label="{{ __('messages.visits.calendar.views_label') }}">
                        @foreach (['week', 'day', 'month'] as $mode)
                            <a href="{{ $navUrl(['view' => $mode, 'date' => $date->format('Y-m-d')]) }}"
                               class="{{ $view === $mode ? 'is-on' : '' }}" @if ($view === $mode) aria-current="page" @endif>
                                {{ __('messages.visits.calendar.' . $mode) }}
                            </a>
                        @endforeach
                    </nav>
                    <a href="{{ $navUrl(['view' => $view, 'date' => $prevDate]) }}" class="sf-icon-btn" aria-label="{{ __('messages.visits.calendar.prev') }}">
                        <x-icon name="chevron-right" class="w-4 h-4" />
                    </a>
                    <a href="{{ $navUrl(['view' => $view, 'date' => null]) }}" class="sf-btn sf-btn-secondary">{{ __('messages.visits.calendar.today') }}</a>
                    <a href="{{ $navUrl(['view' => $view, 'date' => $nextDate]) }}" class="sf-icon-btn" aria-label="{{ __('messages.visits.calendar.next') }}">
                        <x-icon name="chevron-left" class="w-4 h-4" />
                    </a>
                    <h2 class="ms-2 text-base font-bold font-display" aria-live="polite">{{ $rangeLabel }}</h2>
                    <span class="text-xs text-muted">{{ $tzLabel }}</span>
                </div>
                @include('visits._filters')
            </div>
            @include('visits._calendar')
        @elseif ($tab === 'list')
            @include('visits._list')
        @else
            @include('visits._availability')
        @endif
    </div>

    @if ($tab !== 'availability')
        @include('visits._book')
    @endif
</x-app-layout>
